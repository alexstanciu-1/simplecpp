"""Verify explicit specialization leaves generic validation and call results unchanged."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from counts import ACTUALS, invoke, measure, service


def program():
    source = Path(__file__).with_suffix('.phs').read_text()
    expected = []
    for i, actual in enumerate(ACTUALS):
        source += f'$x{i} {actual}={10+i}; $box{i} Box<{actual}> = {{value:$x{i}}};\n'
        values = [f'(int){name}<{actual}>($x{i})' for name in ('keep', 'local', 'relay')]
        values.extend(f'(int)$box{i}->{name}<int>(7)' for name in ('read', 'fetch'))
        source += 'echo ' + ',":",'.join(values) + ',"|";\n'
        expected.append(':'.join([str(10+i)] * 5) + '|')
    return source + 'return 8;\n', ''.join(expected).encode()


def definitions(text, llvm):
    prefix = r'^define [^@\n]+@' if llvm else r'^(?:extern "C" [^\n]*?void |int64_t )'
    pattern = prefix + r'(fn_g\.\w+|scpp_g_\w+|fn_Q_\w+)\([^\n]*\) \{\n(.*?)^\}'
    shared, concrete = Counter(), Counter()
    descriptors = set()
    for symbol, body in re.findall(pattern, text, re.M | re.S):
        if symbol.startswith(('fn_g.', 'scpp_g_')):
            shared[symbol.removeprefix('fn_g.').removeprefix('scpp_g_')] += 1
            continue
        match = re.search(r'_generic(?:_method)?_internal_\d+_(\w+)_internal_64_[a-f0-9]{64}$', symbol)
        assert match, symbol
        name = match.group(1)
        concrete[name] += 1
        if name == 'relay':
            call = r'call i64 @fn_g\.keep\(ptr @physical\.integer\.([^,]+),' if llvm else r'scpp_g_keep\(&g_element_(\w+),'
            descriptor, = re.findall(call, body)
            descriptors.add(descriptor)
    assert shared == Counter(['keep', 'Q_3_Box_member_4_read']), shared
    assert concrete == Counter(dict.fromkeys(('local', 'relay', 'fetch'), len(ACTUALS))), concrete
    assert len(descriptors) == len(ACTUALS), descriptors


def check(work, sdk, source, expected=None, *, closed_child=None, bridges=0):
    app = work / 'app'
    app.mkdir(parents=True)
    module = dict(name='app', general_api=True, dependencies={'runtime': {'modules': ['numeric']}})
    (app / 'module.json').write_text(json.dumps(module))
    (app / 'main.phs').write_text(source)
    if sdk:
        result = subprocess.run([sdk / 'scpp', 'run', app], capture_output=True)
        if expected is None:
            assert result.returncode == 1 and not result.stdout, result
            return result.stderr.decode()
        assert (result.returncode, result.stdout, result.stderr) == (8, expected, b''), result
        generated = app / '.scpp/debug/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        for path in manifest['sources'].values():
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', generated / path], check=True)
    else:
        generated = work / 'gen'
        process = service(app, generated)
        try:
            report = invoke(process)
        finally:
            process.stdin.close()
            process.wait()
        if expected is None:
            return report['error']
        assert 'error' not in report, report
        measure(generated, work / 'native', expected)
        manifest = json.loads((generated / 'manifest.json').read_text())
    unit = (generated / manifest['sources'][manifest['entry']]).read_text()
    if closed_child is None:
        definitions(unit, sdk is not None)
    else:
        typed = re.findall(r'^define [^@\n]+@fn_Q_[^ (]*_generic_internal_5_local_internal_64_', unit, re.M)
        assert len(typed) == int(closed_child) and '@fn_g.local(' not in unit, typed
        assert len(re.findall(r"^define internal i64 @element\.adapter\.", unit, re.M)) == bridges


def verify(work, sdk):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    check(work / 'policy', sdk, *program())
    # Concrete int arguments cannot grant addition to an Element binder.
    invalid = 'function bad<T>(T $x):T where T:Element { return $x+$x; }'
    for family, declaration, call in (
        ('function', '#[Specialize]\n' + invalid, 'echo bad<int>(4);'),
        ('method', 'data struct Box<A> { public A $value; #[Specialize]\npublic ' + invalid + ' }',
         '$box Box<int> = {value:4}; echo $box->bad<int>(4);'),
    ):
        for name, usage in [('unused', ''), ('integer', call)]:
            error = check(work / family / name, sdk, declaration + '\n' + usage + 'return 8;')
            assert 'main.phs:2:' in error and 'Unsupported binary operands' in error, error
    edge = """#[Specialize]
function local<T>(T $x):T { return $x; }
function caller<T>(T $x):T { return local<T>($x); }
echo caller<int>(1);
return 8;"""
    closed = edge.replace('):T { return local<T>($x);', '):int { return local<int>(1);')
    method = """data struct Box<A> {
    public A $value;
    #[Specialize] public function local<B>(B $x):B {return $x;}
    public function caller<B>(B $x):B {return $this->local<B>($x);}
}
$box Box<int> = {value:1};
echo $box->caller<int>(2);
return 8;"""
    if sdk:
        check(work / 'closed' / 'used', sdk, closed, b'1', closed_child=True)
        check(work / 'closed' / 'unused', sdk, closed.split('echo ')[0] + 'return 8;', b'', closed_child=False)
        check(work / 'edge' / 'used', sdk, edge, b'1', closed_child=True, bridges=1)
        check(work / 'edge' / 'unused', sdk, edge.split('echo ')[0] + 'return 8;', b'', closed_child=False)
    for name, program_text, line in [('method_edge', method, 4)]:
        for suffix, source in [('used', program_text), ('unused', program_text.split('echo ')[0] + 'return 8;')]:
            error = check(work / name / suffix, sdk, source)
            assert f'main.phs:{line}:' in error, error
            assert 'Shared generic call requires a physical adapter for specialized target: local' in error, error
    print('LLVM 2' if sdk else 'C++', 'specialization, forwarding and symbolic rejection passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path, help='Use a staged Runtime 2 compiler instead of C++')
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-policy-') as tmp:
        verify(Path(tmp), args.sdk)
