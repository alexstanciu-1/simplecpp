"""Select an available ARM64-hosted iPhone and classify the observed OS separately from the SDK."""

import argparse
import json
from pathlib import Path
import re
import sys

MINIMUM = (18, 0, 0)
STATES = ('Booted', 'Booting', 'Shutdown')


def version(value):
    if not isinstance(value, str) or not re.fullmatch(r'[0-9]+\.[0-9]+(?:\.[0-9]+)?', value):
        raise SystemExit(f'Invalid Simulator OS version {value!r}')
    major, minor, *patch = map(int, value.split('.'))
    return major, minor, patch[0] if patch else 0


def runtimes(inventory):
    return {row['identifier']: row for row in inventory['runtimes']
            if row.get('isAvailable') and row['identifier'].startswith('com.apple.CoreSimulator.SimRuntime.iOS-')}


def select(inventory, requested='', minimum=False):
    candidates = []
    for identifier, runtime in runtimes(inventory).items():
        os = version(runtime['version'])
        if os[0] != 18 or (minimum and os != MINIMUM):
            continue
        for device in inventory['devices'].get(identifier, []):
            if (not device.get('isAvailable') or not device['name'].startswith('iPhone')
                    or device['state'] not in STATES or (requested and device['udid'] != requested)):
                continue
            candidates.append(dict(runtime=identifier, version=runtime['version'], build=runtime.get('buildversion'),
                                   name=device['name'], udid=device['udid'], state=device['state']))
    if not candidates:
        wanted = '18.0' if minimum else '18.x'
        raise SystemExit(f'No usable iOS {wanted} iPhone Simulator for {requested or "automatic selection"}')
    return min(candidates, key=lambda row: (version(row['version']), row['name'] != 'iPhone SE (3rd generation)',
                                             STATES.index(row['state']), row['udid']))


def confirm(selected, observed, minimum):
    actual = version(observed)
    if actual != version(selected['version']) or actual[0] != 18:
        raise SystemExit(f"Simulator selected iOS {selected['version']} but the app observed {observed}")
    if minimum and actual != MINIMUM:
        raise SystemExit(f'Expected the iOS 18.0 minimum, observed {observed}')
    return 'minimum' if actual == MINIMUM else 'later'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--policy', choices=('minimum', 'prefer'), default='prefer')
    parser.add_argument('--udid', default='')
    parser.add_argument('--reports', type=Path)
    args = parser.parse_args()
    inventory = json.load(sys.stdin)
    if args.reports is None:
        # The isolated minimum workflow can install an absent runtime before creating its device.
        print(next((key for key, row in runtimes(inventory).items() if version(row['version']) == MINIMUM), ''))
    else:
        device = select(inventory, args.udid, args.policy == 'minimum')
        label = 'minimum' if version(device['version']) == MINIMUM else 'later'
        destination = args.reports / label
        destination.mkdir(parents=True)
        (destination / 'simulator.json').write_text(json.dumps(device, indent=2) + '\n')
        print(device['udid'], device['state'], label)
