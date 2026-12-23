"""Replay the RT-C inventory with strace on Linux. Run with a fresh work directory.
python3 -B independent_inventory.py SDK_ROOT WORK [--reference]
The optional reference builds the same projects through the ordinary LLVM route.
"""
import json
from pathlib import Path
import re
import subprocess
import sys

from run import FLAGS, ROOT, TESTS, ENV
from independent import pinned
from census import corpus
from dumps import BODY

QUEUE = ROOT / 'examples/queue-report'
HOTEL = 'data struct Hotel {public int $id;public string $name;} $h Hotel;'
CASES = {
    'zero': 'return 0;',
    'str': '$s string="hello"; $s.="!";echo $s;',
    'hotel': HOTEL + 'return $h->id;',
    'path': 'echo __FILE__, __DIR__;',
    'queue': (QUEUE / 'main.phs').read_text(),
    'library': 'namespace Values; export function add_ten<T>(T $x):T where T:Integer {return $x+10;}',
    'math': '$n int=0; $n+=2;echo $n;',
    'split': '$v=explode(",","a,b"); echo trim($v[0]);',
    'encode': HOTEL + '$s string=json_encode($h);echo $s;',
    'decode': HOTEL + """$x Hotel=json_decode_as<Hotel>('{"id":17,"name":"ok"}');echo $x->id;""",
    'roundtrip': HOTEL + '$s string=json_encode($h);$x Hotel=json_decode_as<Hotel>($s); echo $x->id;',
    'dump': HOTEL + 'var_dump($h);',
    'boxed': HOTEL + '$x mixed=(mixed)$h; echo $x;',
}
for case in ('callback_rows generator_snapshots boxed_policies write_csv optional_maps callback_presence '
             'boxed_elements authored_erase json_scalars json_documents json_records callback_table_cursor').split():
    CASES[case] = (TESTS / (case + '.phs')).read_text()
for case in 'documents exceptions fixed callable enums managed nested'.split():
    CASES[case] = (TESTS.parent / 'element_eligibility' / (case + '.phs')).read_text()


def verify_trace(trace):
    for line in trace.read_text().splitlines():
        if 'execve(' not in line or '= 0' not in line:
            continue
        assert not re.search(r'\.(?:cpp|cc|cxx|hpp|pch)"|"-E"|"-emit-pch"|"-x", "c\+\+', line), line
        if '"-cc1"' in line or '"-c"' in line and 'clang' in line.split(',', 1)[0]:
            assert '"-x", "ir"' in line, line


def verify(work, sdk, name, source, reference):
    app = work / name / 'app'
    app.mkdir(parents=True)
    (app / 'main.phs').write_text(source)
    module = dict(name='app', general_api=True, sources=['main.phs'])
    if name == 'library':
        module = dict(kind='library', name='pick', sources=['main.phs'])
    if 'json_' in source or name in ('queue', 'write_csv'):
        alias = {'queue': 'filesystem', 'write_csv': 'io'}.get(name, 'json')
        module['dependencies'] = dict(runtime=dict(modules=[alias]))
    (app / 'module.json').write_text(json.dumps(module))
    previous = None
    for mode in (['ordinary', 'independent'] if reference else ['independent']):
        out = app.parent / mode
        out.mkdir()
        config = out / 'config.json'
        strict = mode == 'independent'
        config.write_text(json.dumps(dict(llvm_independent=strict, cxx='clang++', flags=FLAGS, jobs=1,
                                          cache=str(work / mode), sdk=dict(root=str(sdk.parent), sha256=sdk.name))))
        cmd = ['php', 'compiler/main.php', 'build', app, sdk / 'native-layout/facts.json',
               out / 'gen', out / 'bin', config, '--ir-llvm']
        trace = out / 'trace'
        if strict:
            cmd = ['strace', '-f', '-e', 'execve', '-s', '65535', '-o', trace, *cmd]
        report = json.loads(subprocess.check_output(cmd, env=ENV))
        if strict:
            verify_trace(trace)
            assert not list(out.rglob('*.cpp'))
            if name != 'library':
                data = json.loads(Path(report['manifest']).read_text())
                assert not any(data['adapters'].values()) and not data['bindings'] and not data['native_sources']
                assert not data['support_sources'] and not report['native']['cpp_objects']
        if name != 'library':
            args = [QUEUE / 'snapshot.txt'] if name == 'queue' else []
            p = subprocess.run([out / 'bin/program', *args], cwd=out, env=ENV, capture_output=True, timeout=15)
            observation = (p.returncode, p.stdout, p.stderr)
            assert p.returncode == 0 and not p.stderr, (name, observation)
            if previous is not None:
                assert observation == previous, (name, previous, observation)
            if name == 'queue':
                assert observation == (0, (QUEUE / 'expected.txt').read_bytes(), b'')
            if name == 'path':
                assert p.stdout == f'{app}/main.phs{app}'.encode()
            (out / 'stdout').write_bytes(p.stdout)
            previous = observation
    print(name, 'passed', flush=True)


if __name__ == '__main__':
    folder = Path(sys.argv[2]).resolve()
    if "--extended" in sys.argv:
        CASES.update(corpus(), dumps=BODY)
    for name, source in CASES.items():
        verify(folder, pinned(Path(sys.argv[1])), name, source, '--reference' in sys.argv)
