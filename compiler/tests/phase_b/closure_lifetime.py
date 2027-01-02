"""BQ04 keep captures alive after all earlier copies of the escaping closure are gone."""
import argparse
from pathlib import Path
import re
import subprocess
import sys
from tempfile import TemporaryDirectory

from support import compile_case, reject_case, verified_units


OWNER = """
class Owner {public int $id=1;public function __destruct(){echo "D",$this->id;}}
function observe<U>(const U &$x):int where U:Element {$copy=$x; return 3;}
"""
RELAY = """
class Holder {public function<int()> $read;}
function relay(function<int()> $f):function<int()> { $copy=$f; return $copy; }
function install(Holder $h):void {
    $first=creator<T>(VALUE);
    $last=relay($first);
    $h->read=$last;
}
$h=new Holder();install($h);echo "F";
"""
BORROW = """
function creator<T>(vector<T> &$a):function<int()> where T:Integer {
    $f=function() use (&$a):int {return (int)$a[0];};
    return $f;
}
$v vector<int>=[2];$f=creator<int>($v);echo $f();
"""


PARTIAL = """
function observe<U>(const U &$x):int where U:Element {$copy=$x; return 3;}
function creator<T>(const T &$x,const T &$y):function<int()> where T:Element {
    echo "B";
    $f=fn():int=>observe<T>($x)+observe<T>($y);
    echo "E";
    return $f;
}
$x="first owned value longer than inline storage";
$y="second distinct payload longer than inline storage";
$f=creator<string>($x,$y);
echo $f();
"""


def inject(sdk, folder, generated):
    sys.path.insert(0, str(sdk))
    from rollback import compile_probe, run
    (folder / 'gen').symlink_to(generated, target_is_directory=True)
    dest = folder / 'instrumented'
    dest.mkdir()
    exe = compile_probe(folder, dest, False)
    for unit in dest.glob('*.ll'):
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True, timeout=30)
    # First two allocations seed the inputs. Two captures precede the escaping environment,
    # its two owned field copies and finally two observer copies during invocation.
    total, output = run(exe, 0)
    assert (total, output) == (9, b'BE6')
    for nth in range(1, total + 1):
        _, output = run(exe, nth)
        assert output == (b'' if nth <= 2 else b'B' if nth <= 4 else b'BE'), (nth, output)


def program(case, mode):
    if case == 'partial':
        return PARTIAL, 'BE6'
    if case == 'borrow':
        return BORROW, None
    managed = case in ('owner', 'throw', 'composed')
    binding = 'Owner' if managed else 'uint8'
    constraint = 'Element' if managed else 'Integer'
    value = 'new Owner()' if managed else '5'
    setup = ''
    invoke = 'echo ($h->read)(),($h->read)();'
    capture = 'fn():int=>observe<T>($x)' if managed else 'fn():int=>(int)$x'
    expected = 'F33D1' if managed else 'F55'
    if case == 'vector':
        setup = '$v vector<T>=[$x];'
        capture = 'fn():int=>(int)$v[0]+(int)$x'
        expected = 'F1010'
    if case == 'composed':
        setup = '$v vector<T>=[$x];'
        capture = 'function() use ($v,$x):int {$y=$v[0];return observe<T>($y)+observe<T>($x);}'
        expected = 'F66D1'
    if case == 'throw':
        capture = 'function() use ($x):int {echo observe<T>($x);throw new Exception("stop");}'
        invoke = """
try {
    try {echo ($h->read)();}catch(Exception $e){echo "C";throw $e;}
} catch(Exception $e){echo $e->get_message();}
"""
        expected = 'F3CstopD1'
    source = f"""
function creator<T>(T $x):function<int()> where T:{constraint} {{
    {setup}
    $f={capture};
    return $f;
}}
"""
    source += RELAY.replace('VALUE', value) + invoke
    if mode == 'ordinary':
        source = source.replace('creator<T>', 'creator').replace('where T:' + constraint, '')
        source = re.sub(r'\bT\b', binding, source)
    else:
        source = source.replace('creator<T>(' + value, 'creator<' + binding + '>(' + value)
        if mode == 'specialized':
            source = '#[Specialize]' + source
    return (OWNER if managed else '') + source, expected


def verify(sdk, case, mode, valgrind):
    source, expected = program(case, mode)
    if expected is None:
        reject_case(sdk, source, 'Owned callable cannot erase a borrowed environment')
        print('Rejected borrowing escape')
        return
    with TemporaryDirectory(prefix='closure-lifetime-') as tmp:
        folder = Path(tmp)
        compile_case(folder, sdk, source)
        generated = folder / '.scpp/debug/compiler/generated'
        ir = '\n'.join(verified_units(generated).values())
        assert ir.count('define i64 @fn_g.creator(') == int(mode == 'shared')
        cmd = [folder / 'build/debug' / folder.name]
        if valgrind:
            cmd = ['valgrind', '--quiet', '--leak-check=full', '--errors-for-leak-kinds=all', '--error-exitcode=98', *cmd]
        run = subprocess.run(cmd, capture_output=True, text=True, timeout=20)
        assert (run.returncode, run.stdout, run.stderr) == (0, expected, ''), run
        if case == 'partial':
            inject(sdk, folder, generated)
        print(case, mode, expected)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('case', choices=['scalar', 'owner', 'throw', 'vector', 'composed', 'borrow', 'partial'])
    parser.add_argument('--mode', choices=['ordinary', 'shared', 'specialized'], default='shared')
    parser.add_argument('--valgrind', action='store_true')
    args = parser.parse_args()
    if args.case in ('borrow', 'partial') and args.mode != 'shared':
        parser.error('Borrow rejection and descriptor copy failures exercise the shared declaration')
    verify(args.sdk.resolve(), args.case, args.mode, args.valgrind)
