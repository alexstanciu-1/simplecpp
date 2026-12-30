"""Check the iPhone Simulator SDK pin and the exact outputs of its hosted smoke."""

import argparse
import hashlib
import json
from pathlib import Path
import re

ARCHIVE = 'libscpp_embedded_smoke_v1.a'
PHASES = ('initial', 'attached', 'detached')


def require(condition, message):
    if not condition:
        raise SystemExit(message)


def verify_bundle(bundle, expected):
    manifest = json.loads((bundle / 'manifest.json').read_text())
    require(manifest.get('target') == 'ios-arm64-simulator', 'Expected the ARM64 iPhone Simulator SDK')
    require(manifest.get('object_format') == 'macho', 'Expected the Mach-O SDK object format')
    require(re.fullmatch(r'runtime_2-[0-9a-f]{64}', manifest.get('abi', '')), 'Expected a Runtime 2 ABI pin')
    triple = manifest.get('triple', '')
    require(re.fullmatch(r'arm64-apple-ios[0-9]+\.[0-9]+(?:\.[0-9]+)?-simulator', triple),
            'Expected an ARM64 iPhone Simulator target triple')
    require(manifest.get('archive') == ARCHIVE, 'Unexpected SDK archive name')
    actual = hashlib.sha256((bundle / ARCHIVE).read_bytes()).hexdigest()
    require(actual == expected == manifest.get('sha256'), 'SDK archive digest mismatch')
    require((bundle / 'embedded_smoke.h').is_file(), 'Missing embedded C header')
    print(triple)


def verify_report(directory):
    receipt = json.loads((directory / 'report.json').read_text())
    require(receipt.get('failure') is None, f'iPhone app reported a failure: {receipt.get("failure")}')
    observations = receipt['observations']
    require(len(observations) == len(PHASES), 'Expected exactly three authored responses')
    for phase, ready, status, observation in zip(PHASES, (0, 1, 0), ('NeedsHost', 'Available', 'NeedsHost'), observations):
        artifact = f'{phase}.json'
        require(observation == dict(phase=phase, host_ready=ready, status=0, artifact=artifact),
                f'Unexpected iPhone host receipt for {phase}: {observation}')
        authored = json.loads((directory / artifact).read_text(encoding='utf-8'))
        require(authored.get('platform_info') == dict(os='IOS', architecture='Arm64', os_version=None),
                f'{phase}: incorrect authored platform facts')
        require(authored.get('webview_status') == status, f'{phase}: expected authored WebView status {status}')
        for field in ('text_ok', 'vector_ok', 'checked_failure_preserved', 'retry_ok'):
            require(authored.get(field) is True, f'{phase}: {field} failed')
        cleaned = authored.get('cleaned')
        require(type(cleaned) is int and cleaned == 1, f'{phase}: expected exactly one cleanup')
    print('Runtime 2 iPhone Simulator smoke passed: NeedsHost → Available → NeedsHost')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    commands = parser.add_subparsers(dest='command', required=True)
    bundle = commands.add_parser('bundle')
    bundle.add_argument('path', type=Path)
    bundle.add_argument('sha256')
    report = commands.add_parser('report')
    report.add_argument('path', type=Path)
    arguments = parser.parse_args()
    if arguments.command == 'bundle':
        verify_bundle(arguments.path, arguments.sha256)
    else:
        verify_report(arguments.path)
