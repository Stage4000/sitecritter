"""Capture ordering under one independently protected backup write window.

The trusted caller must already enforce draining and denying every relevant
writer, with one live reservation that spans both operations. This source
cannot freeze a tenant, manufacture its own proof, record availability, or
turn a process/HTTP-only pause into a valid backup fence.
"""
from dataclasses import dataclass
import re

import request_admission as admission


WRITER_SCOPES = ('http', 'runtime_background', 'file_transfer', 'database_dml', 'database_ddl')
MAX_WINDOW_NS = 120_000_000_000
_HEX = re.compile('[0-9a-f]{64}')
_BOOT = re.compile(r'[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}')


class CaptureWindowRefused(RuntimeError):
    """Categorical failure; no captured bytes or service details are emitted."""


def _positive(value):
    return type(value) is int and 0 < value <= admission.MAX_ID


def _digest(value):
    return type(value) is str and _HEX.fullmatch(value) is not None and value != '0'*64


@dataclass(frozen=True)
class CaptureWindow:
    """Immutable in-process result of a separate protected writer controller.

    A recurrent observation must describe the same still-enforced reservation;
    losing and re-establishing a pause requires a new generation. Never
    construct this from customer input or a saved description of a past pause.
    """
    service_id: int
    customer_id: int
    job_id: int
    attempt_id: int
    generation: int
    boot_id: str
    start_ns: int
    close_ns: int
    writer_evidence: tuple


def _valid(expected):
    if (type(expected) is not CaptureWindow
            or not all(_positive(v) for v in (expected.service_id, expected.customer_id,
                                             expected.job_id, expected.attempt_id,
                                             expected.generation, expected.start_ns, expected.close_ns))
            or type(expected.boot_id) is not str or _BOOT.fullmatch(expected.boot_id) is None
            or not 0 < expected.close_ns - expected.start_ns <= MAX_WINDOW_NS
            or type(expected.writer_evidence) is not tuple
            or len(expected.writer_evidence) != len(WRITER_SCOPES)):
        raise CaptureWindowRefused('write_window_required')
    for scope, item in zip(WRITER_SCOPES, expected.writer_evidence, strict=True):
        if (type(item) is not tuple or len(item) != 2 or item[0] != scope or not _digest(item[1])):
            raise CaptureWindowRefused('writer_scope_unconfirmed')
    if len({entry[1] for entry in expected.writer_evidence}) != len(WRITER_SCOPES):
        raise CaptureWindowRefused('writer_scope_unconfirmed')


def capture_pair(expected, current_window, file_capture, database_capture, *, clock=None):
    """Return both results only if the trusted writer window still matches.

    Capabilities here are constructor/composition inputs, never request fields.
    Callbacks must be limited to current private capture and must not publish
    anything. Validate returned artifact receipts separately. The final check
    is proof about this interval only, not permission to reuse it or to make an
    already released backup available. Commit needs its own protected current
    attempt/ledger guard.
    """
    _valid(expected)
    if not all(callable(operation) for operation in (current_window,file_capture,database_capture)):
        raise CaptureWindowRefused('capture_sources_unavailable')
    clock = admission.BootClock() if clock is None else clock
    previous = expected.start_ns

    def check():
        nonlocal previous
        boot, start = clock.sample()
        if (boot != expected.boot_id or not _positive(start)
                or not previous <= start < expected.close_ns):
            raise CaptureWindowRefused('write_window_expired')
        observed = current_window(expected)
        _valid(observed)
        after_boot, finish = clock.sample()
        if (observed != expected or after_boot != boot or not _positive(finish)
                or not start <= finish < expected.close_ns):
            raise CaptureWindowRefused('write_window_changed')
        previous = finish

    check()
    files = file_capture()
    check()
    database = database_capture()
    check()
    return files, database
