"""PHP donor cases supplementing the namespace, member, foreach and enum fixtures."""
import argparse
from pathlib import Path
from tempfile import TemporaryDirectory

from app_namespace_native import artifacts, invoke, service
from exceptions_native import fresh_build, native
from extends_native import ROOT, runtime, source_edit


# Revisions of main.phs in one compiler. Error strings include the source location.
CASES = [
    ('chained-assignment',
     '$a = $b = 1; return 8;',
     'main.phs:1:1: Chained assignment requires an existing local: $a'),
    ('existing-chained-assignment',
     '$a=0; $b=0; $a=$b=4; echo $a,$b; return 8;',
     (8, b'44', b'')),
    ('split-assignment',
     'class Box {public int $n=7;} function makeBox():Box {echo "M"; return new Box();} '
     '$b=makeBox(); $a=$b; $b->n=9; echo $a->n; return 8;',
     (8, b'M9', b'')),
    ('discarded-arithmetic',
     '$a=1; $b=2; $c=3; $a + 1; return 8;',
     (8, b'', b'')),
    ('discarded-arithmetic-call',
     'function observed():int {echo "C"; return 2;} 1 + observed(); return 8;',
     (8, b'C', b'')),
    ('discarded-division',
     '$divisor=0; 7 / $divisor; return 8;',
     (1, b'', b'division_by_zero\n')),
    ('discarded-call-result',
     'function observed():int {echo "C"; return 2;} observed(); return 8;',
     (8, b'C', b'')),
    ('unused-result-still-checked',
     '$x=2; $divisor=0; $unused=$x / $divisor; return 8;',
     (1, b'', b'division_by_zero\n')),
    ('integer-hash-indexed-empty',
     'function missingOrZero(hash<int,string> &$counts, string $key):bool {'
     'return !hash_contains($counts,$key) || $counts[$key]===0;} '
     '$counts hash<int,string> = []; $counts["zero"]=0; $counts["negative"]=-3; '
     'echo (int)missingOrZero($counts,"absent"), (int)missingOrZero($counts,"zero"), '
     '(int)missingOrZero($counts,"negative"), count($counts), (int)hash_contains($counts,"absent"); '
     'return 8;',
     (8, b'11020', b'')),
    ('nullable-string-field',
     'class A {public ?string $x;} $a=new A(); echo (int)isset($a->x); return 8;',
     (8, b'0', b'')),
    ('nullable-class-field',
     'class B {} class A {public ?B $b;} $a=new A(); if ($a->b===null) {echo 1;} return 8;',
     (8, b'1', b'')),
    ('scope',
     '$f /** function<int(int)> */; if (true) { $f = function (int $x): int { return $x + 1; }; } echo $f(5); return 8;',
     'main.phs:1:1: Unknown or not-yet-initialized local/global: f'),
    ('declared-callable',
     '$f function<int(int)>; if (true) { $f = function (int $x):int {return $x+1;}; } echo $f(5); return 8;',
     (8, b'6', b'')),
    ('scope-control',
     '$f = function (int $x): int { return $x + 1; }; echo $f(5); return 8;',
     (8, b'6', b'')),
    ('unqualified-call',
     'namespace App; function f():void {g();} function g():void {echo "local";} f(); return 8;',
     (8, b'local', b'')),
    ('order',
     '$a = $b; $b = 1; return 8;',
     'main.phs:1:6: Unknown or not-yet-initialized local/global: b'),
    ('used-import',
     'namespace App; use Lib\\X; $a=new X(); echo $a->n; return 8;',
     (8, b'7', b'')),
    ('empty-entry', '<?php', (0, b'', b'')),
    ('script', '<?php\n$v vector<int>=[]; $v[]=4; $n=8; $n>>=1; '
     'if ($n >= 5) {return 7;} echo $v[0], $n;', (0, b'44', b'')),
    ('declarations-only', 'function spare():int {return 7;}', (0, b'', b'')),
    ('exec1',
     'namespace A { compute(1); }',
     (0, b'1', b'')),
    ('exec1-control',
     'namespace A { compute(1); return 8; }',
     (8, b'1', b'')),
    ('exec2',
     'namespace A { compute(1); return 1; }',
     (1, b'1', b'')),
    ('exec3',
     'namespace A { compute(1); class X {} compute(2); }',
     (0, b'12', b'')),
    ('exec3-control',
     'namespace A { compute(1); class X {} compute(2); return 8; }',
     (8, b'12', b'')),
    ('exec5',
     'namespace A { compute(1); namespace B { class X {} } compute(3); }',
     'main.phs:1:27: Nested/additional namespaces, body-local use and export are not supported in this slice'),
    ('resolve',
     'class A {public function __construct(){echo "ctor";}} $a=new A(); A\\B\\f(); return 8;',
     (8, b'ctorfunc', b'')),
    ('ns-class',
     'namespace A; class X {public int $n=7; public static function make():int{return 9;}} function f():X{return new X();} function rooted():X{return new \\A\\X();} $a=f(); $b=rooted(); echo $a->n,$b->n,X::make(),\\A\\X::make(),$a::make(); return 8;',
     (8, b'77999', b'')),
    ('ns-relative',
     r'namespace A\B; class X { public int $n=99; } '
     r'function makeLocal():int { $x=new A\B\X(); return $x->n; } echo makeLocal(); return 8;',
     (8, b'7', b'')),
    ('untyped-const',
     'class A { public const X = 1; } echo A::X; return 8;',
     'main.phs:1:26: Expected identifier'),
    ('typed-const',
     'class A { public const int X = 1; } echo A::X; return 8;',
     (8, b'1', b'')),
    ('unknown-field',
     'class A { public function assignField():void { $this->y = 1; } } $a=new A(); $a->assignField(); return 8;',
     'main.phs:1:48: Unknown field A.y'),
    ('dynamic-field',
     'class A { public int $x=0; public function assignField(string $name):void { $this->$name = 1; } } $a=new A(); $a->assignField("x"); return 8;',
     'main.phs:1:84: Expected identifier'),
    ('direct-field',
     'class A {public int $x=0; public function assignField():void {$this->x=1;}} $a=new A(); $a->assignField(); echo $a->x; return 8;',
     (8, b'1', b'')),
    ('dynamic-method',
     'class A { public function f():void { echo 1; } } $a=new A(); $name="f"; $a->$name(); return 8;',
     'main.phs:1:77: Expected identifier'),
    ('direct-method',
     'class A {public function f():void {echo 1;}} $a=new A(); $a->f(); return 8;',
     (8, b'1', b'')),
    ('destructor',
     'class A { public function __destruct(){} } $a=new A(); $a->__destruct(); return 8;',
     'main.phs:1:56: Explicit destructor invocation is forbidden'),
    ('abstract-static',
     'abstract class A { abstract static function f(): int; } return 8;',
     'main.phs:1:20: Virtual modifiers require a public or protected instance method: A::f'),
    ('intmax',
     '$a = PHP_INT_MAX; echo $a; return 8;',
     'main.phs:1:6: Unknown constant: PHP_INT_MAX'),
    ('intmax-control',
     '$a = 9223372036854775807; echo $a; return 8;',
     (8, b'9223372036854775807', b'')),
]


