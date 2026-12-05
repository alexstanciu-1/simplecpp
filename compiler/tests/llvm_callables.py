"""Cross-unit routine references, captured slots and first-class callable results."""
from pathlib import Path
import json
import subprocess
import sys
import tempfile

php, clang, facts, archive = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{}')
    (app / 'api.phs').write_text('''
final class Label implements Stringable { public override function to_string():string {return "P";} }
function render(Stringable $x):string {return (string)$x;}
class Handler {
    public function<int(int)> $run;
    public static function<int(int)> $global;
    public static string $label = "OK";
    public static function install(int $offset): void {self::$global=fn($n)=>$n+$offset;}
}
function apply(callback<int,int> $op, int $n): int {return $op($n);}
function collect(int $base=7,int ...$xs):int {
    foreach ($xs as &$x){$base+=$x; $x=99;} return $base;
}
function make_ops(int $offset):vector<function<int(int)>> {return [fn($x)=>$x+$offset];}
function replace_op(vector<function<int(int)>> &$ops):int {$ops[0]=fn($x)=>$x+20;$ops[]=fn($x)=>$x;return 3;}
function plus(int $n): int {return $n+2;}
function maker(string $text): function<string(int)> {
    return function(int $n) use ($text): string {return $text . (string)$n;};
}
''')
    caller = r'''
$n=1;
$inc=function() use (&$n): int { $n+=1; return $n; };
echo apply(plus(...),$inc()), $n;
$f function<int(int)> = fn($x)=>$x+1;
$replace=function() use (&$f): int { $f=fn($x)=>$x+10; return 6; };
echo $f($replace()), $f(6);
$op=maker("A\0B"); echo $op(3);
$local=fn(int $x=8):int=>$x+1;echo $local(),$local(x:1);
$ref function<int&(int&)> = fn&(&$v)=>$v;
$alias =& ($ref)($n); $alias+=2; echo $n;
$h = new Handler(); $h->run=plus(...); Handler::install($n);
echo ($h->run)(1), (Handler::$global)(2), Handler::$label;
$v vector<int> = [2,3];
echo collect(), collect(base:5), collect(1,2,3), collect(1,...$v), $v[0];
$sum = fn(int ...$xs):int=>count($xs); echo $sum(4,5),$sum(...$v);
$p=new Label(); echo $p, "<$p>", render($p);
$ops=make_ops(4);$saved=$ops;echo ":",$ops[0](replace_op($ops)),":",$ops[0](3),":",$saved[0](3);
$absent function<int(int)>;$ops[]=$absent;echo isset($ops[0]) && !isset($ops[2]) && !isset($ops[8]) ? "Y":"?";
return 0;
'''
    main = app / 'main.phs'
    for text, expected in ((caller, b'42716A\0B392436OK7566222P<P>P:7:23:7Y'), (caller.replace('+=2;', '+=5;'), b'42716A\0B392739OK7566222P<P>P:7:23:7Y')):
        main.write_text(text)
        build = json.loads(subprocess.check_output([php, repo / 'compiler/main.php', 'llvm', 'project', app, facts, work / 'ir']))
        exe = work / 'run'
        subprocess.run([clang, '-w', '-stdlib=libc++', *build['modules'].values(), archive, '-o', exe], check=True)
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
