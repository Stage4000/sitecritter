"""Fixed read-only empty-schema check for the isolated raw restore broker.

Not a subprocess entry point. A trusted caller must pin the database server and
use a separately commissioned administrative metadata connection. A tenant
connection can have incomplete metadata visibility and is never accepted.
This check is neither a write lock nor proof of a durable restore claim.
"""
import hashlib

from preparation_broker import Refused, Target, canonical, positive

_SCOPE = (
    ("SCHEMATA", "SCHEMA_NAME"),
    ("TABLES", "TABLE_SCHEMA"),  # Tables, views, sequences
    ("ROUTINES", "ROUTINE_SCHEMA"),
    ("EVENTS", "EVENT_SCHEMA"),
    ("TRIGGERS", "TRIGGER_SCHEMA"),
)


def schema_name(service_id):
    if not positive(service_id):
        raise Refused("restore_schema_target")
    return f"scdb{service_id}"


def statement(service_id):
    name = schema_name(service_id)
    checks = [f"EXISTS(SELECT 1 FROM information_schema.{table} "
              f"WHERE {column} = '{name}' AND BINARY {column} = BINARY '{name}')"
              for table, column in _SCOPE]
    return "SELECT CURRENT_USER(), DATABASE(), " + ", ".join(checks) + ";"


def verify(source_service_id, source_customer_id, target, read_admin):
    """Read twice on the same pinned server; return no names or diagnostics.

    read_admin accepts the derived database name and this module's fixed SQL,
    and returns the exact one-row default MariaDB batch/raw result as bytes.
    It must throw on diagnostics/timeout, disable reconnect, and close before
    moving on. Confirming root's complete grants and the protected transport
    are broker responsibilities; the account string alone is not evidence.
    """
    if (type(target) is not Target or not all(map(positive, (source_service_id,
            source_customer_id, target.service_id, target.customer_id)))
            or source_service_id == target.service_id or source_customer_id != target.customer_id):
        raise Refused("restore_schema_binding")
    name = schema_name(target.service_id)
    query = statement(target.service_id)
    expected = f"root@localhost\t{name}\t1\t0\t0\t0\t0\n".encode("ascii")
    for _ in range(2):
        try:
            raw = read_admin(name, query)
        except Exception:
            raise Refused("restore_schema_unavailable") from None
        if type(raw) is not bytes or raw != expected:
            raise Refused("restore_schema_unconfirmed_or_not_empty")
    key = {"version": 1, "scope": "empty_mariadb_persistent_objects_only",
           "source_service_id": source_service_id, "destination_service_id": target.service_id,
           "customer_id": target.customer_id}
    return {"version": 1, "schema_sha256": hashlib.sha256(canonical(key).encode()).hexdigest(),
            "restore_authorized": False}