def prove(work, quick=False):
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{}')
    source_edit(app / 'lib.phs', r'namespace Lib; class X {public int $n=7;}')
    source_edit(app / 'compute.phs', 'namespace A; function compute(int $i):void {echo $i;}')
    source_edit(app / 'f.phs', r'namespace A\B; function f():void {echo "func";}')
    source_edit(app / 'deep.phs', r'namespace A\B\A\B; class X { public int $n=7; }')
    output = work / 'out'
    library = ROOT/'build/clang/libscpp_runtime.a' if quick else runtime(work, 'clang++', [ROOT / 'runtime/generated/src/hash.cpp'])
    resident = service(app, output)
    try:
        for label, source, expected in CASES:
            if quick and label not in {'integer-hash-indexed-empty', 'declared-callable', 'scope', 'used-import', 'order'}:
                continue
            source_edit(app / 'main.phs', source)
            before = artifacts(output)
            actual = invoke(resident)
            fresh = work / ('fresh-' + label)
            control = fresh_build(app, fresh)
            if isinstance(expected, str):
                assert actual.get('error', '').endswith('/' + expected), (label, actual)
                assert control.get('error') == actual['error'], (label, control)
                assert artifacts(output) == before, label
            else:
                assert 'error' not in actual and 'error' not in control, (label, actual, control)
                assert artifacts(output) == artifacts(fresh), label
                native(output, work / label, expected, library, cxx_flags=("-stdlib=libc++",) if quick else ())
    finally:
        resident.stdin.close()
        assert resident.wait() == 0


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--quick", action="store_true")
    quick = parser.parse_args().quick
    with TemporaryDirectory() as tmp:
        prove(Path(tmp), quick)
