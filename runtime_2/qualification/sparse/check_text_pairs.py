"""Qualify managed direct sparse methods through the installed source provider."""

import argparse
from collections import Counter
import json
import os
from pathlib import Path
import shutil
import struct
import subprocess
import sys

from check import HERE, invoke
from check_detached import build
from check_installed import installed
from check_synchronous import PROFILES

sys.path.insert(0, str(HERE.parent))
from support_replay import artifact_record


REPORT = struct.Struct('@NNN')
TEXT_PHASES = (
    (b'', b'matched|', b''),
    (b'insert|', b'insert|committed|original|inserted|', b'insert|original|absent|'),
    (b'copy|', b'copy|committed|source|copy|', b'copy|source|prior|'),
    (b'grow|', b'grow|committed|source|new-capacity|', b'grow|source|prior-capacity|'),
)
FIELD_PHASES = (
    (b'', b'matched|', b''),
    (b'field-copy|', b'field-copy|committed|source|copy|', b'field-copy|source|prior|'),
    (b'field-grow|', b'field-grow|committed|source|new-capacity|', b'field-grow|source|prior-capacity|'),
)


def check_faults(program, allocation, mode, trace):
    prefix, success, preserved = trace
    args = [program, *(['mode'] * mode)]

    def observe(deny):
        environment = dict(os.environ, LD_PRELOAD=str(allocation), SCPP_VECTOR_ALLOC_AT=str(deny))
        result = subprocess.run(args, capture_output=True, timeout=10, env=environment)
        calls, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
        return result, (calls, denied, live), result.stderr[:-REPORT.size]

    result, (calls, denied, live), stderr = observe(0)
    assert (result.returncode, result.stdout, stderr, denied, live) == (0, success, b'', 0, 0), result
    assert calls > 0, result
    if not preserved:
        return Counter()

    sizes = Counter()
    committed = prefix + b'committed|'
    for ordinal in range(1, calls + 1):
        failed, (reached, width, outstanding), stderr = observe(ordinal)
        assert (failed.returncode, stderr, outstanding) == (1, b'allocation_failed\n', 0), failed
        assert reached >= ordinal and width > 0, failed
        if failed.stdout == preserved:
            sizes[width] += 1
        elif failed.stdout:
            assert failed.stdout.startswith(committed) and success.startswith(failed.stdout), failed

    retried, (_, retry_denied, retry_live), stderr = observe(0)
    assert (retried.returncode, retried.stdout, stderr, retry_denied, retry_live) == (0, success, b'', 0, 0), retried
    print(f'{prefix.decode().rstrip("|")}: {calls} denials, {sizes.total()} prior-state observations and successful rerun')
    return sizes


def check_program(stage, project, mode, flags, pin, stride):
    program = build(stage, project, flags)
    artifacts = artifact_record(project, program, mode)
    generated = project / f'.scpp/{mode}/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert manifest['private_sparse_cursor_pin'] == pin
    imported = f'runtime-sparse-cursor/{pin}/table.phs'
    provider = (generated / manifest['sources'][imported]).read_text()
    assert 'call %member @sparse.member(' in provider and '@sparse.retire_rows(' in provider
    units = [generated / filename for filename in manifest['sources'].values()]
    descriptor = f'constant %physical {{i64 {stride}, i64 8, ptr @compound.acquire, ptr @compound.retire'
    assert any(descriptor in unit.read_text() for unit in units), descriptor
    for unit in units:
        verified = invoke('opt-18', '-passes=verify', '-disable-output', unit)
        assert verified.returncode == 0, verified
    return program, artifacts['manifest']


def verify(stage, work):
    work.mkdir()
    _, pin = installed(stage)
    project = work / 'text-pairs'
    shutil.copytree(HERE / 'text_pairs', project)
    oracle = HERE.parents[2] / 'compiler/tests/compiler_capabilities/rt2'
    field = work / 'mixed-field'
    shutil.copytree(HERE / 'mixed_field', field)
    shutil.copyfile(oracle / 'exercise.inc', field / 'exercise.phs')
    source = (oracle / 'client.inc').read_text()
    original_marker = '$strings SparseProbe<string,string>;'
    original = work / 'original'
    original.mkdir()
    (original / 'main.phs').write_text(original_marker + source.split(original_marker, 1)[1]
                                      .split('$permuted', 1)[0] + '\necho "verified";\n')
    module = json.loads((project / 'module.json').read_bytes())
    (original / 'module.json').write_text(json.dumps(dict(module, name='original', sources=['main.phs'])))

    allocation = work / 'allocation.so'
    compiled = invoke('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                      HERE.parent / 'authored_scheduler/vector_inputs/allocation.c', '-o', allocation)
    assert compiled.returncode == 0, compiled

    for mode, flags in PROFILES:
        program, manifest = check_program(stage, project, mode, flags, pin, 48)
        preceding = invoke(build(stage, original, flags))
        assert (preceding.returncode, preceding.stdout, preceding.stderr) == (0, b'verified', b''), preceding
        _, inserted, copied, grown = (check_faults(program, allocation, ordinal, trace)
                                      for ordinal, trace in enumerate(TEXT_PHASES))
        # Two field copies follow the two staged call operands on insertion.
        assert sorted(inserted.values()) == [2, 2], inserted
        assert copied[31] and copied[15 * 48] and copied.total() >= 6, copied
        assert grown[271] and grown[255 * 48], grown
        print(f'{mode}: original and managed sparse witnesses passed at {pin}, manifest {manifest}')

        program, manifest = check_program(stage, field, mode, flags, pin, 32)
        _, copied, grown = (check_faults(program, allocation, ordinal, trace)
                            for ordinal, trace in enumerate(FIELD_PHASES))
        assert copied[31] and copied[15 * 32] and copied.total() >= 4, copied
        assert grown[271] and grown[255 * 32], grown
        print(f'{mode}: original mixed sparse field and rollback passed at {pin}, manifest {manifest}')

    # A stock source provider still exposes checked traversal only for the verified integer pair.
    for arguments in ('string,string', 'string,int'):
        (original / 'main.phs').write_text(f'$table SparseProbe<{arguments}>; foreach ($table as $value) echo $value;\n')
        denied = invoke(stage / 'scpp', 'build', original)
        assert denied.returncode == 1 and b'foreach' in denied.stderr.lower(), denied


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve())
