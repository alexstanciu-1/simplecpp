"""Replay the RT-C inventory with strace on Linux. Run with a fresh work directory.
python3 -B independent_inventory.py SDK_ROOT WORK [--reference] [--extended] [--threaded EXECUTOR] [--workers N]
The optional reference builds the same projects through the ordinary LLVM route.
"""
import argparse
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import re
import subprocess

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
    'carrier_text': '$n=0; $s=str_ireplace("A","b","aA",$n); echo $n,str_contains($s,"b");'
                    'if (take($i)=strpos($s,"b")) {echo $i;} if (take($t)=strstr($s,"b")) {echo $t;}'
                    'echo strspn($s,"b",0,null), htmlspecialchars("&",3,null),str_decrement("aa");',
    'numeric_roles': 'echo number_format(9007199254740993), "|", number_format(1.005,2), "|",'
                     'number_format(0.1,20,".","");',
    'collection_roles': '$m hash<string,int>=[7=>"a b",2=>"c"]; $f vector<float>=[1.25];'
                        'echo implode("|",$m),http_build_query($m,"n",null,2),http_build_query($f);',
    'byte_roles': 'echo strrev("abc"),str_rot13("a"),urldecode(urlencode("a b")),rawurldecode(rawurlencode("+"));',
    'split': '$v=explode(",","a,b"); echo trim($v[0]);',
    'encode': HOTEL + '$s string=json_encode($h);echo $s;',
    'decode': HOTEL + """$x Hotel=json_decode_as<Hotel>('{"id":17,"name":"ok"}');echo $x->id;""",
    'roundtrip': HOTEL + '$h->id=37;$h->name="Ada";$s string=json_encode($h);'
                         '$x Hotel=json_decode_as<Hotel>($s); echo $x->id,$x->name;',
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


def verify(work, sdk, name, source, reference, executor=None):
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
    modes = ['ordinary', 'independent'] if reference else ['independent']
    if executor:
        modes.append('threaded')
    for mode in modes:
        out = app.parent / mode
        out.mkdir()
        config = out / 'config.json'
        strict = mode != 'ordinary'
        settings = dict(cxx='clang++', flags=FLAGS, jobs=1,
                        cache=str(work / mode), sdk=dict(root=str(sdk.parent), sha256=sdk.name))
        if not strict:
            settings['llvm_independent'] = False
        if mode == 'threaded':
            settings.update(llvm_executor='threaded', llvm_executor_path=str(executor), jobs=2)
        config.write_text(json.dumps(settings))
        cmd = ['php', 'compiler/main.php', 'build', app, sdk / 'native-layout/facts.json',
               out / 'gen', out / 'bin', config]
        if not strict:
            cmd.append('--ir-llvm')
        trace = out / 'trace'
        if strict:
            cmd = ['strace', '-f', '-e', 'execve', '-s', '65535', '-o', trace, *cmd]
        report = json.loads(subprocess.check_output(cmd, env=ENV))
        if strict:
            verify_trace(trace)
            if mode == 'threaded':
                assert f'execve("{executor}",' in trace.read_text(), name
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
            if name == 'numeric_roles':
                assert p.stdout == b'9,007,199,254,740,993|1.01|0.10000000000000000555', observation
            if name == 'collection_roles':
                assert p.stdout == b'a b|cn7=a%20b&n2=c0=1.25', observation
            if name == 'queue':
                assert observation == (0, (QUEUE / 'expected.txt').read_bytes(), b'')
            if name == 'roundtrip':
                assert p.stdout == b'37Ada', observation
            if name == 'path':
                assert p.stdout == f'{app}/main.phs{app}'.encode()
            (out / 'stdout').write_bytes(p.stdout)
            previous = observation
    print(name, 'passed', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--reference', action='store_true')
    parser.add_argument('--extended', action='store_true')
    parser.add_argument('--threaded', type=Path)
    parser.add_argument('--workers', type=int, default=1)
    args = parser.parse_args()
    if args.extended:
        CASES.update(corpus(), dumps=BODY)
    sdk = pinned(args.sdk)
    executor = args.threaded.resolve(strict=True) if args.threaded else None
    with ThreadPoolExecutor(max_workers=args.workers) as pool:
        jobs = [pool.submit(verify, args.work.resolve(), sdk, name, source, args.reference, executor)
                for name, source in CASES.items()]
        for job in jobs:
            job.result()
