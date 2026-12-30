"""Check installed lifetime and worker behavior with both application emitters on dev002."""
import argparse
import json
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'standard_collections'))
from authored_lifetime import INSTALLED
from physical import instrument
from run import ENV, FLAGS, ROOT, TESTS, run

# Each additional argument selects the next path through the same executable.
CASES = {
    HERE / 'lifetime.phs': [(0, 'livePM2M1|M2M1rollback|aliasOM3expired', '')],
    TESTS / 'authored_erase.phs': [(0, INSTALLED['authored_erase'], '')],
    ROOT / 'compiler/tests/fixtures/lowered_ir/suspension/generator_calls.phs': [
        (0, 'AC', ''),
        (0, '1BGC', ''),
        (0, '1B23T32N611EGC', ''),
        (1, '1B23T32GC', 'producer call failed\n'),
    ],
    HERE / 'workers.phs': [
        (0, '48|95|59|3', ''),
        (1, '48|', 'Overlapping read and write segments\n'),
        (1, '49|', 'Segment index\n'),
    ],
}
REJECTIONS = {
    'wrapped': ('struct Token {public string $label;} function bad(segment<Token> $s):int{return 0;}',
                'Segment requires isolated inline elements'),
    'readonly': ('function bad(read_segment<int> $s):int{$s[0]=0;return 0;}', 'read-only'),
}


def observe(program, name, cases):
    for policy in ('active', 'sleep') if name == 'workers' else (None,):
        env = dict(ENV, SCPP_MT_WAIT=policy) if policy else ENV
        for count, expected in enumerate(cases):
            result = subprocess.run([program, *(['x'] * count)], cwd=program.parent, env=env,
                                    capture_output=True, text=True, timeout=15)
            actual = result.returncode, result.stdout, result.stderr
            assert actual == expected, (program, policy, count, actual, expected)


def check(work, sanitize, workaround):
    sdk = ROOT / 'build/clang/standard-sdk'
    package = sdk / json.loads((sdk / 'selection.json').read_text())['sha256']
    work.mkdir(parents=True)
    config = work / 'toolchain.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=FLAGS, jobs=2, cache=str(work / 'cache'))))

    def compile_app(name, source, backend, diagnostic=None):
        out = work / name / backend
        app = out / 'app'
        app.mkdir(parents=True)
        (app / 'main.phs').write_text(source)
        (app / 'module.json').write_text('{"general_api":true,"sources":["main.phs"]}')
        options = ['--ir-cpp'] if backend == 'cpp' else []
        report = run('php', 'compiler/main.php', 'build', app, package / 'native-layout/facts.json',
                     out / 'gen', out / 'bin', config, *options, status=1 if diagnostic else 0)
        if diagnostic:
            assert diagnostic in report.stderr and 'Fatal error' not in report.stderr, report
            assert not (out / 'bin/program').exists()
            return
        native = json.loads(report.stdout)
        manifest = json.loads(Path(native['manifest']).read_text())
        links = [Path(p).resolve() for p in manifest['link_inputs']]
        assert links and all(p.is_relative_to(package) for p in links), links
        if backend == 'llvm':
            assert manifest['format'] == 'scpp-llvm-text-v1' and not native['native']['cpp_objects']
            assert not manifest['bindings'] and not any(manifest['adapters'].values())
        return out, links

    for backend in ('llvm', 'cpp'):
        for name, (source, diagnostic) in REJECTIONS.items():
            compile_app(name, source, backend, diagnostic)
            print(name, backend, 'rejected as expected', flush=True)
        for path, cases in CASES.items():
            out, links = compile_app(path.stem, path.read_text(), backend)
            observe(out / 'bin/program', path.stem, cases)
            if sanitize:
                program = instrument(out, [], links, package, backend)
                if workaround and path.stem == 'workers':
                    from fixture_sanitizers import exception_retry
                    program = exception_retry(program)
                observe(program, path.stem, cases)
                retries = program.with_name('retries')
                if retries.exists():
                    print(path.stem, backend, 'libc++abi retries', retries.read_bytes().count(b'ERROR: AddressSanitizer:'))
            print(path.stem, backend, 'passed', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    parser.add_argument('--libcxxabi-workaround', action='store_true')
    args = parser.parse_args()
    if not __debug__:
        parser.error('Run with assertions enabled')
    check(args.work.resolve(), args.sanitize, args.libcxxabi_workaround)
