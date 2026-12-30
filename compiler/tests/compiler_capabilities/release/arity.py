"""Run from the root of a standard SDK build with python3 -B compiler/tests/compiler_capabilities/release/arity.py."""
import json
from pathlib import Path
import re
import subprocess
import sys
import tempfile

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'standard_collections'))
from run import ENV, FLAGS, ROOT, execute, run

BASE = (HERE / 'arity_records.phs').read_text()
MAIN = (HERE / 'arity.phs').read_text()
OUTPUT = 'last|payload|false|7|fifth|last'



def revisions():
    """The independent arity and invalidation cases shared by installed replays."""
    return [
        ('initial', BASE, MAIN, None),
        ('field change', BASE.replace('public C $c;\n    public D $d;', 'public D $d;\n    public C $c;'), MAIN, None),
        ('deleted', BASE.replace('struct Packet', 'struct Renamed'), MAIN, 'Type does not accept arguments: Packet'),
        ('duplicate', BASE.replace('Packet<A,B,C,D>', 'Packet<A,B,C,C>'), MAIN, 'distinct type parameter names: C'),
        ('missing', BASE, MAIN.replace('Packet<int,string,string,int>', 'Packet<int,string,string>'), 'exactly 4 arguments: Packet'),
        ('extra', BASE, MAIN.replace('Packet<int,string,string,int>', 'Packet<int,string,string,int,bool>'), 'exactly 4 arguments: Packet'),
        ('bare', BASE, MAIN.replace('Packet<int,string,string,int>', 'Packet'), 'exactly 4 arguments: Packet'),
        ('late constraint', BASE, MAIN.replace('Packet<int,string,string,int>', 'Packet<int,string,string,string>'),
         'Generic record argument must satisfy Integer'),
        ('late identity', BASE, MAIN + '\n$p=$q;', 'conversion from Packet'),
        ('restored', BASE, MAIN, None),
    ]

def ir(out):
    files = {path.name: path.read_bytes() for path in (out / 'gen').glob('*.ll')}
    assert files
    return files


def verify(work):
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{"entry":"main.phs"}')
    config = work / 'toolchain.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=FLAGS, jobs=2)))
    facts = ROOT / 'build/clang/native-layout/facts.json'
    out = work / 'retained'
    out.mkdir()
    cmd = ['php', 'compiler/tests/retention/llvm_installed.php', app, out, config]
    with subprocess.Popen(cmd, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, env=ENV) as host:
        def edit():
            host.stdin.write('edit\n')
            host.stdin.flush()
            return json.loads(host.stdout.readline())

        try:
            for label, records, main, error in revisions():
                (app / 'records.phs').write_text(records)
                (app / 'main.phs').write_text(main)
                retained = edit()
                if error:
                    assert error in retained['error'], (label, retained)
                else:
                    assert 'error' not in retained, (label, retained)
                    execute(out / 'bin/program', OUTPUT)
                for target in ('llvm', 'cpp'):
                    fresh = work / label / target
                    options = [] if target == 'llvm' else ['--ir-cpp']
                    result = run('php', 'compiler/main.php', 'build', app, facts, fresh / 'gen', fresh / 'bin',
                                 config, *options, status=1 if error else 0)
                    if error:
                        assert error in result.stderr and 'Fatal error' not in result.stderr, (label, result.stderr)
                        continue
                    execute(fresh / 'bin/program', OUTPUT)
                    if target == 'llvm':
                        assert ir(out) == ir(fresh), label
                        source = b'\n'.join(ir(fresh).values()).decode()
                        bodies = re.findall(r'^define void @(scpp_g_\w+)\(', source, re.M)
                        concrete = re.findall(r'^define .*?@(fn_\w+_generic_record_\w+)\(', source, re.M)
                        assert len(set(bodies)) == len(bodies) == 6 and not concrete, (label, bodies, concrete)
                        print(label, 'shared', len(bodies), 'concrete', len(concrete), flush=True)
            native = edit()['native']
            assert not native['compiled'] and not native['linked'], native
        finally:
            host.stdin.close()
    print('Record arity, binder identity, constraints and retained recovery passed')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as work:
        verify(Path(work))
