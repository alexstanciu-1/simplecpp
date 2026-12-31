"""Build two independent archives and check Integer range evidence without provider source."""
import argparse
import json
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

ROOT = Path(__file__).resolve().parents[3]
BASE = """namespace Values;
function large<T>(T $x): T where T:Integer { return (T)200; }
export function first<T>(T $x): T where T:Integer { return large<T>($x); }
"""
RELAY = """namespace Values;
export function second<A,B>(const A &$a,B $b): B where A:Integer,B:Integer { return first<B>($b); }
"""
INPUTS = '$s int8=2; $b byte=1;\n'
LOCAL = r'function local<U>(U $x):U where U:Integer { return Values\first<U>($x); }'


# The two archives, link, execution and three failures took 3.23 s in parallel
# and 3.04 s alone with -O0 and a per-test native cache. CTest publishes one
# archive and checks its installed diagnostic. Run without --smoke for both.
def verify(work, sdk, smoke):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    config = work / 'config.json'
    if sdk:
        facts = sdk / 'compiler/metadata/linux-x86_64.json'
        toolchain = dict(runtime_provider='runtime_2', cxx='clang', flags=['-O0'])
    else:
        facts = ROOT / 'build/clang/native-layout/facts.json'
        toolchain = dict(cxx='clang++', cache=str(work / 'cache'),
                         flags=['-std=c++23', '-stdlib=libc++', '-O0', '-I', str(ROOT / 'runtime/generated/public')])
    config.write_text(json.dumps(toolchain))

    def build(name, error=None):
        generated = work / f'{name}-gen'
        result = subprocess.run([os.getenv('PHP_EXECUTABLE', 'php'), (sdk or ROOT) / 'compiler/main.php',
                                 'build', work / name, facts, generated, work / f'{name}-bin', config,
                                 '--ir-llvm' if sdk else '--ir-cpp'], capture_output=True, text=True)
        if error:
            assert result.returncode and error in result.stdout + result.stderr, result
            return
        assert not result.returncode, result
        if sdk:
            files = list(generated.rglob('*.ll'))
            assert files, generated
            for path in files:
                subprocess.run(['opt-18', '-passes=verify', '-disable-output', path], check=True)

    dependencies = {}
    for name, source, function, expected in [('base', BASE, 'first', [[200]]), ('relay', RELAY, 'second', [None, [200]])]:
        folder = work / name
        folder.mkdir()
        (folder / 'ops.phs').write_text(source)
        (folder / 'module.json').write_text(json.dumps(dict(kind='library', name=name, sources=['ops.phs'],
                                                            dependencies=dependencies)))
        build(name)
        folder.rename(work / f'{name}-private')
        package = work / f'{name}-bin'
        publication = json.loads((package / 'module.json').read_text())['publication']
        interface = json.loads((package / publication / 'interface.json').read_text())
        binders = interface['functions']['Values\\' + function]['generic']['binders']
        assert [b.get('ranges') for b in binders] == expected, binders
        dependencies[name] = dict(path=f'../{name}-bin')
        if smoke:
            break

    app = work / 'app'
    app.mkdir()
    dependencies['runtime'] = dict(modules=['numeric'])
    if sdk:
        # The scalar build requests numeric widths only, independently of installed SDK defaults.
        dependencies['runtime-numeric'] = dict(path=os.path.relpath(sdk / 'runtime_2/numeric.module.json', app))
        del dependencies['runtime']
    (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True, dependencies=dependencies)))
    main = app / 'main.phs'
    if smoke:
        main.write_text(INPUTS + r'return (int)Values\first($s);')
        build('app', 'main.phs:2:26: Conversion is outside int8 range (constant 200 for T)')
        return
    main.write_text(INPUTS + r'return (int)Values\second<int8,byte>($s,$b);')
    build('app')
    result = subprocess.run([work / 'app-bin/program'], capture_output=True, timeout=5)
    assert (result.returncode, result.stdout, result.stderr) == (200, b'', b''), result
    if sdk:
        manifest = json.loads((work / 'app-gen/llvm-manifest.json').read_text())
        assert not any(manifest[k] for k in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    for body, site, binder in [(INPUTS + r'return (int)Values\first($s);', '2:26', 'T'),
                               (INPUTS + r'return (int)Values\second<byte,int8>($b,$s);', '2:32', 'B'),
                               (LOCAL + '\n' + INPUTS + 'return (int)local<int8>($s);', '1:52', 'T')]:
        main.write_text(body)
        build('app', f'main.phs:{site}: Conversion is outside int8 range (constant 200 for {binder})')
    # Keep both the application and its output directory unchanged while the
    # installed provider changes only the range carried by its private callee.
    # Exclude the second archive, whose dependency key pins the old publication.
    del dependencies['relay']
    (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True, dependencies=dependencies)))
    main.write_text(INPUTS + r'return (int)Values\first($s);')
    for constant in (7, 200, 7):
        private = work / 'base-private'
        (private / 'ops.phs').write_text(BASE.replace('200', str(constant)))
        private.rename(work / 'base')
        build('base')
        (work / 'base').rename(private)
        if constant == 200:
            build('app', 'main.phs:2:26: Conversion is outside int8 range (constant 200 for T)')
        else:
            build('app')
            recovered = subprocess.run([work / 'app-bin/program'], capture_output=True, timeout=5)
            assert (recovered.returncode, recovered.stdout, recovered.stderr) == (constant, b'', b''), recovered
    print('LLVM 2' if sdk else 'C++', 'installed Integer ranges passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    parser.add_argument('--smoke', action='store_true')
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-range-exports-') as tmp:
        verify(Path(tmp), args.sdk, args.smoke)
