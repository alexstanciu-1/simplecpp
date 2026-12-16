"""Cross-family witnesses. Policy questions have no assumed outcome."""
from audit import HERE, observe, write
from native import execute, oracle
import sys

cases = []


def add(area, name, source, output=None, expected='emit'):
    cases.append(dict(case_id=str(area)+'.'+name, source=source, inspect='', expected=expected, output=output))


record = 'struct R { public int $n = 7; public string $s = "x"; } '
cls = 'class C { public int $n = 7; public string $s = "x"; } '
enum = 'enum E : int { case A = 1; case B = 2; } '
tag = 'enum P { case None; case Some(int); } '
for owner in ['shared','unique','weak']:
    add(1,owner+'-nullable',record+f'$v ?{owner}<R>;',expected='reject')
    add(1,owner+'-nested',record+f'$v {owner}<shared<R>>;',expected='reject')
add(1,'inherited-inline','class Base {} class Child extends Base {} $v value<Child>;',expected='reject')
add(1,'class-default',cls+'$v C = new C(); $w ?C = null; echo $v->n, $w === null;', '7true')
add(1,'result-field','struct Box { public result<int> $r; }',expected='reject')
add(1,'result-return-nested','function f():result<result<int>> { return 1; }',expected='reject')
add(1,'enum-optional',enum+'$v ?E = E::A; echo isset($v);','true')
add(1,'global-enum',enum+'global $v E = E::A; echo $v === E::A;', 'true')
for name, decl, init in [('int','int','3'),('byte','byte','(byte)3'),
                         ('float','float','3.0'),('bool','bool','true'),('string','string','"x"')]:
    local = f'$x ?{decl} = {init}; '
    expr = {'bool':'!$x','string':'$x . "y"'}.get(name,'$x + 1')
    add(2,'read-'+name,local+'echo '+expr+';', {'bool':'false','string':'xy'}.get(name,'4'), 'probe')
    add(2,'presence-'+name,local+'echo isset($x), $x !== null;', 'truetrue')
    if name != 'bool':
        update = '$x .= "y";' if name=='string' else '$x += 1;'
        add(4,'write-'+name,local+update+' echo '+expr+';', 'xyy' if name=='string' else '5','probe')
        if name != 'string':
            add(4,'step-'+name,local+'++$x; echo $x + 1;', '5','probe')
    add(7,'fallback-'+name,local+'echo $x ?? '+init+';', {'string':'x','bool':'true'}.get(name,'3'),'probe')
for family in ['result','result_or_bool','result_or_false']:
    local = f'$x {family}<int> = 3; '
    add(2,family+'-compare',local+'$y ?float = 3.0; echo $x == $y, $y != $x;', 'truefalse')
    add(2,family+'-bitwise',local+'echo ($x << 1) | 1;', '7')
    add(3,family+'-cast',local+'echo (float)$x;', '3','probe')
    add(4,family+'-write',local+'$x += 1;',expected='reject')
    add(5,family+'-argument','function f(int $v):int { return $v; } '+local+'echo f($x);',expected='reject')
    add(7,family+'-recover',local+'echo $x ?? 0;',expected='reject')
    add(7,family+'-optional',f'function f():{family}<?int> {{ return null; }} $r = f(); echo is_success($r), $r ?? 4;', 'true4')
for name, prefix, typ, init in [('inline',record,'R','new R()'),('shared',record,'shared<R>','new R()'),
                               ('unique',record,'unique<R>','new R()'),('class',cls,'C','new C()'),
                               ('value',cls,'value<C>','new C()')]:
    base = prefix+f'$v {typ} = {init}; '
    add(4,name+'-fields',base+'$v->n += 2; --$v->n; $v->s .= "y"; echo $v->n, $v->s;', '8xy','probe')
    add(5,name+'-ref',prefix+f'function modify({typ} &$a):void {{ $a->n++; }} '+base[len(prefix):]+'modify($v); echo $v->n;', '8')
    produce = prefix+f'function f():result<{typ}> {{ return {init}; }} $r = f(); '
    add(5,name+'-take',produce+'if (take($a) = $r) { echo $a->n, $a->s; }', '7x','probe')
    add(5,name+'-direct',produce+'echo $r->n;',expected='reject')
    add(6,name+'-copy',base+'$b = $v; $v->n = 8; echo $b->n;',
        None if name=='unique' else ('7' if name in ['inline','value'] else '8'),'reject' if name=='unique' else 'emit')
