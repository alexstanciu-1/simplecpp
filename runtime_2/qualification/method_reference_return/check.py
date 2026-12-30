"""Verify that a returned reference survives method receiver cleanup."""

import argparse
import json
import os
from pathlib import Path
import re
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from support_replay import artifact_record, digest


SUCCESS = b'free|9|receiver|scalar|drop|42|receiver|vector|drop|73|'


def project(path, sources):
    path.mkdir(parents=True)
    for name, source in sources.items():
        (path / name).write_text(source)
    (path / 'module.json').write_text(json.dumps({'entry': 'main.phs', 'sources': list(sources)}))
    return path


def build(sdk, app, flags):
    return subprocess.run([sdk / 'scpp', 'build', app, *flags], capture_output=True, timeout=30)


def build_llvm(sdk, app, mode, flags):
    built = build(sdk, app, flags)
    assert built.returncode == 0 and not built.stderr, built
    executable = Path(os.fsdecode(built.stdout.strip()))
    artifact_record(app, executable, mode)
    return executable


def execute(executable, status, stdout, stderr, arguments=()):
    result = subprocess.run([executable, *arguments], capture_output=True, timeout=10)
    assert (result.returncode, result.stdout, result.stderr) == (status, stdout, stderr), result


def emitted_ir(app, mode):
    generated = app / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_text())
    return {name: (generated / source).read_bytes() for name, source in receipt['sources'].items()}


def check_return_storage(entry):
    calls = re.findall(rb'^  (%call\.\d+) = call \{ ptr, i64 \} @fn_[^\n]+_member_\d+_(select(?:_vector)?)\(',
                       entry, re.M)
    assert {method for _, method in calls} == {b'select', b'select_vector'}
    for call, method in calls:
        ok = re.search(rb'^' + call[1:] + rb'\.ok:\n'
                       rb'  (%\w+) = extractvalue \{ ptr, i64 \} ' + re.escape(call) + rb', 0\n'
                       rb'  store ptr \1, ptr (%\w+)\n'
                       rb'  (%drop\.\d+) = load ptr, ptr %\w+\n'
                       rb'  call void @release\(ptr \3\)\n'
                       rb'  %\w+ = load ptr, ptr \2$', entry, re.M)
        assert ok is not None, (call, method)
        assert b'  ' + ok[2] + b' = alloca ptr, align 8\n' in entry
        denied = re.search(rb'^' + call[1:] + rb'\.fail:\n(.*?)^  br label', entry, re.M | re.S)
        assert denied is not None and b'@release(' in denied[1]
        assert b'extractvalue { ptr, i64 } ' + call + b', 0' not in denied[1]


def verify(sdk, work):
    sources = {name: (HERE / name).read_text() for name in ('main.phs', 'provider.phs')}
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        mode_work = work / mode
        app = project(mode_work / 'warm/app', sources)
        executable = build_llvm(sdk, app, mode, flags)
        execute(executable, 0, SUCCESS, b'')
        execute(executable, 1, b'free|9|receiver|scalar|drop|finally|77:9|', b'method failed\n', ('x',))
        execute(executable, 1, b'free|9|receiver|argument|drop|finally|77:9|', b'argument failed\n', ('x', 'y'))
        check_return_storage(emitted_ir(app, mode)['app/main.phs'])

        main = app / 'main.phs'
        provider = app / 'provider.phs'
        main.write_text(sources['main.phs'].replace('$items[0] = 73;', '$items[0] = 74;'))
        warm = build_llvm(sdk, app, mode, flags)
        execute(warm, 0, SUCCESS.replace(b'73|', b'74|'), b'')
        manifest = app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
        retained = (digest(warm), digest(manifest))
        provider.write_text(sources['provider.phs'].replace('function &select_vector', 'function &removed_vector'))
        denied = build(sdk, app, flags)
        assert denied.returncode == 1 and b'select_vector' in denied.stderr, denied
        assert (digest(warm), digest(manifest)) == retained
        main.write_text(sources['main.phs'])
        provider.write_text(sources['provider.phs'])
        execute(build_llvm(sdk, app, mode, flags), 0, SUCCESS, b'')
        fresh = project(mode_work / 'fresh/app', sources)
        build_llvm(sdk, fresh, mode, flags)
        assert emitted_ir(app, mode) == emitted_ir(fresh, mode)
        print(f'{mode} scalar and vector aliases, receiver cleanup, both throws, and fresh-equivalent recovery')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
