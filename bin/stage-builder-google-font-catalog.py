#!/usr/bin/env python3
"""Stage selected or all Builder fonts from a fully fetched, pinned mirror."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import importlib.util
import json
from pathlib import Path
import subprocess
import sys


def installer_module():
    spec = importlib.util.spec_from_file_location(
        'builder_google_font_installer', Path(__file__).with_name('install-builder-google-font.py'))
    if spec is None or spec.loader is None:
        raise RuntimeError('Cannot load the Builder font installer')
    installer = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(installer)
    return installer


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('mirror', type=Path, help='Local Git object store containing the pinned Google Fonts commit and blobs')
    parser.add_argument('output', type=Path, help='New or existing private package directory, not a document root')
    parser.add_argument('--family', action='append', default=[], help='Exact catalog ID; repeat to stage only selected families')
    parser.add_argument('--jobs', type=int, choices=range(1, 5), default=2, help='Concurrent conversions (default 2)')
    args = parser.parse_args()
    installer = installer_module()
    catalog = json.loads(installer.CATALOG.read_bytes())['families']
    if any(slug not in catalog for slug in args.family):
        parser.error('Every --family must be an exact Builder catalog ID')
    slugs = list(dict.fromkeys(args.family)) if args.family else sorted(catalog)
    try:
        snapshot = installer.GitSnapshot(args.mirror)
        if args.output.resolve() != args.output.absolute():
            raise ValueError('Provide a canonical private package directory without symlinks')
        args.output.mkdir(mode=0o700, parents=True, exist_ok=True)
    except (OSError, ValueError, subprocess.TimeoutExpired) as error:
        parser.exit(2, f'Cannot stage catalog: {error}\n')

    def stage(slug):
        target = args.output / slug
        if target.is_dir() and not target.is_symlink():
            return slug, 'already present (reindex to verify)', 'present'
        try:
            installer.install(slug, args.output, woff2=True, snapshot=snapshot)
            return slug, 'staged', 'staged'
        except (ValueError, OSError, subprocess.TimeoutExpired) as error:
            return slug, f'not staged: {error}', 'failed'
        except Exception as error:
            # A broken font must not prevent unrelated families from staging.
            return slug, f'not staged: unexpected {type(error).__name__}', 'failed'

    counts = {'staged': 0, 'present': 0, 'failed': 0}
    with ThreadPoolExecutor(max_workers=args.jobs) as workers:
        for slug, result, status in workers.map(stage, slugs):
            counts[status] += 1
            print(f'{slug}: {result}', flush=True)
    print(json.dumps(counts, sort_keys=True))
    return 1 if counts['failed'] else 0


if __name__ == '__main__':
    sys.exit(main())
