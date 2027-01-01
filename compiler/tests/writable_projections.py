"""Focused PHS destination cases shared by the resident C++ compiler and installed LLVM 2 SDK."""
import argparse
import json
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory
from collection_goal_native import guard, revisions
from writable_inline_paths import llvm
from writable_projection_roots import cases as roots
from writable_projection_methods import cases as methods
from writable_projection_ensure import cases as ensure
from writable_projection_generics import cases as generics
from writable_projection_loop import cases as loop


def effects():
    model = """
struct Meta {public int $n=1;}
struct Slot {public int $n=1; public Meta $meta; public string $text="A";}
$x Slot;
$a vector<Slot>=[$x];
$h hash<Slot,string>=[];
$h["k"]=$x;
$z=2;
"""
    return [
        ("shared-read", model + """
class Session { public vector<Slot> $rows; public hash<Slot,string> $map; public int $offset=2; }
$s=new Session();
$s->rows[]=$x;
$s->map["k"]=$x;
$a[0]->n=$s->offset;
echo $a[0]->n;
$s->rows[0]->n=$s->rows[0]->n+1;
echo $s->rows[0]->n;
$s->rows[0]->n=$s->offset;
$copy=$s->offset;
$s->map["k"]->meta->n=$copy;
$s->map["k"]->meta->n+=($z>0 ? (int)$s->offset : -$s->offset);
echo $s->rows[0]->n,$s->map["k"]->meta->n,$s->map["k"]->text;
return 8;""", b"2224A"),
        ("effects", model + """
function choose(bool $flag):int {
    $x Slot;
    $v vector<Slot>=[$x];
    $v[0]->n=!$flag ? 3 : 2;
    $i=0;
    $rows vector<vector<Slot>>=[$v];
    $rows[0][(int)$i]->n=$flag ? $v[0]->n : 3;
    return $rows[0][0]->n;
}
$a[0]->n=(int)$z; echo $a[0]->n;
$a[0]->n=-$z; echo $a[0]->n;
$a[0]->n=$x->n+1; echo $a[0]->n;
$a[0]->n=$a[0]->n+1;
$h["k"]->meta->n=$a[0]->n+1;
$h["k"]->n+=match($z) {2=>3,default=>4};
echo $a[0]->n,$h["k"]->meta->n,$h["k"]->n,choose(true),choose(false),$a[0]->text;
return 8;""", b"2-2234423A"),
        ("logical-stores", model + """
class Session { public vector<Slot> $rows; }
function indexOnce():int {echo "I";return 0;}
$s=new Session();
$s->rows[]=$x;
$left=0;
$right=0;
$zero=0;
$a[indexOnce()]->n=(++$left==1 && ++$right==1) ? 3 : 4;
echo $a[0]->n,$left,$right,"|";
$a[0]->n=($z<0 && ++$right>0) ? 5 : 6;
echo $a[0]->n,$right,"|";
$s->rows[0]->n=($z>0 || 1%$zero>0) ? 7 : 8;
echo $s->rows[0]->n,"|";
foreach ($s->rows as &$item) {
    if ($item->n==7 || ++$right>0) { $item->n++; }
    $item->meta->n=($item->n<0 || ++$right<0) ? 9 : 2;
}
echo $s->rows[0]->n,$s->rows[0]->meta->n,$right;
return 8;""", b"I311|61|7|822"),
        ("logical-skipped-invalidation", model + """
function clearAll(vector<Slot> &$v):bool {$v=[];return true;}
$a[0]->n=(false && clearAll($a)) ? 1 : 2;
$a[0]->meta->n=(true || clearAll($a)) ? 3 : 4;
echo $a[0]->n,$a[0]->meta->n;
return 8;""", b"23"),
        ("logical-invalidation", model + """
function clearAll(vector<Slot> &$v):bool {$v=[];return true;}
$a[0]->n=($z>0 && clearAll($a)) ? 1 : 2;
return 8;""", "survives the right-hand side"),
        ("direct-helpers", model + """
class Session { public vector<Slot> $rows; }
function digits(int $first,int $middle=4,int $last=5):int {
    return 100*$first+10*$middle+$last;
}
function step(int $n):int {return $n+1;}
$s=new Session();
$s->rows[]=$x;
$alias=$s;
$saved=digits($z,last:7);
$a[0]->n=$saved;
$h["k"]->n=digits($z,last:7);
echo $a[0]->n,":",$h["k"]->n,"|";
$s->rows[0]->n=step($z);
$saved=step($z);
$s->rows[0]->meta->n=$saved;
echo $alias->rows[0]->n,":",$alias->rows[0]->meta->n,"|";
$i=0;
$a[0]->n=digits(last:++$i,first:++$i);
echo $a[0]->n,":",$i,"|";
$small uint8=6;
$h["k"]->meta->n=step($small);
foreach ($s->rows as &$item) { $item->n=step($item->n); }
echo $h["k"]->meta->n,":",$alias->rows[0]->n;
return 8;""", b"247:247|3:3|241:2|7:4"),
        ("direct-argument-invalidation", model + """
function keepValue(int $n):int {return $n;}
function clearAll(vector<Slot> &$rows):int {$rows=[];return 3;}
$a[0]->n=keepValue(clearAll($a));
return 8;""", "survives the right-hand side"),
        ("indirect-helper", model + """
$step=fn(int $n):int => $n+1;
$a[0]->n=$step($z);
return 8;""", "survives the right-hand side"),
        ("nested-helper", model + """
function step(int $n):int {return $n+1;}
function twice(int $n):int {return step(step($n));}
$a[0]->n=twice($z);
echo $a[0]->n;
return 8;""", b"4"),
        ("helper-cleanup", model + """
class Guard {public function __destruct() {echo "D";}}
function guarded():int {$guard=new Guard();return 5;}
$h["k"]->n=guarded();
return 8;""", "survives the call"),
        ("helper-managed-default", model + """
class Option {public function __construct() {echo "C";}}
function selectValue(int $n,Option $option=new Option(),int $extra=1):int {return $n+$extra;}
$a[0]->n=selectValue($z,extra:3);
return 8;""", "survives the right-hand side"),
        ("prebinding", """
struct Item {public int $n=2;}
$p unique<Item> = new Item();
$f=true;
$p->n=$f ? 3 : 4;
echo $p->n;
$p->n=match(1){1=>2,default=>3};
echo $p->n;
return 8;""", b"32"),
        ("invalidation", model + """
function erase(hash<Slot,string> &$h):int { $h->remove("k"); return 0; }
$h["k"]->n=erase($h);
return 8;""", "survives the right-hand side"),
        ("branch-invalidation", model + """
function clearAll(vector<Slot> &$v):int {$v=[];return 0;}
$a[0]->n=$z ? 1 : clearAll($a);
return 8;""", "survives the right-hand side"),
    ]


