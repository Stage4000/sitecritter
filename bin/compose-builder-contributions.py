#!/usr/bin/env python3
"""Validate additive design data without changing the editor or the supplied baseline."""
import argparse
import hashlib
import json
from pathlib import Path

LIMITS = {'cards': 6, 'process': 6, 'facts': 6, 'faq': 8, 'features': 12}
SPANS = {3, 4, 6, 8, 12}

def require(condition, message):
    if not condition:
        raise ValueError(message)

def signature(rows):
    return tuple(tuple(row) for row in rows)

def reflections(rows):
    value = signature(rows)
    return {value, tuple(reversed(value)), tuple(tuple(reversed(row)) for row in value),
            tuple(tuple(reversed(row)) for row in reversed(value))}

def collapsed(rows):
    result = []
    for row in rows:
        if not result or result[-1] != row:
            result.append(row)
    return signature(result)

def validate_kit(kit, label):
    require(isinstance(kit, list) and len(kit) == 5, label + ': expected five-part kit')
    require(all(isinstance(x, str) and x.strip() for x in kit[:4]), label + ': complete discovery labels required')
    require(kit[3] in LIMITS, label + ': unsupported existing block type')
    require(isinstance(kit[4], list) and len(kit[4]) >= 1, label + ': sample pairs required')
    for pair in kit[4]:
        require(isinstance(pair, list) and len(pair) == 2 and all(isinstance(x, str) and x.strip() for x in pair), label + ': complete text pairs required')
        require(len(pair[0].encode()) <= 120 and len(pair[1].encode()) <= (240 if kit[3] == 'facts' else 800), label + ': sample text exceeds conservative existing field limits')
        if kit[3] == 'features':
            require(len(': '.join(pair)) <= 500, label + ': feature exceeds typed limit')
    if kit[3] == 'features':
        require(len('\n'.join(': '.join(pair) for pair in kit[4])) <= 2000, label + ': feature content exceeds existing editor textarea bound')
    require(len(kit[2].encode()) <= 300, label + ': heading exceeds Builder bound')

def combine(base_path, fragments, output, report):
    protected = {base_path.resolve(), *(path.resolve() for path in fragments)}
    require(output.resolve() not in protected and report.resolve() not in protected, 'Never overwrite baseline or fragment inputs')
    require(output.resolve() != report.resolve(), 'Catalog output and audit report must be separate')
    base_bytes = base_path.read_bytes()
    book = json.loads(base_bytes)
    require(book.get('version') == 1 and isinstance(book.get('kits'), list) and isinstance(book.get('designs'), list), 'Unsupported baseline')
    original_ids = [d['id'] for d in book['designs']]
    require(len(set(original_ids)) == len(original_ids), 'Baseline has duplicate stable IDs')
    seen_ids = set(original_ids)
    forbidden = set()
    collapsed_seen = set()
    for design in book['designs']:
        forbidden.update(reflections(design['rows']))
        collapsed_seen.add(collapsed(design['rows']))
    additions = []
    fragment_records = []
    for path in fragments:
        raw = path.read_bytes()
        data = json.loads(raw)
        require(data.get('version') == 1 and isinstance(data.get('kits'), list) and isinstance(data.get('designs'), list), str(path) + ': unsupported fragment')
        offset = len(book['kits'])
        for index, kit in enumerate(data['kits']):
            validate_kit(kit, str(path) + ' kit ' + str(index))
        for design in data['designs']:
            identity = design.get('id')
            rows = design.get('rows')
            kit_index = design.get('kit')
            require(type(kit_index) is int and 0 <= kit_index < len(data['kits']), str(identity) + ': invalid local kit index')
            kit = data['kits'][kit_index]
            require(isinstance(rows, list) and 1 <= len(rows) <= 5, str(identity) + ': row count out of bounds')
            require(all(isinstance(row, list) and row and all(type(n) is int and n in SPANS for n in row) and sum(row) == 12 for row in rows), str(identity) + ': unsupported Bootstrap geometry')
            canonical_id = 'composition-' + '_'.join('-'.join(map(str, row)) for row in rows)
            require(identity == canonical_id and identity not in seen_ids, str(identity) + ': unstable or duplicate ID')
            require(signature(rows) not in forbidden, identity + ': reflected/reversed or baseline layout duplicate')
            require(collapsed(rows) not in collapsed_seen, identity + ': repeated-grid extension is not a new design')
            require(all(a != b for a, b in zip(rows, rows[1:])), identity + ': repeated adjacent rows')
            cells = sum(map(len, rows))
            require(cells <= LIMITS[kit[3]] and cells <= len(kit[4]), identity + ': not enough editable sample content or too many entries')
            require(isinstance(design.get('rhythm'), str) and design['rhythm'].strip(), identity + ': readable hierarchy label required')
            note = data.get('notes', {}).get(identity)
            require(isinstance(note, dict) and all(isinstance(note.get(k), str) and note[k].strip() for k in ['task', 'hierarchy', 'originality']), identity + ': per-design editorial rationale required')
            seen_ids.add(identity)
            forbidden.update(reflections(rows))
            collapsed_seen.add(collapsed(rows))
            book['designs'].append({**design, 'kit': offset + kit_index})
            additions.append({'id': identity, 'fragment': path.name, 'type': kit[3], 'industry': kit[0], 'cells': cells, 'rows': rows, 'note': note})
        book['kits'].extend(data['kits'])
        fragment_records.append({'file': str(path), 'sha256': hashlib.sha256(raw).hexdigest(), 'proposedDesigns': len(data['designs'])})
    require([d['id'] for d in book['designs'][:len(original_ids)]] == original_ids, 'Existing IDs changed')
    output.parent.mkdir(parents=True, exist_ok=True)
    encoded = (json.dumps(book, ensure_ascii=False, separators=(',', ':')) + '\n').encode()
    output.write_bytes(encoded)
    result = {'baseline': str(base_path), 'baselineSha256': hashlib.sha256(base_bytes).hexdigest(),
              'baselineDesigns': len(original_ids), 'fragments': fragment_records, 'proposedNew': len(additions),
              'combinedCompositions': len(book['designs']), 'combinedSha256': hashlib.sha256(encoded).hexdigest(),
              'newDesigns': additions, 'status': 'data validated; not yet counted until actual Builder/browser verification'}
    report.write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n')
    return result

if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--baseline', required=True, type=Path)
    parser.add_argument('--fragment', action='append', required=True, type=Path)
    parser.add_argument('--output', required=True, type=Path)
    parser.add_argument('--report', required=True, type=Path)
    args = parser.parse_args()
    try:
        result = combine(args.baseline, args.fragment, args.output, args.report)
    except (ValueError, KeyError, TypeError, json.JSONDecodeError) as error:
        parser.exit(1, str(error) + '\n')
    print(json.dumps({key: result[key] for key in ['baselineDesigns', 'proposedNew', 'combinedCompositions', 'combinedSha256', 'status']}))
