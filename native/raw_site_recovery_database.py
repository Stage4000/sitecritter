"""Private, bounded source capture of one prepared native tenant's MariaDB.

No worker/route imports this yet. Its trusted caller must already have
authorized the exact prepared target and quiesced schema changes plus any
paired file capture. Never run on a shared or unproven transport.
"""
import hashlib
import os
import re
import selectors
import signal
import subprocess
import time

from control_plane import RootIO, Unavailable
from fpm_lifecycle import Target
from preparation_broker import Refused, positive
import tenant_sql_socket as relay


_CLIENT = '/usr/bin/mariadb'
_DUMP = '/usr/bin/mariadb-dump'
_DROP = '/usr/bin/setpriv'
_TOOLS = {_CLIENT, _DUMP, _DROP}
MAX_DUMP = 8 * 1024 * 1024
MAX_INVENTORY = 16384
MAX_ADMIN_INVENTORY = 32768
MAX_TABLES = 128
_TABLE = re.compile(rb'[A-Za-z_][A-Za-z0-9_]{0,63}')
_PIN = re.compile('[a-f0-9]{64}')
_DUMP_OPTIONS = (
    '--single-transaction', '--quick', '--skip-lock-tables', '--skip-add-locks',
    '--skip-comments', '--skip-add-drop-table', '--skip-disable-keys',
    '--skip-triggers', '--skip-routines', '--skip-events', '--no-tablespaces',
    '--hex-blob', '--no-create-db',
)


class DatabaseCaptureRefused(RuntimeError):
    """Only a categorical reason leaves on failure."""


def _anchor(io, pins):
    if (type(pins) is not dict or set(pins) != _TOOLS
            or any(type(d) is not str or not _PIN.fullmatch(d) or d == '0'*64 for d in pins.values())):
        raise DatabaseCaptureRefused('independent_binary_pins_required')
    for path, digest in pins.items():
        if hashlib.sha256(io.file(path, 0o755, limit=64*1024*1024)).hexdigest() != digest:
            raise DatabaseCaptureRefused('binary_drift')


def _args(target, binary):
    a = target.service_id
    if binary not in (_CLIENT, _DUMP):
        raise DatabaseCaptureRefused('unknown_client')
    return [
        _DROP, f'--reuid={target.uid}', f'--regid={target.gid}', '--clear-groups', '--no-new-privs', '--',
        binary, '--no-defaults', '--protocol=socket', f'--socket={relay.endpoint(target)}',
        f'--user=scsite_{a}',
    ]


def _inventory(target):
    schema = f'scdb{target.service_id}'
    query = (
        'SELECT CURRENT_USER(), DATABASE(); '
        'SELECT TABLE_NAME, TABLE_TYPE, COALESCE(ENGINE, \'-\') '
        'FROM information_schema.TABLES '
        f"WHERE TABLE_SCHEMA = '{schema}' ORDER BY BINARY TABLE_NAME LIMIT {MAX_TABLES+1}"
    )
    return _args(target, _CLIENT) + ['--batch', '--raw', '--skip-column-names', '--skip-reconnect', '--connect-timeout=2',
                                     f'--database={schema}', '-e', query]


def _read_inventory(raw, target):
    if type(raw) is not bytes or not 0 < len(raw) <= MAX_INVENTORY or not raw.endswith(b'\n'):
        raise DatabaseCaptureRefused('inventory_unavailable')
    header, *records = raw.splitlines()
    a = target.service_id
    if header != f'scsite_{a}@localhost\tscdb{a}'.encode('ascii') or not 1 <= len(records) <= MAX_TABLES:
        raise DatabaseCaptureRefused('unexpected_database_identity_or_capacity')
    tables = []
    for row in records:
        fields = row.split(b'\t')
        if (len(fields) != 3 or not _TABLE.fullmatch(fields[0])
                or fields[1:] != [b'BASE TABLE', b'InnoDB']):
            raise DatabaseCaptureRefused('unsupported_table_inventory')
        tables.append(fields[0])
    if tables != sorted(tables) or len({t.lower() for t in tables}) != len(tables):
        raise DatabaseCaptureRefused('ambiguous_table_inventory')
    return tuple(tables)


def _dump_args(target, tables):
    return (_args(target, _DUMP) + list(_DUMP_OPTIONS)
            + [f'scdb{target.service_id}', *(table.decode('ascii') for table in tables)])


def _run(argv, max_bytes, deadline):
    # Only called with internally rendered commands from the fixed target.
    child = subprocess.Popen(argv, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE,
                             stderr=subprocess.PIPE, start_new_session=True, cwd='/',
                             env={'PATH':'/usr/sbin:/usr/bin', 'LANG':'C', 'LC_ALL':'C'})
    try:
        output = bytearray()
        with selectors.DefaultSelector() as events:
            events.register(child.stdout, selectors.EVENT_READ, True)
            events.register(child.stderr, selectors.EVENT_READ, False)
            while events.get_map():
                remaining = deadline - time.monotonic()
                if remaining <= 0:
                    raise DatabaseCaptureRefused('capture_timeout')
                for key, _ in events.select(min(0.2, remaining)):
                    part = os.read(key.fd, 8192)
                    if not part:
                        events.unregister(key.fileobj)
                    elif not key.data:
                        raise DatabaseCaptureRefused('capture_client_diagnostic')
                    else:
                        output.extend(part)
                        if len(output) > max_bytes:
                            raise DatabaseCaptureRefused('capture_bound')
        remaining = deadline - time.monotonic()
        if remaining <= 0 or child.wait(timeout=remaining) != 0:
            raise DatabaseCaptureRefused('capture_command_unconfirmed')
        return bytes(output)
    finally:
        try:
            if child.poll() is None:
                try:
                    os.killpg(child.pid, signal.SIGKILL)
                except ProcessLookupError:
                    pass
                child.wait()
        finally:
            child.stdout.close()
            child.stderr.close()


