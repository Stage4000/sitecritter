"""Offline planning for an approved custom-site migration, never admission.

Use aggregate measurements from the same quiesced source and an independent
full schema inventory. No tenant path, account, credentials or dump is input.
"""
import json
from pathlib import Path
import sys

if __name__ == '__main__' and sys.flags.isolated:
    sys.path.insert(0, str(Path(__file__).resolve().parent))

from raw_site_recovery_database import MAX_DUMP, MAX_TABLES
from raw_site_recovery_files import MAX_BYTES, MAX_DEPTH, MAX_ENTRIES


LIMITS = {
    'source_bytes': MAX_BYTES,
    'entries': MAX_ENTRIES,
    'max_directory_depth': MAX_DEPTH,
    'dump_bytes': MAX_DUMP,
    'innodb_tables': MAX_TABLES,
}
EXCLUDED = ('other_tables', 'views', 'triggers', 'routines', 'events')
MAX_INPUT = 4096
MAX_EXACT_INTEGER = 2**53 - 1  # Keep every count exact in JSON consumers.


def _counts(values, fields):
    if (type(values) is not dict or set(values) != set(fields)
            or any(type(v) is not int or not 0 <= v <= MAX_EXACT_INTEGER for v in values.values())):
        raise ValueError


def _unique(pairs):
    values = dict(pairs)
    if len(values) != len(pairs):
        raise ValueError
    return values


def review(sample):
    """Report measured shortfalls separately from a linear growth scenario."""
    if type(sample) is not dict or set(sample) != {'measured', 'monthly_growth', 'schema_objects', 'months'}:
        raise ValueError
    measured, growth = sample['measured'], sample['monthly_growth']
    objects, months = sample['schema_objects'], sample['months']
    _counts(measured, LIMITS)
    _counts(growth, LIMITS)
    _counts(objects, EXCLUDED)
    if type(months) is not int or not 1 <= months <= 120:
        raise ValueError
    if not measured['dump_bytes'] or not measured['innodb_tables']:
        raise ValueError
    # Every level needs its own directory entry. Nonempty content also
    # needs at least one regular file, including in the projected tree.
    for elapsed in (0, 1, months):
        entries = measured['entries'] + elapsed * growth['entries']
        depth = measured['max_directory_depth'] + elapsed * growth['max_directory_depth']
        content = measured['source_bytes'] + elapsed * growth['source_bytes']
        if entries < depth + int(content > 0):
            raise ValueError

    unsupported = {name: objects[name] for name in EXCLUDED if objects[name]}
    resources = {}
    for name, limit in LIMITS.items():
        current, monthly = measured[name], growth[name]
        remaining = limit - current
        projected = current + monthly * months
        if projected > MAX_EXACT_INTEGER:
            raise ValueError
        first_over = None
        if remaining < 0:
            first_over = 0
        elif projected > limit:
            first_over = remaining // monthly + 1
        resources[name] = {
            'measured': current, 'limit': limit, 'remaining': remaining,
            'projected': projected, 'projected_remaining': limit - projected,
            'first_month_over': first_over,
        }

    if unsupported or any(r['remaining'] < 0 for r in resources.values()):
        status = 'outside_current_scope'
    elif any(r['projected_remaining'] < 0 for r in resources.values()):
        status = 'growth_exceeds_limit'
    elif any(r['projected_remaining'] == 0 for r in resources.values()):
        status = 'no_reserve'
    else:
        status = 'within_component_limits'
    return {
        'status': status, 'months': months, 'resources': resources,
        'unsupported_objects': unsupported, 'sale_authorized': False, 'restore_authorized': False,
    }


def main():
    try:
        if len(sys.argv) != 1:
            raise ValueError
        raw = sys.stdin.buffer.read(MAX_INPUT + 1)
        if len(raw) > MAX_INPUT:
            raise ValueError
        report = review(json.loads(raw.decode('ascii'), object_pairs_hook=_unique))
    except (ValueError, OSError, RecursionError):
        print('Expected one complete aggregate site inventory and growth scenario.', file=sys.stderr)
        return 2
    print(json.dumps(report, indent=2))
    return 0 if report['status'] == 'within_component_limits' else 1


if __name__ == '__main__':
    sys.exit(main())
