"""Run typed collection callbacks through both backends, comparing output and failure cleanup."""
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive, *groups = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
source = r'''
struct Grid {public fixed_array<fixed_array<byte,2>,2> $cells;}
struct Item {public int $n; public function __construct(int $n){$this->n=$n;}}
function makeItem(int $n):Item {$item Item($n);return $item;}
$v vector<int>=[1,2,3];
$items=array_map(makeItem(...),$v);
$keep=array_filter($items,fn($i):bool=>$i->n!==2);
echo count($keep),$keep[2]->n;
$h hash<int,string>=["05"=>2,"5"=>0,"X"=>3];
$words=array_map(fn($n):string=>"v".(string)$n,$h);
foreach ($words as $key=>$word){echo $key,$word;}
$positive=array_filter($h);
foreach ($positive as $key=>$n){echo $key,$n;}
try {$words=array_map(function(int $n):string {echo "."; if($n===0){throw new Exception("stop");}return "changed";},$h);}
catch(Exception $e){echo $words["05"],$e->get_message();}
$empty vector<int>=[]; $none function<string(int)>; echo count(array_map($none,$empty));
$bytes fixed_array<byte,3>=[2,1,2]; $labels=array_map(fn(byte $x):int=>(int)$x+1,$bytes);
echo $labels[0],$labels[1],$labels[2]; $grid fixed_array<fixed_array<byte,2>,2>=[[1,2],[3,4]];
$copy=$grid[1]; $copy[0]=7; $grid[0][1]=9; echo (int)$grid[1][0],(int)$grid[0][1],(int)$copy[0];
$g Grid; $g->cells[1][0]=42; $g2=$g; $g2->cells[1][0]=8; echo (int)$g->cells[1][0];
$z fixed_array<byte,0>=[]; echo count($z); return 0;
'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    main = work / 'main.phs'
    cases = [
        (source, 0, b'2305v25v0Xv3052X3..v2stop0323397420', b''),
        ('function rhs():byte {echo "R";return 7;} $a fixed_array<byte,2>; $a[-1]=rhs();return 0;',
         1, b'', b'sequence_index_out_of_range\n'),
    ]
    if groups == ['map-cleanup']:
        cases = [('struct Part {public int $n;public function __destruct(){echo "D",$this->n;}}'
                  'function part(int $n):Part {if($n===3){echo "X";throw new Exception("stop");}'
                  '$p Part;$p->n=$n;return $p;}'
                  '$v vector<int>=[1,2,3];try{$parts=array_map(part(...),$v);}catch(Exception $e){echo "F";}return 0;',
                  0, b'D1D1D2D2XD2D1F', b'')]
    if groups == ['map']:
        from collection_map import source as mapped
        cases = [('struct Part {public int $n;public function __destruct(){echo "D",$this->n;}}'
                  'function part(int $n):Part {$p Part;$p->n=$n;return $p;}'
                  '$v vector<int>=[2,4];$parts=array_map(part(...),$v);echo "E";return 0;',
                  0, b'D2D2D4D4ED4D2', b''), (mapped, 8, b'121221/19two/2one21/05two/5one212', b''),
                 ('struct Price {public int $n=8;}function price(int $n):Price {$p Price;$p->n=$n;return $p;}'
                  '$v vector<int>=[2,4,8];$p=array_map(price(...),$v);echo $p->capacity(),$p[2]->n;'
                  '$i=array_map(fn($x):int=>$x->n,$p);$i->reserve(12);$i=array_map(fn($x):int=>$x->n,$p);'
                  'echo $i->capacity(),$i[1];return 0;', 0, b'4844', b'')]
    if groups == ['subset']:
        from collection_subset import source as filtered
        cases = [
            (filtered, 8, b'10/20/30/K05/02/30/30', b''),
            ('$m mixed=[4=>0,"a"=>2,8=>3];$r=array_filter($m,fn(mixed $x):bool=>(int)$x!==0);'
             'foreach($r as $k=>$v){echo (string)$k,(int)$v;}return 0;', 0, b'a283', b''),
            ('$d dynamic={};$d["a"]=1;$d["b"]=2;$out=array_filter($d,function(dynamic $v)use(&$d):bool {'
             'echo (int)$v;$d->clear();$d["new"]=9;return true;});'
             'echo count($out),count($d);return 0;', 0, b'111', b''),
        ]
    for program, status, stdout, stderr in cases:
        main.write_text(program)
        for backend, suffix in [('cpp', '.cpp'), ('llvm', '.ll')]:
            unit, exe = work / ('main'+suffix), work / backend
            subprocess.run([php, repo/'compiler/main.php', backend, 'php', main, facts, unit], check=True)
            subprocess.run([clang, '-w', '-std=c++23', '-stdlib=libc++', '-I', repo/'runtime/generated/public',
                            unit, archive, '-o', exe], check=True)
            result = subprocess.run([exe], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (status, stdout, stderr), result
