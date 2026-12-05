"""Compare lazy keyed and unkeyed generator execution with the C++ backend."""
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive, *workers = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
source = r"""
struct Counter implements Iterator<int,string> {
    public int $n=0;
    public function next(int &$v,string &$k):bool {
        if($this->n>=2){$v=99;return false;}
        $v=$this->n; $k="k"; $this->n++; return true;
    }
}
function boxEntries(dynamic $box):Iterator<int,string> {
    foreach ($box as $key=>$v){yield (string)$key => (int)$v;}
}
function counterValues(Counter $c):Iterator<int> {
    $v int=7; foreach ($c as $v) {yield $v;} yield $v;
}
struct Point {public int $n=7;}
function observe(shared<Point> $p):Iterator<weak<Point>> {yield weak($p);}
function abandon(shared<Point> $p,bool $advance):weak<Point> {
    $watch=weak($p); $cursor=observe($p); $p=null;
    if(lock($watch)===null){echo "lost";}
    if($advance){foreach ($cursor as $weak){echo lock($weak)!==null ? "L":"?";break;}}
    return $watch;
}
function words(string $label):Iterator<string,int> {
    echo "start";
    $i int=0;
    while ($i<3) {yield $i => $label; echo $i; $i++;}
    return;
}
function emptyStream():Iterator<int> {echo "empty";return;}
function failValue():int {throw new Exception("failure");}
function failing():Iterator<int> {yield 1;yield failValue();}
$label string="A\0B"; $unused=words($label); $cursor=words($label);
$label="new"; echo "[";
foreach ($cursor as $k=>$w) {echo $k,$w; break;}
echo "|";
foreach ($cursor as $k=>$w) {echo $k,$w;}
foreach ($cursor as $w) {echo "bad";}
foreach (emptyStream() as $n) {echo "bad";}
$f=failing();
try {foreach ($f as $n) {echo $n;}} catch(Exception $e){echo $e->get_message();}
foreach ($f as $n) {echo "bad";}
$w1=abandon(new Point(),false); $w2=abandon(new Point(),true);
echo lock($w1)===null && lock($w2)===null ? "closed":"leak";
$c Counter; foreach(counterValues($c) as $n){echo $n;}
foreach($c as $k=>$n){echo $k,$n;break;}
foreach($c as $k=>$n){echo $k,$n;}
$entries dynamic=["x"=>3,4=>5]; foreach(boxEntries($entries) as $k=>$n){echo $k,$n;}
$entries2 mixed=[1,2]; foreach($entries2 as $n){echo (int)$n;}
function reserved():vector<int> {$v vector<int>=[3];$v->reserve(9);return $v;}
function batches():Iterator<vector<int>> {$v=reserved();yield $v;yield reserved();echo $v[0];}
foreach(batches() as $batch){echo $batch->capacity(),$batch[0];$batch[0]=7;}
function indexed():Iterator<int,vector<int>> {yield reserved()=>2;}
foreach(indexed() as $index=>$n){echo $index->capacity(),$index[0],$n;}
return 0;
"""
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    main = work / 'main.phs'
    main.write_text(source)
    for backend, suffix, flags in [('cpp', '.cpp', []), ('llvm', '.ll', ['-O0']), ('llvm', '.ll', ['-O2'])]:
        unit, exe = work / ('main'+suffix), work / backend
        subprocess.run([php, repo/'compiler/main.php', backend, 'php', main, facts, unit], check=True)
        subprocess.run([clang, *flags, '-w', '-std=c++23', '-stdlib=libc++', '-I', repo/'runtime/generated/public',
                        unit, archive, '-o', exe], check=True)
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, b'[start0A\x00B|01A\x00B12A\x00B2empty1failureLclosed011k0k1x3451213933932', b''), result

        if backend == 'llvm' and workers:
            obj = work / 'generator.o'
            request = bytes(unit) + b'\0' + bytes(obj) + b'\0'
            worker = subprocess.run([workers[0], *flags], input=request, capture_output=True, check=True)
            assert worker.stdout.splitlines()[-1] == b'ok', worker
            subprocess.run([clang, '-stdlib=libc++', obj, archive, '-o', exe], check=True)
            native = subprocess.run([exe], capture_output=True, timeout=5)
            assert (native.returncode, native.stdout, native.stderr) == (result.returncode, result.stdout, result.stderr), native
