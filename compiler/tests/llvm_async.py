"""Cooperative child tasks preserve values, skip lazy operands and propagate failures."""
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive, *workers = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
source = r'''
struct Stay {public int $n=1;public string $label="A";}
struct Ticket {public int $count=3;}
async function remember(Stay $s,shared<Ticket> $t):Stay {
    await async_sleep_ms(1); $s->n+=$t->count; $s->label.="B"; return $s;
}
async function numbers():vector<int> {
    $values vector<int>=[7]; $values->reserve(9); await async_sleep_ms(1); return $values;
}
async function relay_numbers():vector<int> {return await numbers();}
struct Batch {public vector<int> $values;}
async function borrowed_numbers(shared<Batch> $batch):vector<int> {
    await async_sleep_ms(1); return $batch->values;
}
async function leaf(string $text):string {await async_sleep_ms(1); echo "L"; return $text."!";}
async function bad():int {await async_sleep_ms(0);throw new Exception("failure");}
async function tree(int $depth):int {if($depth===0){return 1;} return 1+await tree($depth-1);}
async function publish():void {echo "S";await async_sleep_ms(1);echo "E";}
async function parent():string {
    $text string="A\0B"; if(false && await bad()>0){echo "bad";}
    $out string=await leaf($text); await publish(); return $out;
}
async function trapped():string {
    try {
        try {await bad();} catch(Exception $e){await async_sleep_ms(1); echo "C"; $e=new Exception("other");throw;}
        finally {await publish();}
    } catch(Exception $e){ $message=$e->get_message(); return await leaf($message); }
    finally {await async_sleep_ms(1);echo "F";}
    return "bad";
}
async function replaced():int {try {return 19;} finally {await bad();}}
async function transfer():int {
    $sum=0; for($i int=0;$i<4;$i++){
        try {await async_sleep_ms(0);if($i===1){continue;} if($i===3){break;} $sum+=$i;}
        finally {await async_sleep_ms(1);echo $i;}
    }
    return $sum;
}
echo await parent(),async_wait(tree(2048));
try {echo await bad();} catch(Exception $e){echo $e->get_message();}
echo await trapped();
try {echo await replaced();} catch(Exception $e){echo $e->get_message();}
echo await transfer();
$s Stay; $t=new Ticket(); $copy=await remember($s,$t); echo $s->label,$s->n,$copy->label,$copy->n;
$first=await numbers(); $first[0]=8; $second=async_wait(numbers());
echo "|",$first->capacity(),$first[0],$second->capacity(),$second[0];
$second=await relay_numbers(); $batch=new Batch(); $batch->values=$second; $batch->values->reserve(12); $borrowed=await borrowed_numbers($batch); $borrowed[0]=6;
echo "|",$borrowed->capacity(),$borrowed[0],$second->capacity(),$batch->values->capacity(),$batch->values[0];
return 0;
'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    unit = work/'main.phs'
    unit.write_text(source)
    for backend, suffix in [('cpp', '.cpp'), ('llvm', '.ll')]:
        generated, exe = work/('main'+suffix), work/backend
        subprocess.run([php, repo/'compiler/main.php', backend, 'php', unit, facts, generated], check=True)
        for level in (['-O0', '-O2'] if backend == 'llvm' else ['-O0']):
            subprocess.run([clang, level, '-w', '-std=c++23', '-stdlib=libc++', '-I', repo/'runtime/generated/public',
                            generated, archive, '-o', exe], check=True)
            run = subprocess.run([exe], capture_output=True, timeout=5)
            assert (run.returncode, run.stdout, run.stderr) == (0, b'LSEA\0B!2049failureCSELFfailure!failure01232A1AB4|9897|169127', b''), run

            if backend == 'llvm' and workers:
                obj = work/'async.o'
                native = subprocess.run([workers[0], level], input=bytes(generated)+b'\0'+bytes(obj)+b'\0',
                                        capture_output=True, check=True)
                assert native.stdout.splitlines()[-1] == b'ok', native
                subprocess.run([clang, '-stdlib=libc++', obj, archive, '-o', exe], check=True)
                checked = subprocess.run([exe], capture_output=True, timeout=5)
                assert (checked.returncode, checked.stdout, checked.stderr) == (run.returncode, run.stdout, run.stderr), checked
