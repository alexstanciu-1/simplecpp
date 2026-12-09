"""Normal build, resident edits and disk reuse with two C++ emitters sharing a build directory."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', default='php')
parser.add_argument('--facts', type=Path, default=root / 'build/clang/native-layout/facts.json')
parser.add_argument('--clang', default='clang++-18')
args = parser.parse_args()


def run(command):
    return subprocess.check_output(command, cwd=root, text=True)


with tempfile.TemporaryDirectory(prefix='scpp-ir-driver-') as scratch:
    work = Path(scratch)
    src, bundle, native = (work / name for name in ('src', 'bundle', 'native'))
    src.mkdir()
    (src / 'module.json').write_text('{"entry":"main.phs"}')
    main = src / 'main.phs'
    main.write_text('echo price(); return 0;')
    provider = src / 'price.phs'
    provider.write_text('function price(): int { return 17; }')
    tools = work / 'tools.json'
    tools.write_text(json.dumps({'cxx': args.clang, 'flags': [
        '-O1', '-std=c++23', '-stdlib=libc++', '-I', str(root / 'runtime/generated/public')]}))
    exe = native / 'program'

    def build(*flags):
        return json.loads(run([args.php, 'compiler/main.php', 'build', src, args.facts, bundle, native, tools, *flags]))

    def identity():
        return json.loads((bundle / 'manifest.json').read_text())['build']['lowering']

    def objects():
        return {f.name: f.stat().st_mtime_ns for f in native.glob('*.o')}

    build()
    default = identity()
    assert default.startswith('lowered-ir-cpp-')
    assert not build('--ir-cpp')['rebuilt']
    assert run([exe]) == '17'
    for flags, legacy in [(('--current-cpp',), True), ((), False)]:
        assert build(*flags)['rebuilt']
        assert (identity() != default) == legacy and run([exe]) == '17'
        assert not build(*flags)['rebuilt']
    process = subprocess.Popen([args.php, 'compiler/tests/incremental_executable.php', src, bundle],
                               cwd=root, text=True, stdin=subprocess.PIPE, stdout=subprocess.PIPE)

    def resident():
        process.stdin.write('"run"\n')
        process.stdin.flush()
        return json.loads(process.stdout.readline())

    try:
        assert len(resident()['emitted_sources']) == 2
        before = objects()
        provider.write_text('function price(): int { return 123; }')
        assert len(resident()['emitted_sources']) == 1
        run(['ninja', '-C', native])
        after = objects()
        assert len(after) == len(before) == 3 and sum(before[k] != after[k] for k in after) == 1
        assert run([exe]) == '123'
        good = hashlib.sha256(exe.read_bytes()).digest()
        main.write_text('echo missing_price(); return 0;')
        assert 'error' in resident()
        assert hashlib.sha256(exe.read_bytes()).digest() == good and run([exe]) == '123'
        main.write_text('echo price(); return 0;')
        assert 'error' not in resident()
        assert resident()['emitted_sources'] == []
    finally:
        process.stdin.close()
        assert process.wait(timeout=10) == 0
    before_restart = exe.stat().st_mtime_ns
    build('--ir-cpp')
    assert objects() == after and exe.stat().st_mtime_ns == before_restart
    provider.write_text('function price(): int { return 2000; }')
    build('--ir-cpp')
    changed = objects()
    assert sum(changed[k] != after[k] for k in after) == 1 and run([exe]) == '2000'
    before_noop = exe.stat().st_mtime_ns
    assert not build('--ir-cpp')['rebuilt']
    assert objects() == changed and exe.stat().st_mtime_ns == before_noop
    model = src / 'model.phs'
    model.write_text('class Line { public int $quantity; }')
    assert build('--native-model=Line')['rebuilt']
    header = bundle / 'units/support/native_models.hpp'
    assert header.is_file() and 'quantity' in header.read_text()
    assert not build('--native-model=Line')['rebuilt']
    assert build('--ir-cpp')['rebuilt'] and not header.exists()
