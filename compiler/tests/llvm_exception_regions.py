"""Differential checks for exact output and lifetime at protected exits."""
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
source = r'''
function saved(string &$input): string {
    try { try { return $input; } finally { $input = "changed"; echo "i"; } }
    finally { echo "o"; }
}
function bump(int &$value): void { $value += 3; }
function once(): int { try { return 7; } finally { echo "F"; } }
$input = "A\0B";
echo saved($input), $input, once();
for ($i=0; $i<5; $i++) {
    try {
        if ($i === 0) { continue; }
        if ($i === 2) { break; }
        echo $i;
    } finally { echo "f"; }
}
try {
    try { throw Exception::make("first"); }
    catch (Exception $inside) { $inside = Exception::make("rebound"); throw; }
    finally { echo "z"; }
} catch (Exception $outer) { echo $outer->get_message(); }
try {
    try { throw Exception::make("hidden"); } finally { throw Exception::make("last"); }
} catch (Exception $selected) { echo $selected->get_message(); }
$items vector<int> = [2,3];
foreach ($items as $k => &$item) { $k = 9; bump($item); }
echo $items[0], $items[1];
$h hash<int,string> = ["x"=>2, "y"=>3];
foreach ($h as $label => &$entry) { $label = "fake"; $entry += 3; if ($entry === 6) { break; } }
echo $h["x"], $h["y"];
return 0;
''' 
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    main = work / 'main.phs'
    for program, expected in (
        ('''class Failure extends Exception { public int $code=4; }
class Child extends Failure {}
class Other extends Exception {}
function widen(Failure $source): Exception {return $source;}
$a=new Child(); $observer=weak($a); $root=widen($a); $line=$root->get_line();
try {try {throw $root;} catch(Other $other) {echo "wrong";} finally {echo "F";}}
catch(Failure $caught) {$caught->code=7; echo $caught->get_message(),$caught->get_line();}
echo $a->code, $line; return 0;''', (0, b'FException575', b'')),
        ('''class Fail extends Exception {public int $mark=7;}
class Box {public Exception $error;}
function hold(Fail $f,Box $box):void {$box->error=$f;}
$f ?Fail=new Fail(); $watch=weak($f); $box=new Box(); hold($f,$box); $f=null;
try {try {throw $box->error;} catch(Fail $hit) {
    $hit->mark=9; $hit=new Fail(); throw;
}} catch(Exception $root) {try {throw $root;} catch(Fail $same) {echo $same->mark;}}
echo lock($watch)!==null ? "L":"?"; $box=new Box(); echo lock($watch)===null ? "E":"?";
return 0;''', (0, b'9LE', b'')),
        (source, (0, b'ioA\0BchangedF7f1ffzfirstlast5656', b'')),
        ('try { echo "X"; $z=0; echo 1/$z; } catch(Exception $e) {echo "wrong";} finally {echo "F";} return 0;',
         (1, b'XF', b'division_by_zero\n')),
    ):
        main.write_text(program)
        for backend, suffix in (('llvm', '.ll'), ('cpp', '.cpp')):
            unit, exe = work / ('entry' + suffix), work / backend
            subprocess.run([php, repo / 'compiler/main.php', backend, 'php', main, facts, unit], check=True)
            subprocess.run([clang, '-w', '-std=c++23', '-stdlib=libc++', '-I', repo / 'runtime/generated/public',
                            unit, archive, '-o', exe], check=True)
            run = subprocess.run([exe], capture_output=True, timeout=5)
            assert (run.returncode, run.stdout, run.stderr) == expected, (backend, run)
