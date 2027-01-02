"""Isolated acceptance oracle for reviewing a fenced registrar operation.

Inputs are normalized, synthetic evidence; this module is deliberately not a
provider adapter, an authorization check, or a ledger state transition.
"""
from dataclasses import dataclass
from datetime import datetime, timedelta, timezone
import re
from typing import Literal

Outcome = Literal[
    "unknown", "ambiguous", "candidate_for_review", "candidate_with_correction"
]
Operation = Literal["register", "renew"]
LineStatus = Literal["processed", "pending", "failed", "fallback"]


@dataclass(frozen=True)
class Intent:
    operation_id: str
    context_digest: str
    account: str
    environment: str
    domain: str
    operation: Operation
    years: int
    currency: str
    max_cost_minor: int
    window_start: datetime
    window_end: datetime
    prior_expiry: datetime | None


@dataclass(frozen=True)
class OrderLine:
    line_id: str
    domain: str | None
    operation: str
    years: int | None
    currency: str
    cost_minor: int
    status: LineStatus


@dataclass(frozen=True)
class Order:
    order_id: str
    account: str
    environment: str
    booked_at: datetime
    details_complete: bool
    lines: tuple[OrderLine, ...]


@dataclass(frozen=True)
class History:
    account: str
    environment: str
    start: datetime
    end: datetime
    complete: bool
    orders: tuple[Order, ...]


@dataclass(frozen=True)
class DomainSnapshot:
    account: str
    environment: str
    domain: str
    observed_at: datetime
    expiry: datetime | None
    delegation_verified: bool
    contacts_verified: bool


@dataclass(frozen=True)
class PaymentEvidence:
    operation_id: str
    context_digest: str
    observed_paid: bool


@dataclass(frozen=True)
class ReviewPacket:
    outcome: Outcome
    reason: str
    order_lines: tuple[tuple[str, str], ...] = ()
    payment_bound: bool = False
    snapshots_bound: bool = False
    # Even exact-looking evidence cannot attribute an order to this intent
    # without independent review. No value returned by this example can release
    # a hold or authorize a second dispatch.
    hold_remains: Literal[True] = True
    dispatch_allowed: Literal[False] = False


def _identifier(value: object) -> bool:
    return isinstance(value, str) and re.fullmatch(r"[A-Za-z0-9_.:-]{1,96}", value) is not None


def _utc(value: object) -> bool:
    return isinstance(value, datetime) and value.tzinfo is timezone.utc


def _amount(value: object) -> bool:
    return type(value) is int and 0 <= value <= 1_000_000_000


def _domain(value: object) -> str | None:
    if not isinstance(value, str):
        return None
    normalized = value.lower().removesuffix(".")
    if len(normalized) > 253 or not re.fullmatch(
        r"(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}", normalized
    ):
        return None
    return normalized


def _currency(value: object) -> bool:
    return isinstance(value, str) and re.fullmatch(r"[A-Z]{3}", value) is not None


def _valid_intent(intent: Intent) -> bool:
    return (
        _identifier(intent.operation_id)
        and isinstance(intent.context_digest, str)
        and re.fullmatch(r"[a-f0-9]{64}", intent.context_digest) is not None
        and _identifier(intent.account)
        and _identifier(intent.environment)
        and _domain(intent.domain) is not None
        and intent.operation in ("register", "renew")
        and type(intent.years) is int
        and 1 <= intent.years <= 10
        and _currency(intent.currency)
        and _amount(intent.max_cost_minor)
        and _utc(intent.window_start)
        and _utc(intent.window_end)
        and timedelta(0) < intent.window_end - intent.window_start <= timedelta(days=7)
        and (
            (intent.operation == "register" and intent.prior_expiry is None)
            or (intent.operation == "renew" and _utc(intent.prior_expiry))
        )
    )


def _valid_line(line: OrderLine) -> bool:
    if not (
        _identifier(line.line_id)
        and _currency(line.currency)
        and _amount(line.cost_minor)
        and line.status in ("processed", "pending", "failed", "fallback")
    ):
        return False
    if line.operation == "other":
        # Explicitly normalized non-domain item, e.g. hosting.
        return line.domain is None and line.years is None
    return (
        line.operation in ("register", "renew")
        and _domain(line.domain) is not None
        and type(line.years) is int
        and 1 <= line.years <= 10
    )


def _same_provenance(intent: Intent, account: str, environment: str) -> bool:
    return account == intent.account and environment == intent.environment


