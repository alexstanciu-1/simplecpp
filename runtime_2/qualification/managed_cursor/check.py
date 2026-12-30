"""Check an installed generator with one owned text capture and a finalizer reading it."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import runpy
import subprocess

PRODUCER = '''Iterator<int> protected_cpp(string label) {
    echo "P";
    try { yield 8; }
    finally { echo "F[", label, "]"; }
}

Iterator<int> failing_cpp(string label) {
    try { yield 9; resume_failure(); }
    finally { echo "G[", label, "]"; }
}
'''

SUPPORT = '''function resume_failure():void { throw new Exception("advance"); }
function relay(cursor<protected_cpp> $source):cursor<protected_cpp> { return move($source); }
'''

MAIN = r'''function unstarted(string $source):void {
    $cursor = protected_cpp($source);
    echo "U";
}

function abandon(string $source):void {
    $cursor = protected_cpp($source);
    foreach ($cursor as $value) { echo $value; break; }
    echo "B";
}

$label string = "original capture bytes longer than inline\0tail";
unstarted($label);
echo "|";
$cursor = protected_cpp($label);
$label = "rebound";
foreach ($cursor as $value) { echo $value; break; }
$moved = relay(move($cursor));
foreach ($moved as $value) { echo "unexpected"; }
foreach ($moved as $value) { echo "unexpected"; }
echo "|";
abandon("heap-backed text abandoned by a named cursor");
echo "|";
foreach (protected_cpp("short") as $value) { echo $value; break; }
echo "|";
$failing = failing_cpp("heap-backed text from a failing producer");
try { foreach ($failing as $value) { echo $value; } }
catch (Exception $failure) { echo "C[", $failure->get_message(), "]"; }
foreach ($failing as $value) { echo "unexpected"; }
'''

EXPECTED = (
    b'U|P8F[original capture bytes longer than inline\0tail]'
    b'|P8BF[heap-backed text abandoned by a named cursor]|P8F[short]'
    b'|9G[heap-backed text from a failing producer]C[advance]'
)


FROZEN = Path(__file__).resolve().parents[3] / 'compiler/tests/compiler_capabilities'
NESTED_EXPECTED = b'1A2DIS5RO5!E1ADIS5O5!E1ADIS5O5!ECnew1ADIS5O5!E1ADIS5O5!ECkept'
NESTED_MOVE = r'''function relay(cursor<nested> $source):cursor<nested> { return move($source); }
function unopened(string $suffix):void { $unused = nested(0, $suffix); echo "U"; }
$suffix = "heap-backed suffix surviving the move\0tail";
unopened($suffix);
$a = nested(0, $suffix);
foreach ($a as $v) { echo $v; break; }
$b = relay(move($a));
$suffix = "rebound";
foreach ($b as $v) { echo $v; }
foreach ($b as $v) { echo "unexpected"; }
'''
NESTED_MOVE_EXPECTED = b'U12DIS5RO5heap-backed suffix surviving the move\0tailE'


def run(*command):
    result = subprocess.run(command, env=os.environ | {'XDEBUG_MODE': 'off'},
                            capture_output=True, timeout=30)
    assert (result.returncode, result.stderr) == (0, b''), result
    return result.stdout


def check(sdk, app):
    assert not app.is_relative_to(sdk)
    assert not (sdk / 'compiler/05_backend/emit_cpp').exists()
    app.mkdir()
    (app / 'main.phs').write_text(MAIN)
    (app / 'producer.cpp').write_text(PRODUCER)
    (app / 'support.phs').write_text(SUPPORT)
    (app / 'module.json').write_text(json.dumps(dict(
        name='managed_cursor', general_api=True, entry='main.phs', sources=['main.phs', 'producer.cpp', 'support.phs'],
    )))
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        product = Path(os.fsdecode(run(sdk / 'scpp', 'build', app, *flags).strip()))
        assert run(product) == EXPECTED
        generated = app / '.scpp' / mode / 'compiler/generated'
        receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
        assert receipt['format'] == 'scpp-llvm-text-v1', receipt
        assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
        assert not any(receipt['adapters'].values()), receipt
        units = {source: (generated / filename).read_bytes() for source, filename in receipt['sources'].items()}
        assert all(hashlib.sha256(unit).hexdigest() == receipt['artifacts'][receipt['sources'][source]]
                   for source, unit in units.items())
        frame = b'%r2.cursor.frame.protected_cpp = type { i32, i32, [3 x i64] }'
        assert frame in units['managed_cursor/main.phs'] and frame in units['managed_cursor/producer.cpp']
        assert b'define internal void @cursor_retire_protected_cpp' in units['managed_cursor/producer.cpp']
        assert not any(path.suffix in ('.cc','.cpp','.hpp') for path in generated.rglob('*'))
        needed = run('readelf', '-d', product)
        assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed
        print(f'{mode}: unstarted cleanup, move, early close, exhaustion and failed advance matched.', flush=True)


def check_nested(sdk, app):
    provider = (FROZEN / 'generator_finally_provider.phs').read_text()
    original = (FROZEN / 'generator_finally.phs').read_text()
    guards = provider.split('\n\n', 1)[0]
    nested = provider[provider.index('function nested('):provider.index('function repeat_regions(')]
    caller = original[:original.index('function consumer_failure(')]
    caller += '\n'.join(line for line in original.splitlines() if line.startswith('run_nested(')) + '\n'
    for name, main, expected in [('nested', caller, NESTED_EXPECTED), ('nested_move', NESTED_MOVE, NESTED_MOVE_EXPECTED)]:
        project = app / name
        project.mkdir()
        (project / 'provider.phs').write_text(guards + '\n\n' + nested)
        (project / 'main.phs').write_text(main)
        (project / 'module.json').write_text(json.dumps(dict(
            name=name, entry='main.phs', sources=['main.phs', 'provider.phs'],
        )))
        for mode, flags in [('debug', []), ('release', ['--release'])]:
            product = Path(os.fsdecode(run(sdk / 'scpp', 'build', project, *flags).strip()))
            assert run(product) == expected
            emitted = project / '.scpp' / mode / 'compiler/generated'
            manifest = json.loads((emitted / 'llvm-manifest.json').read_bytes())
            assert manifest['format'] == 'scpp-llvm-text-v1', manifest
            assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
            assert not any(manifest['adapters'].values()), manifest
            frame = b'%r2.cursor.frame.nested = type { i32, i32, i64, [3 x i64], i64, [3 x i64] }'
            for source in ('main.phs', 'provider.phs'):
                unit = emitted / manifest['sources'][f'{name}/{source}']
                assert frame in unit.read_bytes(), unit
            needed = run('readelf', '-d', product)
            assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed
            print(f'{name} {mode}: exact nested finalization matched.', flush=True)


def check_frozen(sdk, app):
    fixture = 'generator_finally'
    original = runpy.run_path(str(FROZEN / 'run.py'))
    app.mkdir()
    original['stage_fixture'](fixture, app)
    checks = [
        ([], 0, original['SUCCESS_OUTPUT'][fixture], b''),
        *[(['arg'] * count, 1, out, error) for count, out, error in original['RUNTIME_FAILURES'][fixture]],
        # The preview terminate-handler control is independent of this ordinary exit status.
        (['abandon', 'throw'], 1, b'TU', b''),
    ]
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        product = Path(os.fsdecode(run(sdk / 'scpp', 'build', app, *flags).strip()))
        for args, code, stdout, stderr in checks:
            result = subprocess.run([product, *args], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (code, stdout, stderr), result
        emitted = app / '.scpp' / mode / 'compiler/generated'
        manifest = json.loads((emitted / 'llvm-manifest.json').read_bytes())
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
        assert not any(manifest['adapters'].values()), manifest
        frame = b'%r2.cursor.frame.local_cleanup = type { i32, i32, i64, i64 }'
        for source in ('main.phs', 'provider.phs'):
            path, = [name for key, name in manifest['sources'].items() if key.endswith('/' + source)]
            assert frame in (emitted / path).read_bytes(), path
        needed = run('readelf', '-d', product)
        assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed
        print(f'{fixture} {mode}: original output, checked byte denial and ordinary fatal abandonment matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('app', type=Path)
    args = parser.parse_args()
    sdk, app = args.sdk.resolve(), args.app.resolve()
    check(sdk, app)
    check_nested(sdk, app)
    check_frozen(sdk, app / 'generator_finally')