add(2,'weak-field',record+'$v weak<R>; echo $v->n;',expected='reject')
add(2,'locked-field',record+'$v shared<R> = new R(); $w = weak($v); echo lock($w)->n;', '7')
add(2,'enum-order',enum+'echo E::A < E::B;', 'true')
add(3,'nullable-result-int','$r result<?int> = 3; $x int = $r; echo $x;', '3')
add(3,'nullable-result-float','$r result<?float> = 3.0; $x float = $r; echo $x;',expected='reject')
add(3,'checked-text','$s string = "+17"; echo (int)$s;', '17')
add(3,'nullable-text','$s ?string = "+17"; echo (int)$s;', '17','probe')
add(3,'typed-text-arg','function f(int $n):int { return $n; } $s string = "17"; echo f($s);',expected='reject')
add(3,'nullable-class',cls+'$v ?C = new C(); $a C = $v; echo $a->n;', '7')
add(4,'alias-string','function replace(string &$s):string { $s = "b"; return "c"; } $s string = "a"; $s .= replace($s); echo $s;', 'ac')
add(5,'callback',record+'$x shared<R> = new R(); $f function<int(shared<R>)> = fn($a) => $a->n; echo $f($x);','7','probe')
add(6,'fixed-array','$a fixed_array<byte,3> = [1,2,3]; echo (int)$a[1];','2','probe')
add(6,'weak-expiry',record+'$v shared<R> = new R(); $w = weak($v); $v = null; echo lock($w) === null;', 'true')
add(6,'unique-reuse',record+'function f():result<unique<R>> { return new R(); } $r = f(); take($a) = $r; take($b) = $r;',expected='reject')
add(7,'enum-match',enum+'$v E = E::B; echo match ($v) { E::A => 1, E::B => 2 };','2')
add(7,'tag-match',tag+'$v = P::Some(5); echo match ($v) { P::None => 0, P::Some($n) => $n };','5','probe')
add(7,'enum-switch',enum+'$v E = E::B; switch ($v) { case E::B: echo 2; break; default: echo 1; }','2','probe')
add(7,'short-circuit','$v ?int = null; if (isset($v) && $v + 1 > 0) { echo 0; } else { echo 1; }','1')
add(7,'while-break','$i int = 0; while ($i < 5) { ++$i; if ($i === 2) { break; } } echo $i;', '2')
add(8,'exception','function f():void { try { throw new Exception("e"); } finally { echo "F"; } } try { f(); } catch (Exception $e) { echo "C"; }','FC')
add(8,'rollback','struct R { public function __destruct() { echo "D"; } } function f():void { $r R; throw new Exception("e"); } try { f(); } catch (Exception $e) { echo "C"; }','DC')
add(8,'generator','function gen():Iterator<int> { yield 1; yield 2; } foreach (gen() as $v) { echo $v; }','12')
add(8,'async-owned',record+'async function f(shared<R> $v):int { await async_sleep_ms(1); return $v->n; } $x shared<R> = new R(); echo await f($x);','7')
add(8,'async-variable','async function f():int { return 1; } $task = f();',expected='reject')
add(9,'async-shared',record+'async function f():shared<R> { return new R(); } $x = await f(); echo $x->n;', '7')
add(9,'async-class',cls+'async function f():C { return new C(); } $x = await f(); echo $x->n;', '7')
add(9,'async-inline',record+'async function f():R { $r R; return $r; } $x = await f(); echo $x->n;', '7','probe')
add(9,'async-unique',record+'async function f():unique<R> { return new R(); } $x = await f(); echo $x->n;', '7','probe')
add(9,'async-weak',record+'async function f(shared<R> $v):weak<R> { return weak($v); } $x shared<R> = new R(); $w = await f($x); echo lock($w)->n;', '7','probe')
add(9,'async-nullable','async function f():?int { return 7; } $x = await f(); echo $x ?? 0;', '7','probe')
add(9,'async-string','async function f():string { return "ok"; } echo await f();','ok')


