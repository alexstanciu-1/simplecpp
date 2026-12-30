"""Qualify the published multilevel derived exception constructor and rethrow."""

import argparse
import json
from pathlib import Path
import shutil
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from rollback import compile_probe, run

EXPECTED = b'absent|expired|0|11|7|DDconstructor failed|done'
ENTRY = 'constructor_nullable_exception_main.phs'


def observe(program):
    result = subprocess.run([program.resolve()], capture_output=True, timeout=10)
    assert (result.returncode, result.stdout, result.stderr) == (0, EXPECTED, b''), result


def verify(stage, work, native):
    work.mkdir()
    project = work / 'constructor'
    project.mkdir()
    shutil.copyfile(HERE / 'constructor_main.phs', project / ENTRY)
    published = HERE.parents[2] / 'compiler/tests/fixtures/lowered_ir/error_result/provider.phs'
    shutil.copyfile(published, project / 'provider.phs')
    (project / 'module.json').write_text(json.dumps({
        'name': 'exception_construction', 'general_api': True, 'entry': ENTRY,
        'sources': [ENTRY, 'provider.phs'],
    }))
    if native:
        observe(native)

    for mode in ('debug', 'release'):
        options = ('--release',) if mode == 'release' else ()
        build = subprocess.run([stage / 'scpp', 'build', *options, project], capture_output=True, timeout=15)
        assert build.returncode == 0 and not build.stderr, build
        observe(Path(build.stdout.decode().strip()))
        generated = project / '.scpp' / mode / 'compiler' / 'generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
        main = (generated / manifest['sources'][manifest['entry']]).read_text()
        assert '%r_ParseFailure = type { %r_LocatedFailure, %ir_nullable_int64 }' in main
        assert 'ptr @owner.exception.prefix, ptr @owner.type.ParseFailure, ptr @owner.type.LocatedFailure' in main

        audit = work / ('allocations-' + mode)
        audit.mkdir()
        (audit / 'gen').symlink_to(generated)
        probe = compile_probe(audit, audit, sanitize=True)
        total, result = run(probe, 0)
        assert total > 0 and result == EXPECTED, (total, result)
        interrupted_constructor = b'absent|expired|0|11|D'
        failure_outputs = set()
        for ordinal in range(1, total + 1):
            _, output = run(probe, ordinal)
            assert EXPECTED.startswith(output) or output == interrupted_constructor, (ordinal, output)
            failure_outputs.add(output)
        assert interrupted_constructor in failure_outputs, failure_outputs
        print(f'{mode} derived constructor and rethrow verified, {total} denials and zero live allocations', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, help='Native preview executable of the same two units')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
