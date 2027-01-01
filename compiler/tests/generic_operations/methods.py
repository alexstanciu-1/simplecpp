"""Mutable fixed parameters and independent receiver and method binders."""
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

FREE = {
    'pick': '(int &$i,T $a,T $b):T { return match ($i++) { 0=>$a, default=>$b }; }',
    'outer': '(int $i,T $a,T $b):T { return PREFIXprivateWord<T>($i,$b,$a); }',
    'privateWord': '(int $i,T $a,T $b):T { return PREFIXpick<T>($i,$a,$b); }',
    'localWord': '(T $a,T $b):T { $i=0; return PREFIXpick<T>($i,$a,$b); }',
    'relay': '(int &$i,T $a,T $b):T { return PREFIXpick<T>($i,$b,$a); }',
    'watch': '(int &$i,int &$j,T $a,T $b):T { $i+=1; return $j===3 ? $a : $b; }',
    'toggle': '(bool &$flag,T $a,T $b):T { $flag=!$flag; return $flag ? $a : $b; }',
    'update': '(string &$s,string $next,T $x):T { $s=$next; return $x; }',
}
METHODS = {
    'relayText': '(string &$s,string &$other,C $x):C { return PREFIXupdate<C>($s,$other,$x); }',
    'assign': '(C $x,A $v):A { $this->a=$v; return $this->a; }',
    'read': '(int &$i,C $x):A { $i++; return $this->a; }',
    'write': '(C &$slot,C $x):C { return ($slot=$x); }',
    'forward': '(int &$i,C $x):B { return PREFIXpick<B>($i,$this->b,$this->b); }',
}


def program():
    source, expected, methods = [], [], []
    for prefix, marker in [('shared_', ''), ('special_', '#[Specialize]\n')]:
        for name, body in FREE.items():
            source.append(f'{marker}function {prefix}{name}<T>{body.replace("PREFIX", prefix)}')
        for name, body in METHODS.items():
            methods.append(f'{marker}public function {prefix}{name}<C>{body.replace("PREFIX", prefix)}')
        for n, (a, b, x, y) in enumerate([('int', 'string', '12', '"hi"'), ('string', 'int', '"hi"', '12')]):
            name = prefix + str(n)
            old = '"other"' if n else '17'
            source.append(f"""
function {name}():void {{
    $i=0; $flag=false; $s="old"; $slot={old};
    $pair Duo<{a},{b}> = {{a:{x},b:{y}}};
    echo {prefix}outer<{a}>($i,$slot,{x}),":",{prefix}privateWord<{a}>($i,{x},$slot),":",$i,":",{prefix}localWord<{a}>({x},$slot),":";
    echo {prefix}pick<{a}>($i,{x},$slot),":",{prefix}relay<{a}>($i,{x},$slot),":",{prefix}watch<{a}>($i,$i,{x},$slot),":";
    echo {prefix}toggle<{a}>($flag,{x},$slot),":",$flag,":",{prefix}update<{a}>($s,"changed",{x}),":",$s,":";
    $other="replacement";
    echo $pair->{prefix}relayText<{a}>($s,$other,{x}),":",$s,":",$other,":";
    echo $pair->{prefix}read<{b}>($i,{y}),":",$pair->{prefix}forward<{a}>($i,{x}),":",$i,":";
    echo $pair->{prefix}assign<{b}>({y},$slot),":",$pair->a,":";
    echo $pair->{prefix}write<{a}>($slot,{x}),":",$slot,"|";
}}
{name}();""")
            u, v, previous = x.strip('"'), y.strip('"'), old.strip('"')
            expected.append(f'{u}:{u}:0:{u}:{u}:{u}:{u}:{u}:true:{u}:changed:{u}:replacement:replacement:{u}:{v}:5:{previous}:{previous}:{u}:{u}|')
    return '\n'.join(['data struct Duo<A,B> { public A $a; public B $b;', *methods, '}', *source, 'return 8;']), ''.join(expected).encode()


def unavailable(work, sdk):
    source = """data struct Wrapper<A> {
    public A $value;
    public function guarded<B>(B $x):B { $read=fn(int $ignored=0):B=>$x; return $read(0); }
}
$b Wrapper<int>={value:7};
$v=$b->guarded<string>("name");
return 8;"""
    # Report the operation and the original call, including both independent binders.
    error = check(work / 'operation', sdk, source)
    assert 'main.phs:6:4:' in error and 'main.phs:3:' in error, error
    assert 'Unavailable shared implementation for Wrapper::guarded<A=int64, B=string>' in error, error
    reason = 'element.callback_signature'
    assert reason in error, error
    relay = '    public function read<B>(B $x):B { return $this->guarded<B>($x); }'
    chain = source.replace('    public function guarded', relay + '\n    public function guarded').replace('$b->guarded', '$b->read')
    error = check(work / 'chain', sdk, chain)
    assert 'main.phs:7:4:' in error and 'Wrapper::read<A=int64, B=string>' in error, error
    assert 'read -> guarded' in error and reason in error and 'main.phs:4:' in error, error
    # An unsupported entry default must not hide a changed recursive binder, even for coincident actuals.
    recursive = source.replace('):B {', '):void {').replace('return $read(0);', '$this->guarded<A>($this->value);')
    recursive = recursive.replace('$v=$b->guarded<string>("name")', '$b->guarded<int>(1)')
    error = check(work / 'recursion', sdk, recursive)
    assert 'main.phs:3:' in error and 'Recursive generic method calls cannot change the specialization: Wrapper::guarded' in error, error
    # The body now shares, but this nullable owner cannot supply its field descriptor.
    source = source.replace('$read=fn(int $ignored=0):B=>$x; return $read(0);', 'return $x;').replace('string>("name")', '?string>(null)')
    error = check(work / 'provider', sdk, source)
    assert 'main.phs:6:4:' in error and 'main.phs:3:' in error, error
    assert 'Unavailable descriptor for Wrapper::guarded<A=int64, B=nullable<string>>' in error, error
    assert 'plan.record_provider' in error, error


def verify(work, sdk):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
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
    text = (generated / manifest['sources'][manifest['entry']]).read_text()
    shared = re.findall(r'^(?:define [^@\n]+@fn_g\.|extern "C" [^\n]*?void scpp_g_)(\w+)\([^\n]*\) \{', text, re.M)
    concrete = re.findall(r'^[^\n;]*?fn_Q_\w+_generic(?:_method)?_internal_\d+_(\w+)_internal_64_[a-f0-9]{64}\([^\n]*\) \{', text, re.M)
    names = ['shared_' + name for name in FREE]
    names.extend(f'Q_3_Duo_member_{len(name)+7}_shared_{name}' for name in METHODS)
    assert Counter(shared) == Counter(names), shared
    assert Counter(concrete) == Counter('special_' + name for name in FREE | METHODS for _ in range(2)), concrete
    unavailable(work, sdk)
    print('LLVM 2' if sdk else 'C++', len(shared), 'shared bodies,', len(concrete), 'explicit specializations')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-methods-') as tmp:
        verify(Path(tmp), args.sdk)
