"""Verify ordinary installed named callbacks borrowing writable scalar storage."""

import argparse
import json
import os
from pathlib import Path
import re
import shutil
import struct
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
import rollback
from support_replay import artifact_record, digest


EXPECTED = b'32|11:11|22:22|8:8|32|finally|77:12|'
FAILURE = b'target failure\n'


def build(sdk, app, flags):
    return subprocess.run([sdk / 'scpp', 'build', app, *flags], capture_output=True, timeout=30)


def project(path, sources):
    path.mkdir(parents=True)
    for name, source in sources.items():
        (path / name).write_text(source)
    manifest = {'entry': 'main.phs', 'sources': list(sources), 'dependencies': {'runtime': {'modules': ['numeric']}}}
    (path / 'module.json').write_text(json.dumps(manifest))
    return path


def execute(executable, status, stdout, stderr):
    result = subprocess.run([executable], capture_output=True, timeout=10)
    assert (result.returncode, result.stdout, result.stderr) == (status, stdout, stderr), result


def successful_build(sdk, app, mode, flags):
    result = build(sdk, app, flags)
    assert result.returncode == 0 and not result.stderr, result
    executable = Path(os.fsdecode(result.stdout.strip()))
    artifact_record(app, executable, mode)
    return executable


def ir_units(app, mode):
    generated = app / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_text())
    return {name: (generated / source).read_bytes() for name, source in receipt['sources'].items()}


def verify(sdk, work):
    work.mkdir(parents=True)
    sources = {name: (HERE / name).read_text() for name in ('main.phs', 'provider.phs')}
    original = HERE.parents[2] / 'compiler/tests/compiler_capabilities/unified_callbacks/main.phs'
    excerpt = original.read_text().split('function edit_with<A,B>', 1)[1].split('// The output provider', 1)[0]
    writable = project(work / 'original-edit', {'main.phs': '$n = 11;\nfunction edit_with<A,B>' + excerpt})
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        mode_work = work / mode
        app = project(mode_work / 'warm/app', sources)
        execute(successful_build(sdk, writable, mode, flags), 0, b'|12:12', b'')
        exe = successful_build(sdk, app, mode, flags)
        execute(exe, 1, EXPECTED, FAILURE)
        provider_ir = ir_units(app, mode)['app/provider.phs']
        assert b'call { i64, i64 } @fn_relay(ptr %p0, ptr %p1)' in provider_ir
        assert len(re.findall(rb'call \{ i64, i64 \} %p0\(ptr %p1\)', provider_ir)) == 3
        assert re.search(rb'store i8 [^\n]+, ptr %p0', provider_ir)
        assert re.search(rb'fadd double [^\n]+\n  (%\w+) = bitcast double [^\n]+ to i64\n'
                         rb'  store i64 \1, ptr %p0', provider_ir)
        allocations = verify_cleanup(app, mode, mode_work)

        provider = app / 'provider.phs'
        edited = sources['provider.phs'].replace('$x += 1;\n    return (int)$x;', '$x += 2;\n    return (int)$x;')
        assert edited != sources['provider.phs']
        provider.write_text(edited)
        warm = successful_build(sdk, app, mode, flags)
        execute(warm, 1, EXPECTED.replace(b'22:22', b'23:23'), FAILURE)
        manifest = app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
        active = (digest(warm), digest(manifest))
        provider.write_text(edited.replace('function advance_byte', 'function removed_byte'))
        denied = build(sdk, app, flags)
        assert denied.returncode == 1 and b'advance_byte' in denied.stderr, denied
        assert (digest(warm), digest(manifest)) == active
        provider.write_text(sources['provider.phs'])
        execute(successful_build(sdk, app, mode, flags), 1, EXPECTED, FAILURE)
        fresh = project(mode_work / 'fresh/app', sources)
        successful_build(sdk, fresh, mode, flags)
        assert ir_units(app, mode) == ir_units(fresh, mode)

        for name, source, diagnostic in [
            ('returned-reference', 'function &relay_slot(callback<int&,int&> $cb,int &$n):int {return $cb($n);}',
             b'extended-signature (relay_slot)'),
            ('lambda', sources['main.phs'].replace('advance_word(...)', 'fn(int &$x):int=>$x'),
             b'Runtime 2 typed callbacks require a named synchronous target'),
        ]:
            negative = project(mode_work / name, sources | {'main.phs': source})
            refused = build(sdk, negative, flags)
            assert refused.returncode == 1 and diagnostic in refused.stderr, refused
        print(f'{mode} named writable scalar aliases, {allocations} allocations and zero live after failure, '
              'denied controls and fresh-equivalent recovery')


def verify_cleanup(app, mode, work):
    audit = work / 'checked-cleanup'
    audit.mkdir()
    (audit / 'gen').symlink_to(app / '.scpp' / mode / 'compiler/generated')
    exe = rollback.compile_probe(audit, audit, True)
    environment = dict(os.environ)
    environment.setdefault('ASAN_OPTIONS', 'halt_on_error=1:detect_leaks=0')
    result = subprocess.run([exe], capture_output=True, timeout=10, env=environment)
    assert (result.returncode, result.stdout, result.stderr[:-16]) == (1, EXPECTED, FAILURE), result
    calls, live = struct.unpack('<qq', result.stderr[-16:])
    assert calls > 0 and live == 0, (calls, live)
    return calls


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
