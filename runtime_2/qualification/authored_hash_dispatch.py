"""Verify that virtual methods borrow the exact authored hash slot."""

import argparse
import json
import os
from pathlib import Path
import re
import subprocess

from support_replay import artifact_record, digest


ROOT = Path(__file__).resolve().parents[2]
SOURCE = ROOT / 'compiler/tests/fixtures/lowered_ir/hash_prices/main.phs'
EXPECTED = b'9:A\0B=9;A=7;22:13:7/31:'
MISSING = b'hash_missing_key\n'


def project(path, source):
    path.mkdir(parents=True)
    (path / 'main.phs').write_text(source)
    (path / 'module.json').write_text('{"entry":"main.phs","sources":["main.phs"]}\n')
    return path


def build(sdk, app, flags):
    return subprocess.run([sdk / 'scpp', 'build', app, *flags], capture_output=True, timeout=30)


def build_llvm(sdk, app, mode, flags):
    result = build(sdk, app, flags)
    assert result.returncode == 0 and not result.stderr, result
    executable = Path(os.fsdecode(result.stdout.strip()))
    artifact_record(app, executable, mode)
    return executable


def execute(executable, status, stdout, stderr, arguments=()):
    result = subprocess.run([executable, *arguments], capture_output=True, timeout=10)
    assert (result.returncode, result.stdout, result.stderr) == (status, stdout, stderr), result


def emitted_ir(app, mode):
    generated = app / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_text())
    return {name: (generated / source).read_bytes() for name, source in receipt['sources'].items()}


def check_dispatch(entry):
    for symbol in (b'apply_flags', b'apply_base'):
        method = re.search(rb'^define i64 @fn_' + symbol + rb'\(ptr %p0, ptr %p1\) \{\n(.*?)^\}', entry, re.M | re.S)
        assert method is not None, symbol
        assert re.search(rb'call i64 %call\.\d+\.target\(ptr %p1, ptr %\w+\)', method[1]), symbol
        if symbol == b'apply_flags':
            assert b'ptr @owner.slot.Q_10_FlagWriter_member_5_apply' in method[1]


def verify(sdk, work):
    original = SOURCE.read_text()
    readonly = ('\nfunction forbidden(FlagWriter $writer, const hash<bool,string> &$flags):void '
                '{$writer->apply($flags);}\n')
    wrong_type = readonly.replace('const hash<bool,string>', 'hash<int,string>')
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        mode_work = work / mode
        app = project(mode_work / 'warm/app', original)
        executable = build_llvm(sdk, app, mode, flags)
        execute(executable, 0, EXPECTED, b'')
        for count in (1, 2, 3):
            execute(executable, 1, EXPECTED, MISSING, ('x',) * count)
        check_dispatch(emitted_ir(app, mode)['app/main.phs'])

        source = app / 'main.phs'
        edited = original.replace('$flags["derived"] = true;', '$flags["derived"] = false;')
        assert edited != original
        source.write_text(edited)
        warm = build_llvm(sdk, app, mode, flags)
        execute(warm, 62, b'', b'')
        manifest = app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
        retained = (digest(warm), digest(manifest))
        source.write_text(edited + readonly)
        denied = build(sdk, app, flags)
        assert denied.returncode == 1 and b'Cannot write through read-only reference' in denied.stderr, denied
        assert (digest(warm), digest(manifest)) == retained
        source.write_text(original)
        execute(build_llvm(sdk, app, mode, flags), 0, EXPECTED, b'')
        fresh = project(mode_work / 'fresh/app', original)
        build_llvm(sdk, fresh, mode, flags)
        assert emitted_ir(app, mode) == emitted_ir(fresh, mode)

        for name, text, diagnostic in [
            ('wrong-hash', original + wrong_type, b'Reference argument requires exact storage type'),
            ('arbitrary-record',
             'struct Row {public int $n;} interface Writer {public function apply(Row &$row):void;}',
             b'Writable inline record parameters require a direct synchronous call'),
        ]:
            negative = project(mode_work / name, text)
            denied = build(sdk, negative, flags)
            assert denied.returncode == 1 and diagnostic in denied.stderr, denied
        print(f'{mode} original aliases and missing-key traces, denied invalid borrows, fresh-equivalent recovery')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
