"""Read-only acceptance model for a disposable rollback queue snapshot.

No database, worker, timer, provider or deployment is accessed. A compatible
handler name alone does not establish the meaning of a queued operation.
"""
from dataclasses import dataclass
import re
from typing import Literal

JobState = Literal["queued", "running", "held", "failed", "completed"]
Effect = Literal["none", "reconciled", "unknown"]


@dataclass(frozen=True)
class Artifact:
    commit: str
    archive_sha256: str


@dataclass(frozen=True)
class Job:
    reference: str
    handler: str
    contract_sha256: str
    status: JobState
    effect: Effect
    attempts: int
    max_attempts: int
    delayed: bool = False


@dataclass(frozen=True)
class Snapshot:
    snapshot_sha256: str
    producer: Artifact
    rollback: Artifact
    schema_sha256: str
    producers_stopped: bool
    workers_stopped: bool
    timers_stopped: bool
    jobs: tuple[Job, ...]


@dataclass(frozen=True)
class Contract:
    producer_commit: str
    rollback_commit: str
    handler: str
    contract_sha256: str
    # This is independent, reviewed evidence of payload and business-effect
    # compatibility. It is never inferred from the handler or a digest alone.
    compatible: bool


@dataclass(frozen=True)
class ReviewedPair:
    producer: Artifact
    rollback: Artifact
    snapshot_sha256: str
    rollback_schema_sha256: str
    handlers: frozenset[str]
    contracts: tuple[Contract, ...]


@dataclass(frozen=True)
class Review:
    fixture_rehearsal_eligible: bool
    reasons: tuple[str, ...]
    blocked_references: tuple[str, ...]
    # This model can only admit a synthetic rehearsal. Live authorization,
    # service identity and actual reconciliation require separate verification.
    live_restart_authorized: Literal[False] = False


def _digest(value: object, length: int = 64) -> bool:
    return isinstance(value, str) and re.fullmatch(r"[0-9a-f]{%d}" % length, value) is not None


def _identifier(value: object) -> bool:
    return isinstance(value, str) and re.fullmatch(r"[A-Za-z0-9_.:-]{1,96}", value) is not None


def _artifact(value: Artifact) -> bool:
    return _digest(value.commit, 40) and _digest(value.archive_sha256)


def _valid_job(job: Job) -> bool:
    return (
        _identifier(job.reference)
        and _identifier(job.handler)
        and _digest(job.contract_sha256)
        and job.status in ("queued", "running", "held", "failed", "completed")
        and job.effect in ("none", "reconciled", "unknown")
        and type(job.attempts) is int
        and type(job.max_attempts) is int
        and 0 <= job.attempts <= job.max_attempts <= 100
        and type(job.delayed) is bool
    )


def type_only(snapshot: Snapshot, handlers: frozenset[str]) -> bool:
    """Historical scope proxy: inspect dispatch names and running work only."""
    return not any(
        job.status == "running" or (job.status == "queued" and job.handler not in handlers)
        for job in snapshot.jobs
    )


def evaluate(snapshot: Snapshot, pair: ReviewedPair) -> Review:
    """Compare an exact synthetic snapshot to a reviewed artifact/contract pair."""
    reasons: set[str] = set()
    blocked: set[str] = set()
    if (
        not _artifact(snapshot.producer)
        or not _artifact(snapshot.rollback)
        or snapshot.producer != pair.producer
        or snapshot.rollback != pair.rollback
    ):
        reasons.add("artifact_provenance_differ")
    if not _digest(snapshot.snapshot_sha256) or snapshot.snapshot_sha256 != pair.snapshot_sha256:
        reasons.add("snapshot_receipt_differs")
    if not _digest(snapshot.schema_sha256) or snapshot.schema_sha256 != pair.rollback_schema_sha256:
        reasons.add("rollback_schema_not_verified")
    if not all(x is True for x in (
        snapshot.producers_stopped, snapshot.workers_stopped, snapshot.timers_stopped
    )):
        reasons.add("quiescence_not_verified")
    if any(not _identifier(handler) for handler in pair.handlers):
        reasons.add("invalid_handler_inventory")
    contracts = {}
    for contract in pair.contracts:
        key = (contract.handler, contract.contract_sha256)
        if (
            contract.producer_commit != pair.producer.commit
            or contract.rollback_commit != pair.rollback.commit
            or contract.handler not in pair.handlers
            or not _digest(contract.contract_sha256)
            or type(contract.compatible) is not bool
            or key in contracts
        ):
            reasons.add("invalid_or_ambiguous_contract_review")
        else:
            contracts[key] = contract.compatible

    seen: set[str] = set()
    for job in snapshot.jobs:
        if not _valid_job(job) or job.reference in seen:
            reasons.add("invalid_or_duplicate_job_reference")
            continue
        seen.add(job.reference)
        if job.effect == "unknown" or job.status in ("running", "held"):
            reasons.add("unresolved_effect_or_reservation")
            blocked.add(job.reference)
        if job.status != "queued":
            continue
        # Delayed and exhausted queued jobs still matter to the operator.
        if job.handler not in pair.handlers:
            reasons.add("unsupported_handler")
            blocked.add(job.reference)
        elif contracts.get((job.handler, job.contract_sha256)) is not True:
            reasons.add("unverified_payload_or_effect_contract")
            blocked.add(job.reference)

    return Review(not reasons, tuple(sorted(reasons)), tuple(sorted(blocked)))
