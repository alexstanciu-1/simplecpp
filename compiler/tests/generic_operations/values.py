"""Compare direct and shared Element values across mutation, aliasing and branch selection."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from counts import invoke, measure, service


BODIES = Path(__file__).with_suffix('.phs').read_text()
FIRST = 'first value in managed storage'
SECOND = 'second value in managed storage'


def managed_values(wrapper, read):
    return (wrapper.replace('@', f'"{FIRST}"'), wrapper.replace('@', f'"{SECOND}"'),
            '"changed"', read, FIRST, SECOND)


# Two initializers, a later mutation, the observed projection and both expected values.
TYPES = {
    'int': ('11', '22', '33', '', '11', '22'),
    'bool': ('true', 'false', 'true', '', 'true', 'false'),
    'byte': ('11', '22', '(byte)33', '', '11', '22'),
    'string': managed_values('@', ''),
    'Row': managed_values('{text:@}', '->text'),
    'vector<int>': ('[11]', '[22]', '33', '[0]', '11', '22'),
    'vector<string>': managed_values('[@]', '[0]'),
    'hash<int,string>': ('["k"=>11]', '["k"=>22]', '33', '["k"]', '11', '22'),
    'hash<string,string>': managed_values('["k"=>@]', '["k"]'),
}
FUNCTIONS = ('keep', 'replaceSlot', 'assigned', 'pick', 'borrowed', 'relay', 'privateCopy')


def program():
    source = ['data struct Row { public string $text; }', BODIES]
    expected = []
    for i, (actual, (a, b, changed, read, first, second)) in enumerate(TYPES.items()):
        direct = BODIES.replace('<T>', '').replace('T', actual)
        for name in FUNCTIONS:
            direct = direct.replace(name + '(', f'direct{i}_{name}(')
        source.append(direct)
        source.append(f'function fail{i}():{actual} {{ echo "F"; throw new Exception("stop"); }}')
        for mode in ('direct', 'shared'):
            keep, replace, assigned, pick, borrowed, relay, private = [
                f'{name}<{actual}>' if mode == 'shared' else f'direct{i}_{name}' for name in FUNCTIONS]
            # Observe the failed destination, then mutate every source before reading the saved results.
            source.append(f"""
function {mode}{i}():void {{
    $a {actual}={a};
    $b {actual}={b};
    $private={private}($b,$a);
    echo $private{read},":",$a{read},":";
    $target=$a;
    $forwarded={relay}($b,$target);
    echo $target{read},":";
    $target{read}={changed};
    echo $forwarded{read},":";
    $copy={keep}($a);
    $left={pick}(true,$a,$b);
    $right={pick}(false,$a,$b);
    try {{ {assigned}($a,fail{i}()); }} catch (Exception $e) {{ echo $a{read},":"; }}
    $old={replace}($a,$b);
    $same={borrowed}($a,$a);
    $alias={assigned}($a,$a);
    $chosen={borrowed}($a,$copy);
    $saved={assigned}($a,$b);
    echo $a{read},":";
    $a{read}={changed};
    $b{read}={changed};
    $copy{read}={changed};
    echo $left{read},":",$right{read},":",$old{read},":",$same{read},":",$alias{read},":",$chosen{read},":",$saved{read},"|";
}}
{mode}{i}();""")
            expected.append(':'.join((second, first, second, second)) + ':F' + ':'.join((first, second, first, second, first, second, second, first, second)) + '|')
    return '\n'.join(source + ['return 8;']), ''.join(expected).encode()


def definitions(text, llvm):
    prefix = r'^define [^@\n]+@' if llvm else r'^[^\n{;]+ '
    symbols = re.findall(prefix + r'(fn_g\.\w+|scpp_g_\w+|fn_Q_\w+)\([^\n]*\) \{', text, re.M)
    controls = Counter(re.findall(prefix + r'(fn_direct\d+_\w+)\([^\n]*\) \{', text, re.M))
    assert controls == Counter(f'fn_direct{i}_{name}' for i in range(len(TYPES)) for name in FUNCTIONS), controls
    algorithms = Counter(s.removeprefix('fn_g.').removeprefix('scpp_g_') for s in symbols if not s.startswith('fn_Q_'))
    instances = Counter(m.group(1) for symbol in symbols
                        if (m := re.search(r'_generic_internal_\d+_(\w+)_internal_64_[a-f0-9]{64}$', symbol)))
    assert algorithms == Counter(FUNCTIONS) and not instances, (algorithms, instances)


def verify(work, sdk):
    os.environ.update(XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='shared')
    source, expected = program()
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{"name":"app","general_api":true}')
    (app / 'main.phs').write_text(source)
    if sdk:
        run = subprocess.run([sdk / 'scpp', 'run', app], capture_output=True)
        assert (run.returncode, run.stdout, run.stderr) == (8, expected, b''), run
        generated = app / '.scpp/debug/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        for path in manifest['sources'].values():
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', generated / path], check=True)
    else:
        generated = work / 'gen'
        process = service(app, generated)
        try:
            report = invoke(process)
            assert 'error' not in report, report
        finally:
            process.stdin.close()
            process.wait()
        measure(generated, work / 'native', expected)
        manifest = json.loads((generated / 'manifest.json').read_text())
    definitions((generated / manifest['sources'][manifest['entry']]).read_text(), sdk is not None)
    print('LLVM 2' if sdk else 'C++', len(TYPES) * len(FUNCTIONS), 'direct controls,', len(FUNCTIONS), 'shared bodies, zero instances')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-values-') as tmp:
        verify(Path(tmp), args.sdk)