add(1,'field-result-static','class Box { public static result<int> $r = 1; }',expected='reject')
add(1,'global-result','global $r result<int> = 1;',expected='reject')
add(1,'arg-result','function f(result<int> $r):void {}',expected='reject')
add(1,'uninitialized-class',cls+'$v C; echo $v->n;',expected='reject')
add(2,'sentinel-state','$v result_or_false<int> = false_sentinel; echo is_success($v), $v === false;', 'falsetrue')
add(2,'value-zero','$v result<int> = 0; echo is_success($v), (bool)$v;', 'truefalse')
add(3,'text-round-trip','$s string = "+17"; $i int = (int)$s; echo (string)$i;', '17')
add(4,'writable-ref','function f(?int &$n):void { $n *= 2; } $v ?int = 4; f($v); echo $v ?? 0;', '8','probe')
add(4,'narrow-field','struct B { public byte $n = 2; } $x B; $x->n *= 3; echo (int)$x->n;', '6','probe')
add(5,'ref-return','function &borrow(int &$x):int { return $x; } $x int = 1; $a =& borrow($x); $a++; echo $x;', '2','probe')
add(5,'default-call','class Calc { public static function value(int $n = 2):float { return $n + 0.5; } } echo Calc::value();', '2.5')
add(6,'static-owner','class Holder { public int $n = 4; public static ?Holder $item = null; } Holder::$item = new Holder(); echo Holder::$item->n; Holder::$item = null; echo Holder::$item === null;', '4true','probe')
add(6,'static-text','class Name { public static string $s = "a"; } Name::$s .= "b"; echo Name::$s;', 'ab','probe')
add(6,'global-text','global $word string = "a"; $word .= "b"; echo $word;',expected='reject')
add(6,'qualified-global-text',r'namespace GlobalWrite; global $word string = "a"; \GlobalWrite\$word .= "b"; echo $word;', 'ab')
add(6,'nullable-field','struct Holder { public ?int $v; } $x Holder; $x->v = 2; $x->v += 3; echo $x->v ?? 0;', '5','probe')
add(6,'captured-owner',record+'$a shared<R> = new R(); $f = function() use ($a):int { return $a->n; }; $a = null; echo $f();','7')
add(7,'conditional-owner',record+'$a shared<R> = new R(); $b shared<R>; $c = $b ?? $a; echo $c === $a;', 'true')
add(8,'never-catch','function stop():never { throw new Exception("stop"); } try { stop(); } catch (Exception $e) { echo "C"; } finally { echo "F"; }','CF')
add(8,'void-finally','function step(int &$v):void { ++$v; } function f(int &$v):void { try { return step($v); } finally { $v *= 2; } } $n int = 3; f($n); echo $n;', '8')
add(8,'generator-cleanup','function seq():Iterator<int> { try { yield 1; yield 2; } finally { echo "F"; } } foreach (seq() as $v) { echo $v; break; }','1F','probe')


for typ in ['byte','?byte','?int']:
    setup = f'$a int = 4; $b {typ} = (byte)2; '
    add(4,'rhs-add-'+typ,setup+'echo $a + $b;','6','probe')
    add(4,'rhs-assign-'+typ,setup+'$a += $b; echo $a;','6','probe')
    add(4,'rhs-expanded-'+typ,setup+'$a = $a + $b; echo $a;','6','probe')
for typ, value in [('?int','2'),('?float','2.0'),('?string','"z"')]:
    base = f'struct Box {{ public {typ} $v; }} $x Box; '
    add(4, 'coalesce-field-'+typ, base+f'$x->v ??= {value}; echo $x->v === null;','false','probe')
    add(4, 'assign-field-'+typ, base+f'$x->v = {value}; echo $x->v ?? {value};','z' if 'string' in typ else '2','probe')


if __name__ == '__main__':
    rows, live = [], []
    for c, obs in zip(cases,observe(cases),strict=True):
        stage = next((k for k in ('parse','symbols','prepare','lower','cpp','llvm')
                      if obs.get(k) not in ('ok','emitted')), 'emitted')
        result = dict(case_id=c['case_id'], expected=c['expected'], stage=stage,
                      cpp=obs.get('cpp',''), llvm=obs.get('llvm',''),
                      detail=obs.get('message') or obs.get('cpp_message') or obs.get('llvm_message',''))
        rows.append(result)
        if stage == 'emitted' and c['output'] is not None:
            live.append(dict(source=c['source'], **oracle(c['case_id'],c['output'])))
        elif stage != 'prepare' or c['expected'] != 'reject':
            print(c['case_id'], stage, result['detail'][:100])
    write('cross.tsv',rows)
    print(len(rows),len(live))
    if '--native' in sys.argv:
        execute(live,'cross-native.tsv')
