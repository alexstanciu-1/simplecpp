"""Replay checked buffer index errors with the installed LLVM 2 launcher."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import struct
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
import rollback
from installed_generic_exports import run, write_manifest


BOUNDS = b'buffer_index_out_of_range\n'
ORDERED = b'caught|buffer_index_out_of_range||0|finally|7|9|'
DICT = b'caught|1|false|finally|1|false|7|'


def project(work, name, source, dependencies=None):
    target = work / name
    target.mkdir()
    shutil.copyfile(source, target / 'main.phs')
    write_manifest(target, name, 'main.phs', dependencies or {})
    return target


def check_run(program, arguments, outcome):
    result = subprocess.run([program, *arguments], capture_output=True, timeout=15)
    assert (result.returncode, result.stdout, result.stderr) == outcome, result


def check_acquisition(app, mode, work):
    audit = work / (mode + '-allocator')
    audit.mkdir()
    (audit / 'gen').symlink_to(app / '.scpp' / mode / 'compiler/generated')
    probe = rollback.compile_probe(audit, audit, False)
    denials = (b'', b'allocation_failed\n', BOUNDS, BOUNDS)
    for ordinal, message in enumerate(denials):
        trace = b'inner|7|outer|7|9|' if ordinal else b'inner|7|caught|outer|7|9|'
        calls = ordinal or len(denials) - 1
        check_run(probe, ['x'] * ordinal, (int(bool(ordinal)), trace, message + struct.pack('<qq', calls, 0)))


def check_library(launcher, work):
    provider = work / 'library'
    provider.mkdir()
    shutil.copyfile(HERE / 'library.phs', provider / 'ops.phs')
    write_manifest(provider, 'readers', 'ops.phs', {}, library=True)
    package = Path(run([launcher, 'build', provider]).decode().strip())
    detached = work / 'detached'
    shutil.copytree(package, detached)
    assert not list(detached.rglob('*.phs'))
    provider.rename(work / 'original-library')
    pin = json.loads((detached / 'module.json').read_bytes())['publication']
    interface = (detached / pin / 'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == pin
    contract = json.loads(interface)
    assert 'canonical-string' in contract['services'], contract
    archives = {detached / pin / (digest + '.a') for digest in contract['archives']}
    for archive in archives:
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    client = project(work, 'library_client', HERE / 'client.phs', {'readers': 'detached'})
    return client, archives


def verify(sdk, work, previous_dict):
    launcher = sdk / 'scpp'
    work.mkdir(parents=True)
    ordered = project(work, 'ordered', HERE / 'ordered.phs')
    diagnostics = project(work, 'diagnostics', HERE / 'diagnostics.phs')
    derived = project(work, 'derived', HERE / 'derived.phs')
    rollback_app = project(work, 'rollback', HERE / 'rollback.phs')
    foreign = project(work, 'foreign_control', HERE / 'foreign.phs')
    client, archives = check_library(launcher, work)
    previous = None
    if previous_dict is not None:
        shutil.copytree(previous_dict, work / 'previous')
        previous = project(work, 'previous_client', HERE.parent / 'installed_generic_record_dict/checked.phs',
                           {'boxes': 'previous'})
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        def build(app):
            return Path(run([launcher, 'build', app, *flags]).decode().strip())

        program = build(ordered)
        check_run(program, [], (0, b'receiver|index|' + ORDERED, b''))
        check_run(program, ['replace'], (0, b'receiver|index|value|' + ORDERED, b''))
        program = build(diagnostics)
        for args, message in (([], b'buffer_full'),
                              (['capacity'], b'buffer_capacity_out_of_range'),
                              (['truncate', 'bound'], b'buffer_truncate_out_of_range')):
            check_run(program, args, (0, b'caught|' + message + b'|finally|9|', b''))
        program = build(derived)
        check_run(program, [], (0, b'base|buffer_index_out_of_range|finally|9|', b''))
        check_run(program, ['typed'], (0, b'derived|finally|9|', b''))
        check_run(build(rollback_app), [], (0, b'inner|7|caught|outer|7|9|', b''))
        check_acquisition(rollback_app, mode, work)
        check_run(build(foreign), [], (1, b'finally|old|', b'htmlspecialchars(): encoding must be UTF-8\n'))
        check_run(build(client), [], (0, b'9|-1', b''))
        manifest = client / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
        receipt = json.loads(manifest.read_bytes())
        assert archives <= set(map(Path, receipt['link_inputs'])), receipt
        assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), receipt
        assert not any(receipt['adapters'].values()), receipt
        if previous is not None:
            program = build(previous)
            check_run(program, [], (0, DICT, b''))
            check_run(program, ['missing'], (0, DICT, b''))
    print('Checked buffer order, origin, counted allocation rollback, and foreign control passed in Debug and Release.')
    if previous is not None:
        print('The previously published detached Dict package also passed in both modes.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--previous-dict', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.previous_dict)
