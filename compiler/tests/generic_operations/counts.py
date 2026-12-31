"""Pin G01 pre-optimization generic definitions and execution for five distinct actuals."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import subprocess
import sys
from tempfile import TemporaryDirectory

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from app_namespace_native import invoke, service
from application_vectors_native import measure


ACTUALS = ('int', 'byte', 'int16', 'uint16', 'int32')
BINARY = ('assigned', 'stored', 'added', 'updated', 'relay')
UNARY = ('small', 'large', 'forward')
EXPECTED = b'4:4:7:7:4:20:200:200|' * len(ACTUALS)


def program():
    source = Path(__file__).with_suffix('.phs').read_text()
    for i, actual in enumerate(ACTUALS):
        source += f'$x{i} {actual}=3; $y{i} {actual}=4;\n'
        values = [f'(int){name}<{actual}>($x{i},$y{i})' for name in BINARY]
        values.extend(f'(int){name}<{actual}>($x{i})' for name in UNARY)
        source += 'echo ' + ',":",'.join(values) + ',"|";\n'
    return source + 'return 8;\n'


def check_definitions(text, llvm, mode):
    # Inspect definitions only. A prepared shared_body binding with no emitted
    # symbol is counted separately by routes.php. Here a typed forwarder which
    # calls a shared body is a bridge, not another copy of that algorithm.
    prefix = r'^define [^@\n]+@' if llvm else r'^(?:extern "C" [^\n]*?void |int64_t )'
    pattern = prefix + r'(fn_g\.\w+|scpp_g_\w+|fn_Q_\w+)\([^\n]*\) \{\n(.*?)^\}'
    shared, bridges, concrete = Counter(), Counter(), Counter()
    seen = set()
    for symbol, body in re.findall(pattern, text, re.M | re.S):
        assert symbol not in seen, symbol
        seen.add(symbol)
        if symbol.startswith(('fn_g.', 'scpp_g_')):
            name = symbol.removeprefix('fn_g.').removeprefix('scpp_g_')
            shared[name] += 1
            if name == 'relay':
                assert ('@fn_g.stored(ptr ' if llvm else 'scpp_g_stored(d0,') in body, body
            continue
        match = re.fullmatch(r'fn_Q_\w+_generic_internal_(\d+)_(\w+)_internal_64_([a-f0-9]{64})', symbol)
        assert match, symbol
        length, name, identity = match.groups()
        assert int(length) == len(name)
        if 'call i64 @fn_g.' in body or 'scpp_g_' in body:
            assert name == 'relay' and 'call i64 @fn_g.stored(ptr @physical.integer.' in body, body
            bridges[name] += 1
        else:
            if name in ('forward', 'relay'):
                callee = 'large' if name == 'forward' else 'stored'
                assert f'_generic_internal_{len(callee)}_{callee}_internal_64_{identity}(' in body, body
            concrete[name] += 1

    algorithms = set() if mode == '0' else {'added', 'assigned', 'stored', 'updated', 'small', 'large', 'forward'}
    adapters = set()
    if mode != '0':
        algorithms.add('relay')
    fallback = set(BINARY + UNARY) - algorithms - adapters
    assert shared == Counter(algorithms), shared
    assert bridges == Counter(dict.fromkeys(adapters, len(ACTUALS))), bridges
    assert concrete == Counter(dict.fromkeys(fallback, len(ACTUALS))), concrete
    print('LLVM 2' if llvm else 'C++', mode, 'algorithms', shared.total(),
          'typed bridges', bridges.total(), 'concrete bodies', concrete.total())


def verify(work, sdk, mode):
    app = work / 'app'
    app.mkdir()
    module = dict(name='app', general_api=True, dependencies={'runtime': {'modules': ['numeric']}})
    (app / 'module.json').write_text(json.dumps(module))
    (app / 'main.phs').write_text(program())
    generated = work / 'gen'
    os.environ.update(XDEBUG_MODE='off', SCPP_SHARED_GENERICS=mode, SCPP_GENERIC_VISIBILITY='shared')
    if sdk:
        config = work / 'config.json'
        config.write_text(json.dumps(dict(runtime_provider='runtime_2', cxx='clang', flags=['-O0'])))
        report = json.loads(subprocess.check_output([
            os.getenv('PHP_EXECUTABLE', 'php'), sdk / 'compiler/main.php', 'build', app,
            sdk / 'compiler/metadata/linux-x86_64.json', generated, work / 'bin', config, '--ir-llvm']))
        assert not report['native']['cpp_objects']
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[k] for k in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
        for path in manifest['sources'].values():
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', generated / path], check=True)
        result = subprocess.run([report['native']['executable']], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (8, EXPECTED, b''), result
    else:
        process = service(app, generated)
        try:
            report = invoke(process)
            assert 'error' not in report, report
        finally:
            process.stdin.close()
            process.wait()
        manifest = json.loads((generated / 'manifest.json').read_text())
        measure(generated, work / 'native', EXPECTED)
    text = (generated / manifest['sources'][manifest['entry']]).read_text()
    check_definitions(text, sdk is not None, mode)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path, help='Use a staged Runtime 2 compiler instead of C++')
    parser.add_argument('--mode', choices=('unified', '0'), default='unified')
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-counts-') as tmp:
        verify(Path(tmp), args.sdk, args.mode)