def _scope_statement(service_id):
    if not positive(service_id):
        raise DatabaseCaptureRefused('protected_database_target_required')
    name = f'scdb{service_id}'
    # A tenant account can see only a subset of the schema. Compare the
    # complete list with its dump arguments, including objects we cannot dump.
    hidden = [('TRIGGERS', 'TRIGGER_SCHEMA'), ('ROUTINES', 'ROUTINE_SCHEMA'), ('EVENTS', 'EVENT_SCHEMA')]
    checks = [f"EXISTS(SELECT 1 FROM information_schema.{table} WHERE {column}='{name}')"
              for table, column in hidden]
    return ("SELECT CURRENT_USER(), DATABASE(), " + ", ".join(checks) + "; "
            "SELECT HEX(TABLE_NAME), TABLE_TYPE, COALESCE(ENGINE, '-') FROM information_schema.TABLES "
            f"WHERE TABLE_SCHEMA='{name}' ORDER BY BINARY TABLE_NAME LIMIT {MAX_TABLES + 1};")


def _verify_scope(target, tables, read_admin, deadline):
    if time.monotonic() >= deadline:
        raise DatabaseCaptureRefused('capture_timeout')
    name = f'scdb{target.service_id}'
    query = _scope_statement(target.service_id)
    expected = f'root@localhost\t{name}\t0\t0\t0\n'.encode('ascii') + b''.join(
        table.hex().upper().encode('ascii') + b'\tBASE TABLE\tInnoDB\n' for table in tables)
    try:
        rows = read_admin(name, query, max_bytes=MAX_ADMIN_INVENTORY, deadline=deadline)
    except Exception:
        raise DatabaseCaptureRefused('private_inventory_unavailable') from None
    if time.monotonic() >= deadline:
        raise DatabaseCaptureRefused('capture_timeout')
    if type(rows) is not bytes or len(rows) > MAX_ADMIN_INVENTORY or rows != expected:
        raise DatabaseCaptureRefused('incomplete_or_unsupported_schema')


def capture_database(target, executable_pins, *, read_admin=None):
    """Return private bytes, exact tenant/scope metadata and payload SHA-256.

    No credentials are passed to tools: the prepared Unix relay and dropped
    tenant identity supply peer authentication. The caller must independently
    pin tool bytes and custody/encrypt any returned dump. The dump is never
    run here. read_admin(name, query, *, max_bytes, deadline) must use a
    separately commissioned, fully privileged metadata reader on the same
    pinned server. It must enforce the supplied monotonic deadline and
    byte limit while reading, refuse diagnostics and never reconnect.
    """
    if os.geteuid() != 0 or type(target) is not Target or target.database is None or not positive(target.service_id):
        raise DatabaseCaptureRefused('protected_database_target_required')
    if not callable(read_admin):
        raise DatabaseCaptureRefused('private_inventory_required')
    io = RootIO()
    pins = executable_pins.copy() if type(executable_pins) is dict else executable_pins
    try:
        _anchor(io, pins)
        deadline = time.monotonic() + 30
        relay.verify_prepared_transport(target, target.database.relay_binary_sha256)
        listener = relay.listener_identity(target)
        tables = _read_inventory(_run(_inventory(target), MAX_INVENTORY, deadline), target)
        _verify_scope(target, tables, read_admin, deadline)
        payload = _run(_dump_args(target, tables), MAX_DUMP, deadline)
        _verify_scope(target, tables, read_admin, deadline)
        checked = _read_inventory(_run(_inventory(target), MAX_INVENTORY, deadline), target)
        relay.verify_prepared_transport(target, target.database.relay_binary_sha256)
        _anchor(io, pins)
        if time.monotonic() >= deadline:
            raise DatabaseCaptureRefused('capture_timeout')
        if (checked != tables or relay.listener_identity(target) != listener
                or not payload.strip() or b'\0' in payload):
            raise DatabaseCaptureRefused('source_changed_or_unconfirmed')
    except (OSError, LookupError, ValueError, Unavailable, Refused, subprocess.TimeoutExpired):
        raise DatabaseCaptureRefused('protected_database_unavailable') from None
    return payload, {'scope':'raw_site_mariadb_base_tables', 'service_id':target.service_id,
                     'customer_id':target.customer_id, 'tables':len(tables),
                     'bytes':len(payload), 'sha256':hashlib.sha256(payload).hexdigest()}
