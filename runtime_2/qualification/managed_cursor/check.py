"""Check an installed generator with one owned text capture and a finalizer reading it."""
import argparse
import hashlib
import json
import os
from pathlib import Path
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


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('app', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.app.resolve())