def _bound_snapshot(intent: Intent, snapshot: DomainSnapshot) -> bool:
    return (
        _same_provenance(intent, snapshot.account, snapshot.environment)
        and _domain(snapshot.domain) == _domain(intent.domain)
        and _utc(snapshot.observed_at)
        and (snapshot.expiry is None or _utc(snapshot.expiry))
        and type(snapshot.delegation_verified) is bool
        and type(snapshot.contacts_verified) is bool
    )


def review(
    intent: Intent,
    history: History | None,
    before: DomainSnapshot | None = None,
    after: DomainSnapshot | None = None,
    payment: PaymentEvidence | None = None,
    *,
    competing_activity_observed: bool | None = None,
) -> ReviewPacket:
    """Classify a read-only candidate packet, never whether to release a hold.

    A complete bounded history and unique matching detail line are only
    candidate discovery; a missing or ambiguous receipt remains unknown.
    """
    if not _valid_intent(intent):
        return ReviewPacket("unknown", "invalid_intent")
    payment_bound = bool(
        payment is not None
        and payment.observed_paid is True
        and payment.operation_id == intent.operation_id
        and payment.context_digest == intent.context_digest
    )
    snapshots_bound = bool(
        before is not None
        and after is not None
        and _bound_snapshot(intent, before)
        and _bound_snapshot(intent, after)
        and before.observed_at <= intent.window_start
        and after.observed_at >= intent.window_end
        and before.expiry == intent.prior_expiry
    )
    if (
        history is None
        or history.complete is not True
        or not _same_provenance(intent, history.account, history.environment)
        or not _utc(history.start)
        or not _utc(history.end)
        or history.start != intent.window_start
        or history.end != intent.window_end
        or len(history.orders) > 500
    ):
        return ReviewPacket("unknown", "history_unavailable_or_incomplete", (), payment_bound, snapshots_bound)

    seen_orders: set[str] = set()
    matches: list[tuple[Order, OrderLine]] = []
    for order in history.orders:
        if (
            not _identifier(order.order_id)
            or order.order_id in seen_orders
            or not _same_provenance(intent, order.account, order.environment)
            or not _utc(order.booked_at)
            or not history.start <= order.booked_at <= history.end
            or order.details_complete is not True
            or not order.lines
            or len(order.lines) > 100
        ):
            return ReviewPacket("unknown", "order_details_unavailable_or_ambiguous", (), payment_bound, snapshots_bound)
        seen_orders.add(order.order_id)
        seen_lines: set[str] = set()
        for line in order.lines:
            if not _valid_line(line) or line.line_id in seen_lines:
                return ReviewPacket("unknown", "invalid_or_duplicate_detail_line", (), payment_bound, snapshots_bound)
            seen_lines.add(line.line_id)
            if (
                _domain(line.domain) == _domain(intent.domain)
                and line.operation == intent.operation
                and line.years == intent.years
            ):
                # All plausible domain/operation/term lines count, even when
                # price or status does not match. Do not hide conflicting data.
                matches.append((order, line))

    keys = tuple(sorted((order.order_id, line.line_id) for order, line in matches))
    if competing_activity_observed is True or len(matches) > 1:
        return ReviewPacket("ambiguous", "competing_order_or_activity", keys, payment_bound, snapshots_bound)
    if not matches:
        return ReviewPacket("unknown", "no_matching_detail_line", (), payment_bound, snapshots_bound)
    _, line = matches[0]
    if line.currency != intent.currency or line.cost_minor > intent.max_cost_minor:
        return ReviewPacket("unknown", "price_or_currency_not_authorized", keys, payment_bound, snapshots_bound)
    if line.status not in ("processed", "fallback"):
        return ReviewPacket("unknown", "detail_not_confirmed_processed", keys, payment_bound, snapshots_bound)
    if competing_activity_observed is not False:
        return ReviewPacket("unknown", "competing_activity_not_reviewed", keys, payment_bound, snapshots_bound)
    if line.status == "fallback" or (snapshots_bound and after is not None and (
        not after.contacts_verified or not after.delegation_verified
    )):
        return ReviewPacket("candidate_with_correction", "review_purchase_and_correction_separately", keys, payment_bound, snapshots_bound)
    return ReviewPacket("candidate_for_review", "detail_candidate_not_attribution", keys, payment_bound, snapshots_bound)