def missing():
    for key, literal in [('string','"absent"'), ('int','9')]:
        yield ('missing-' + key, f"""
struct Slot {{public int $n;}}
function key():{key} {{echo "K";return {literal};}}
$h hash<Slot,{key}>=[];
$h[key()]->n++;
echo "unexpected";
return 8;""", None)


def references():
    model = """
struct Item {public int $n=2;}
$x Item;
$v vector<Item>=[$x];
$h hash<Item,string>=[];
$h["k"]=$x;
"""
    return [
        ("references", model + """
function bump(Item &$x):void {$x->n++;}
function readItem(const Item &$x):int {return $x->n;}
function add(int &$n):void {$n+=2;}
function put<T>(T &$a,T $b):void where T:Element {$a=$b;}
function key():string {echo "K";return "k";}
bump($v[0]); bump($h[key()]);
add($v[0]->n); add($h["k"]->n); add($x->n);
echo readItem($v[0]),readItem($h["k"]),$x->n;
put<Item>($h["k"],$x);
echo $h["k"]->n;
$flag=true;
add($flag ? $v[0]->n : $x->n);
echo $v[0]->n,$x->n;
return 8;""", b"K554474"),
        ("alias", model + """
function clearBoth(Item &$x,vector<Item> &$v):void {$v=[];$x->n++;}
clearBoth($v[0],$v);
return 8;""", "Cannot prove the projected reference survives the call"),
        ("later-argument", model + """
function selectItem(Item &$x,int $n):void {$x->n=$n;}
function resetItems(vector<Item> &$v):int {$v=[];return 7;}
selectItem($v[0],resetItems($v));
return 8;""", "Cannot prove the projected reference survives the call"),
    ]


def verify_ir(folder):
    generated = folder / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    assert manifest['sources']
    for path in manifest['sources'].values():
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', generated / path], check=True)


def run(folder, sdk, source, expected):
    if expected is None:
        if sdk:
            llvm(folder, sdk, source, (1, b'K', b'hash_missing_key\n'))
            verify_ir(folder)
        else:
            guard(folder, 'php', 'missing', source, 'hash_missing_key',
                  expected_stdout=b'K', exception_type='std::out_of_range')
        return
    if sdk is None:
        revisions(folder, 'php', {'main': source}, [(None, None, expected)])
        return
    (folder / 'module.json').write_text('{"name":"app","general_api":true}')
    (folder / 'main.phs').write_text(source)
    result = subprocess.run([sdk / 'scpp', 'run', folder], capture_output=True, timeout=60)
    if isinstance(expected, str):
        assert result.returncode == 1 and expected.encode() in result.stderr and not result.stdout, result
    else:
        assert (result.returncode, result.stdout, result.stderr) == (8, expected, b''), result
        verify_ir(folder)


if __name__ == '__main__':
    groups = dict(roots=roots, missing=missing, effects=effects, references=references, methods=methods, ensure=ensure, generics=generics, loop=loop)
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('group', choices=groups)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    for name, source, expected in groups[args.group]():
        print(name, flush=True)
        with TemporaryDirectory(prefix='projection-') as tmp:
            run(Path(tmp), args.sdk.resolve() if args.sdk else None, source, expected)
