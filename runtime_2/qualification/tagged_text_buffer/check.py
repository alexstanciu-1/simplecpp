"""Qualify compact text and general managed enum ranges in an installed Runtime 2 SDK."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import struct
import subprocess


HERE = Path(__file__).resolve().parent
REPORT = struct.Struct('@NNN')
FIRST = b'L:first heap-backed string with counted\0text'
SECOND = b'second heap-backed string with counted\0text'
NEW = b'L:replacement heap-backed string long enough to need a new allocation'


def run(*command, env=None):
    return subprocess.run(command, env=env, capture_output=True, timeout=15)


def application(path, source):
    path.mkdir()
    (path / 'main.phs').write_text(source)
    (path / 'module.json').write_text(json.dumps(dict(name=path.name, entry='main.phs', sources=['main.phs'])))


def view(capacity, rows):
    return f'{capacity}:{len(rows)}'.encode() + b''.join(b'|' + row for row in rows)


def success(capacity, rows, right):
    return (b'ARM|GOT|FIN|' + view(capacity, rows)
            + b'|edited|' + view(100, (right, *rows[2:]))
            + b'|reset|63:0|kept|' + view(63, rows))


def verify_binary(binary, observer=None, *, right=b'R:'):
    prior = (right + b'prior', b'E')
    source = (FIRST, b'E', right + SECOND, b'L:')
    outcomes = [(63, source), (63, (NEW, b'E')), (90, prior), (63, source)]
    totals = []
    for mode, (capacity, rows) in enumerate(outcomes):
        arguments = ['arg'] * mode
        baseline = run(binary, *arguments)
        assert (baseline.returncode, baseline.stdout, baseline.stderr) == (0, success(capacity, rows, right), b''), baseline
        if observer is None:
            continue
        def observe(ordinal):
            env = dict(os.environ, LD_PRELOAD=str(observer), SCPP_PROJECTION_ALLOC_AT=str(ordinal))
            result = run(binary, *arguments, env=env)
            calls, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            assert (denied, live) == (bool(ordinal), 0), (ordinal, result)
            return calls, result.returncode, result.stdout, result.stderr[:-REPORT.size]

        count, status, stdout, stderr = observe(0)
        assert count >= (1 if mode == 2 else 2), (mode, count)
        assert (status, stdout, stderr) == (0, baseline.stdout, b'')
        rolled_back = b'ARM|FIN|' + view(63, prior) + b'|retry|' + view(capacity, rows)
        for ordinal in range(1, count + 1):
            assert observe(ordinal) == (ordinal, 1, rolled_back, b'allocation_failed\n'), (mode, ordinal)
        totals.append(count)
    return totals


def verify_application(sdk, app, observer, right):
    for mode, flags in [('debug', ()), ('release', ('--release',))]:
        built = run(sdk / 'scpp', 'build', app, *flags)
        assert (built.returncode, built.stderr) == (0, b''), built
        product = Path(built.stdout.decode().strip())
        generated = app / '.scpp' / mode / 'compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert manifest['format'] == 'scpp-llvm-text-v1', manifest
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings'))
        assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp'))
        for archive in map(Path, manifest['link_inputs']):
            assert archive.is_relative_to(sdk) and hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
        ir = (generated / manifest['sources'][f'{app.name}/main.phs']).read_bytes()
        assert b'%r_SharedSlots = type { [3 x i64], i64 }' in ir
        assert b'@physical.r_SharedSlots = private constant %physical {i64 32, i64 8,' in ir
        assert b'@tagged.text.r_SharedSlots.assign' in ir and b'[253 x i64]' in ir
        totals = verify_binary(product, observer, right=right)
        print(f'{app.name} {mode}: four checked scenarios and allocation denials {totals}', flush=True)


def qualify(sdk, work, references):
    work.mkdir()
    observer = work / 'allocation-observer.so'
    result = run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                 HERE.parent / 'selector_customer/projection_alloc.c', '-o', observer)
    assert result.returncode == 0, result
    for reference in references:
        verify_binary(reference)

    original = (HERE / 'main.phs').read_text()
    single = (original.replace('    case Right(string);\n', '')
              .replace('            SharedSlots::Right($text) => "R:" . $text,\n', '')
              .replace('SharedSlots::Right(', 'SharedSlots::Left('))
    for name, source, right in [('tagged_text', original, b'R:'), ('single_text', single, b'L:')]:
        app = work / name
        application(app, source)
        verify_application(sdk, app, observer, right)

    for name, declaration, first, second, arms, expected in [
        ('no_empty', 'case Left(string); case Right(string);', 'Left(TEXT)', 'Right(TEXT)',
         'Cell::Left($s) => "L:" . $s, Cell::Right($s) => "R:" . $s', b'R:TEXT|L:TEXT'),
        ('multiple_empty', 'case Left(string); case Empty; case Absent;', 'Left(TEXT)', 'Absent',
         'Cell::Left($s) => $s, Cell::Empty => "empty", Cell::Absent => "absent"', b'absent|TEXT'),
        ('mixed', 'case Left(string); case Count(int); case Empty;', 'Left(TEXT)', 'Count(7)',
         'Cell::Left($s) => $s, Cell::Count($n) => $n === 7 ? "seven" : "wrong", Cell::Empty => "empty"',
         b'seven|TEXT'),
        ('multiple', 'case Left(string,int); case Right(string); case Empty;', 'Left(TEXT,7)', 'Right(TEXT)',
         'Cell::Left($s,$n) => $n === 7 ? "L:" . $s : "wrong", Cell::Right($s) => "R:" . $s, Cell::Empty => "empty"',
         b'R:TEXT|L:TEXT'),
    ]:
        text = r'"heap-backed text with a counted\0 zero"'
        source = f'''enum Cell {{ {declaration} }}
function show_cell(Cell $value):string {{ return match ($value) {{ {arms} }}; }}
$rows buffer<Cell,2>;
$rows->construct_next(Cell::{first.replace('TEXT', text)});
$rows->grow_to(8);
$copy = $rows;
$rows->replace_initialized(0, Cell::{second.replace('TEXT', text)});
$first = $rows->read_initialized(0);
$second = $copy->read_initialized(0);
$rows->reset();
$copy->reset();
echo show_cell($first), "|", show_cell($second);
'''
        app = work / name
        application(app, source)
        for flags in [(), ('--release',)]:
            built = run(sdk / 'scpp', 'build', app, *flags)
            assert (built.returncode, built.stderr) == (0, b''), built
            result = run(Path(built.stdout.decode().strip()))
            output = expected.replace(b'TEXT', b'heap-backed text with a counted\0 zero')
            assert (result.returncode, result.stdout, result.stderr) == (0, output, b''), result
        print(f'{name}: Debug and Release verified', flush=True)

    app = work / 'oversize'
    application(app, 'enum Cell {case Left(string); case Right(string); case Empty;} $rows buffer<Cell,64>;')
    checked = run(sdk / 'scpp', 'check', app)
    assert checked.returncode == 1 and b'Inline buffer exceeds local storage budget' in checked.stderr, checked


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native-reference', action='append', type=Path, default=[],
                        help='optional independently built executable of the unchanged main.phs')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), [p.resolve() for p in args.native_reference])
