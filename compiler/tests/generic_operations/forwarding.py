"""Exercise recursive and independent forwarding with distinct descriptor orders."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from counts import invoke, measure, service
from policy import check


SOURCE = """
struct WideUnused { public int $a; public int $b; public int $c; public int $d; }
function transfer<T>(T $x):T where T:Integer { return move($x); }
function moved<T>(T $x):T where T:Integer { return transfer<T>(move($x)); }
function addUsed<A,B>(B $x,B $y):B where B:Integer { return $x+$y; }
function saveUsed<A,B>(B $x,B $y):B { return $x=$y; }
function second<A,B>(A $a,B $b):B { return $b; }
function choose<A,B>(A $a,B $b):A { return second<B,A>($b,$a); }
function repeat<T>(T $x,T $y):T { return second<T,T>($x,$y); }
function countdown<T>(int $n,T $x):T {
    if ($n===0) return $x;
    return countdown<T>($n-1,$x);
}
function odd<A,B>(int $n,A $a,B $b):A {
    if ($n===0) return $a;
    return even<B,A>($n-1,$b,$a);
}
function even<A,B>(int $n,A $a,B $b):B {
    if ($n===0) return $b;
    return odd<B,A>($n-1,$b,$a);
}
function publish<A,B>(A &$a,B &$b,A $x,B $y):A { $a=$x; $b=$y; return $a; }
function swap<A,B>(A &$a,B &$b,A $x,B $y):B { return publish<B,A>($b,$a,$y,$x); }
function widen<T>(T $x):int where T:Integer { return (int)$x; }
function separate<A,B>(A $a,B $b):int where A:Integer,B:Integer {
    $left int=widen<A>($a);
    $right int=widen<B>($b);
    return $left-$right;
}
function difference<A,B>(A $a,B $b):int where A:Integer,B:Integer { return (int)$a-(int)$b; }
function reverse<A,B>(A $a,B $b):int where A:Integer,B:Integer { return difference<B,A>($b,$a); }
function mirror<A,B>(A $a,B $b):int where A:Integer,B:Integer {
    return difference<A,B>($a,$b)-difference<B,A>($b,$a);
}
function same<T>(T $a,T $b):int where T:Integer { return difference<T,T>($b,$a); }
$text="first value in managed storage";
$next="new value in managed storage";
$n int=7;
echo choose<string,int>($text,$n),":",choose<int,string>($n,$text),":",repeat<string>($text,$next),"|";
echo countdown<string>(4,$text),":",odd<string,int>(3,$next,$n),":",even<string,int>(4,$text,$n),"|";
$out=swap<string,int>($text,$n,$next,9);
echo $out,":",$text,":",$n,"|";
$a byte=243;
$b int8=-13;
echo separate<byte,int8>($a,$b),":",separate<int8,byte>($b,$a),":",reverse<byte,int8>($a,$b),":",same<byte>($a,(byte)3),":",mirror<byte,int8>($a,$b);
echo "|",addUsed<WideUnused,int>(4,7),":",saveUsed<WideUnused,int>(4,7),":",(int)moved<byte>($a),":",moved<int>(40);
return 8;
"""
EXPECTED = (b'first value in managed storage:7:new value in managed storage|'
            b'first value in managed storage:new value in managed storage:7|'
            b'9:new value in managed storage:9|256:-256:-256:-240:512|11:7:243:40')
# An expanding argument cannot satisfy the same recursive signature.
EXPANDING = """
function expand<T>(const vector<T> &$a):int {
    $nested vector<vector<T>>=[$a];
    return expand<vector<T>>($nested);
}
$a vector<int>=[3];
return expand<int>($a);
"""


CHANGED = """
function flip<A,B,C>(int $n,A $a,B $b,C $v):C {
    if ($n===0) return $v;
    return flip<B,A,C>($n-1,$b,$a,$v);
}
"""
COLLAPSED = """
function relay<T,U>(T $x,U $v):U { return flip<T,T,U>(2,$x,$x,$v); }
echo relay<int,string>(3,"same");
return 8;
"""


def definitions(text, llvm):
    prefix = r'^define [^@\n]+@' if llvm else r'^[^\n{;]+ '
    symbols = re.findall(prefix + r'(fn_g\.\w+|scpp_g_\w+|fn_Q_\w+)\([^\n]*\) \{', text, re.M)
    algorithms = Counter(s.removeprefix('fn_g.').removeprefix('scpp_g_') for s in symbols)
    assert algorithms == Counter(re.findall(r'function (\w+)<', SOURCE)), algorithms
    # A writable edge must permute both value descriptors and destination slots.
    # Repeated arguments pass the same descriptor twice. Independent calls to
    # one child must each select the descriptor for that particular edge.
    call = 'call i64 @fn_g.' if llvm else 'scpp_g_'
    for name, slots in [('even', 'd1 d0'), ('odd', 'd1 d0'), ('publish', 'd1 d0 slot1 slot0'),
                        ('difference', 'd0 d1'), ('difference', 'd1 d0'), ('difference', 'd0 d0'), ('widen', 'd0'), ('widen', 'd1')]:
        args = ', '.join(('ptr %' if llvm else '') + arg for arg in slots.split())
        expected = f'{call}{name}({args},'
        count = 2 if name == 'difference' and slots == 'd1 d0' else 1
        assert text.count(expected) == count, expected


def verify(work, sdk):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    app = work / 'app'
    app.mkdir()
    module = dict(name='app', general_api=True, dependencies={'runtime': {'modules': ['numeric']}})
    (app / 'module.json').write_text(json.dumps(module))
    (app / 'main.phs').write_text(SOURCE)
    if sdk:
        run = subprocess.run([sdk / 'scpp', 'run', app], capture_output=True, timeout=15)
        assert (run.returncode, run.stdout, run.stderr) == (8, EXPECTED, b''), run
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
        measure(generated, work / 'native', EXPECTED)
        manifest = json.loads((generated / 'manifest.json').read_text())
    definitions((generated / manifest['sources'][manifest['entry']]).read_text(), sdk is not None)
    for case, source in [('expanding', EXPANDING), ('repeated', CHANGED + 'return flip<int,int,int>(2,3,4,8);'),
                         ('collapsed', CHANGED + COLLAPSED)]:
        error = check(work / case, sdk, source)
        assert 'Recursive generic calls cannot change the type argument' in error, error
    chain = """
function guarded<T>(T $x):T { $read=fn(int ...$ignored):T=>$x; return $read(0); }
function relay<T>(T $x):T { return guarded<T>($x); }
function outer<T>(T $x):T { return relay<T>($x); }
return outer<int>(8);
"""
    error = check(work / 'chain', sdk, chain)
    assert 'element.callback_signature' in error, error
    assert 'outer<T=int64>' in error and 'outer -> relay -> guarded' in error, error
    assert 'main.phs:5:' in error and 'main.phs:2:' in error, error
    print('LLVM 2' if sdk else 'C++', 'recursive, permuted, repeated and independent forwarding passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-forwarding-') as tmp:
        verify(Path(tmp), args.sdk)
