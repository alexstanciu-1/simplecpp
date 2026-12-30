"""Compare authored traversal and three-buffer rollback with the native Customer catalog."""

import argparse
import json
import os
from pathlib import Path
import shutil
import struct
import subprocess

from check import HERE, manifest, run
from generate_traversal import generate
from projection_check import MODES, NAMES, audit_build, receipt, verify_layout


POPULATED = r'{"Id":3,"Active":true,"Address":{"City":{"Name":"heap-backed city with counted \u0000 text"}},"Codes":[5,8,19],"Towns":[{"Name":"common heap-backed town\u0000 name"},{"Name":"common heap-backed town\u0000 name"}]}'
EMPTY = '{"Id":0,"Active":false,"Codes":[],"Towns":[],"Address":{"City":{"Name":""}}}'
REPORT = struct.Struct('@NNN')


def build_native(native_checkout, model, work):
    native = work / 'native-customer'
    includes = native_checkout / 'runtime/generated/public'
    archives = native_checkout / 'build/clang'
    run('clang++-18', '-std=c++23', '-stdlib=libc++', '-O1', '-I', model, '-I', includes,
        HERE / 'traversal_native.cpp', archives / 'libscpp_json.a', archives / 'libscpp_runtime.a',
        '-o', native)
    return native


def count_allocations(binary, interpose, prior, expected):
    def measure(mode, ordinal):
        env = os.environ | {'LD_PRELOAD': str(interpose), 'SCPP_PROJECTION_ALLOC_AT': str(ordinal)}
        result = subprocess.run([binary, mode, POPULATED], env=env, capture_output=True, timeout=5)
        count, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
        assert live == 0 and denied == bool(ordinal), result
        return count, result.returncode, result.stdout, result.stderr[:-REPORT.size]

    counts = []
    for mode, output in expected.items():
        count, status, stdout, stderr = measure(mode, 0)
        assert count and (status, stdout, stderr) == (0, output, b'')
        for ordinal in range(1, count + 1):
            _, status, stdout, stderr = measure(mode, ordinal)
            assert (status, stdout, stderr) == (1, b'ARM|FIN|' + prior, b'allocation_failed\n'), (mode, ordinal, status, stdout, stderr)
        counts.append(count)
    return counts


def qualify(sdk, artifact, native_checkout, native_model, plan, work):
    work.mkdir()
    detached = work / 'detached provider'
    selected = json.loads((artifact / 'module.json').read_bytes())['publication']
    detached.mkdir()
    shutil.copyfile(artifact / 'module.json', detached / 'module.json')
    shutil.copytree(artifact / selected, detached / selected)
    meta, archives = receipt(detached)
    verify_layout(meta)
    assert all(file.suffix in ('.a', '.json') for file in detached.rglob('*') if file.is_file())
    native = build_native(native_checkout, native_model, work)
    project = work / 'application'
    authored = ['traversal_consumer.phs', 'traversal_sink.phs', 'traversal_dump.phs']
    manifest(project, name='selector_traversal', entry=authored[0], general_api=True,
             sources=[*authored, 'walk.phs'], dependencies={meta['module']: {'path': str(detached)}})
    for source in authored:
        shutil.copyfile(HERE / source, project / source)
    (project / 'walk.phs').write_text(generate(json.loads(plan.read_bytes()), NAMES))

    oracle = {(mode, wire): run(native, mode, wire) for mode, wires in (
        ('trace', (POPULATED, EMPTY)), ('rows', (POPULATED, EMPTY)),
        ('reuse', (POPULATED, EMPTY)), ('fail', (POPULATED,)),
    ) for wire in wires}
    prior = run(native, 'prior', POPULATED)
    assert oracle['fail', POPULATED] == b'row rejected\n' + prior
    assert b'C:3:-1:Name:S:29:common heap-backed town\0 name\n' in prior
    assert b'C:4:-1:Name:S:29:common heap-backed town\0 name\n' in prior
    assert b'R:29:5:0:Towns:Town:absent\n' in oracle['reuse', POPULATED]
    assert b'R:29:5:1:Towns:Town:absent\n' in oracle['reuse', POPULATED]
    assert b'L:0:Codes:0\nL:0:Towns:0\n' in oracle['rows', EMPTY]
    interpose = work / 'allocation.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        HERE / 'projection_alloc.c', '-o', interpose)
    for mode, flags in MODES:
        executable, _ = audit_build(sdk / 'scpp', project, mode, flags, archives)
        for (case, wire), expected in oracle.items():
            assert run(executable, case, wire) == expected
        success, late = count_allocations(executable, interpose, prior, {
            'alloc': b'ARM|GOT|FIN|' + oracle['rows', POPULATED],
            'alloc_fail': b'ARM|GOT|row rejected\nFIN|' + prior,
        })
        print(f'{mode} {selected} matched {len(oracle)} native traces and preserved all three buffers '
              f'on {success} success-path and {late} late-throw allocation denials.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('sdk', 'artifact', 'native_checkout', 'native_model', 'plan', 'work'):
        parser.add_argument(name, type=Path)
    args = parser.parse_args()
    qualify(*(path.resolve() for path in (args.sdk, args.artifact, args.native_checkout, args.native_model, args.plan, args.work)))
