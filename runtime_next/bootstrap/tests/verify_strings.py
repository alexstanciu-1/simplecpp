"""RT-R3.1 acceptance for a relocated bootstrap installation. Run on dev002."""
import argparse
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
from time import perf_counter

from lifetimes import instrument, linked_members


def observe(program, output, error=b''):
    env = dict(os.environ, ASAN_OPTIONS='detect_leaks=1', UBSAN_OPTIONS='halt_on_error=1')
    result = subprocess.run([program], capture_output=True, env=env)
    assert (result.returncode, result.stdout, result.stderr) == (int(bool(error)), output, error), result


def verify(work, root, package, mode, text_work, scalar_pin):
    app = work / 'app'
    app.mkdir(parents=True)
    (app / 'module.json').write_text(json.dumps(dict(name='app', sources=['main.phs'], general_api=True)))
    config = work / 'config.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=['-std=c++23', '-stdlib=libc++', '-O1'],
                                      sdk=dict(root=str(package.parent), sha256=package.name),
                                      cache=str(work / 'cache'))))
    facts = package / 'native-layout/facts.json'
    times = {}

    def build(source, step, reject=None, target='live'):
        path = app / 'main.phs'
        if not path.exists() or path.read_text() != source:
            path.write_text(source)
        target = work / target
        start = perf_counter()
        result = subprocess.run(['php', root / 'compiler/main.php', 'build', app, facts,
                                 target / 'gen', target / 'bin', config, '--ir-' + mode],
                                cwd=work, capture_output=True, text=True)
        times[step] = round(1000 * (perf_counter() - start), 1)
        if reject:
            assert result.returncode and reject in result.stderr, (step, result.stderr, result.stdout[-1200:])
            return
        assert not result.returncode, (step, result.stderr, result.stdout[-1200:])
        report = json.loads(result.stdout)['native']
        if mode == 'llvm':
            assert report['cpp_objects'] == 0 and not list((target / 'gen').rglob('*.cpp'))
        return report

    def check(source, step, output, error=b''):
        program = Path(build(source, step)['executable'])
        observe(program, output, error)
        if text_work:
            observe(instrument(mode, work / 'live/gen', package, text_work), output, error)
        return program

    source = Path(__file__).with_name('strings.phs').read_text()
    prefix = b'0121222324rhs1234567890123456789012!4!a\x00\xff'
    program = check(source, 'initial', prefix + b'52drop')
    members = linked_members(mode, program)
    assert members and all(Path(m.split('(')[0]).is_relative_to(package) for m in members), members
    symbols = subprocess.check_output(['nm', '-C', program], text=True)
    assert 'sdk_text_drop' in symbols and not re.search(r'scpp::(mixed|dynamic|vector|hash)\b', symbols)
    original = program.read_bytes()
    again = build(source, 'noop')
    if mode == 'llvm':
        assert not again['compiled'] and not again['linked']
    else:
        assert 'no work to do' in again['stdout']

    # Revalidate pinned inputs even on a no-op. Restore before testing recovery.
    for name in ['sdk_text.h', 'scpp/string.hpp', 'provider.a']:
        path = package / name
        payload = path.read_bytes()
        try:
            path.write_bytes(payload + b'x')
            build(source, 'altered-' + name, reject='SHA-256 mismatch')
        finally:
            path.write_bytes(payload)
    build(source.replace('decorate($s)', 'missing($s)'), 'invalid', reject='missing')
    assert program.read_bytes() == original
    changed = source.replace('exercise(47)', 'exercise(46)')
    rebuilt = check(changed, 'recover', prefix + b'33drop')
    clean = Path(build(changed, 'clean', target='fresh')['executable'])
    assert clean.read_bytes() == rebuilt.read_bytes()
    observe(clean, prefix + b'33drop')
    check(source.replace('exercise(47)', 'exercise(48)'), 'bounds', prefix + b'drop',
          b'sdktext/storage.phs:78: text index\n')
    check(source.replace('exercise(47)', 'exercise(256)'), 'narrow', prefix[:-3] + b'drop',
          b'integer_cast_out_of_range\n')
    build('$v vector<int> = [1]; return $v[0];', 'collections', reject='Unavailable in the scalar bootstrap SDK')
    build('$values buffer<string,2,64>; return 0;', 'missing-element', reject='element:string')
    build('$a buffer<byte>; $b buffer<byte>; $a->copy_from(0,$b,0,0); return 0;', 'range', reject='buffer-ranges')
    # A cached string client cannot be relinked against the scalar-only generation.
    settings = json.loads(config.read_text())
    scalar = root / 'sdk'
    settings['sdk'] = dict(root=str(scalar), sha256=scalar_pin)
    config.write_text(json.dumps(settings))
    facts = scalar / settings['sdk']['sha256'] / 'native-layout/facts.json'
    build(source, 'scalar', reject='Unavailable in the scalar bootstrap SDK')
    print(package.parent.name, mode, 'archive members', len(members), 'bytes', len(original),
          'sanitized', bool(text_work), 'ms', times, flush=True)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('stage', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    stage = args.stage.resolve()
    with tempfile.TemporaryDirectory() as directory:
        root = Path(directory) / 'installed'
        for name in ['compiler', 'tools']:
            shutil.copytree(stage / name, root / name)
        (root / 'compiler/05_backend/emit_llvm/owner_fast_paths.json').unlink(missing_ok=True)
        scalar = json.loads((stage / 'sdk/selection.json').read_text())['sha256']
        shutil.copytree(stage / 'sdk' / scalar, root / 'sdk' / scalar)
        for provider in ['text-cpp', 'text-llvm']:
            pin = json.loads((stage / provider / 'selection.json').read_text())['sha256']
            package = root / provider / pin
            shutil.copytree(stage / provider / pin, package)
            # Reuse the provider allocation-failure matrix without the full SDK's exported test library.
            string = Path(__file__).resolve().parents[2] / 'string'
            fail = package.parent / 'fail'
            subprocess.run(['clang++', '-std=c++23', '-stdlib=libc++', '-O2', '-DSCPP_STORAGE_TEST_ONLY',
                            '-I', package, '-I', string, string / 'tests/fail.cpp', package / 'provider.a',
                            '-o', fail], check=True)
            observe(fail, b'')
            for mode in ['cpp', 'llvm']:
                verify(Path(directory) / provider / mode, root, package, mode, stage / provider / 'work' if args.sanitize else None, scalar)
    print('Installed text clients OK')


if __name__ == '__main__':
    main()
