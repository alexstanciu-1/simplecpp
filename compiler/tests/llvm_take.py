"""PHP take splits published results without losing payload lifetime or exception identity."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, runtime = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
source = r'''
class Failed extends Exception {public int $tag=7;}

function fail(Failed $error):result<string> {return $error;}
function ticket(result<string> $text):result<int> {
    take($s,$problem,$ok)=$text;
    if(!$ok){return $problem;}
    return strlen($s);
}
function nextText(int &$i):result<string> { $i++;if($i>3){return new Exception("done");}return "ab"; }
function scan(int &$i):string {
    $out string="";
    while(take($value,$error,$ok)=nextText($i)) {
        if($i==2){continue;} $out.=$value;
    }
    return $out;
}
$f=new Failed();$r=ticket(fail($f));
take($ignored,$e,$ok)=$r;
if($ok){return 1;}
try {throw $e;} catch(Failed $same){if($same!==$f){return 2;}echo $same->tag;}
$text result<string>="abc";$r=ticket($text);
if(take($t,$err,$hit)=$r){echo $t;}
if($err){return 3;}
$i=0;echo scan($i),$i;
$existing="seed";$bad=fail($f);take($existing,$error,$ok)=$bad;echo $existing;
$left result_or_false<int>=false_sentinel;
$truth result_or_bool<int>=true_sentinel;$false result_or_bool<int>=false_sentinel;
$zero result_or_bool<int>=0;
$kept int=17;take($kept,$status)=$left;echo $kept;
take($kept,$status)=$truth;echo $kept;take($kept,$status)=$false;echo $kept;
take($kept,$status)=$zero;echo $kept,$status?"T":"F";
$second result<string>="changed";
if(take($held)=$text) {
    $alias =& $held;
    take($held,$again)=$second;
    echo $alias;
}
return 0;
'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text('{"general_api":true}')
    failure = """
function invalid(result<string> $input):result<int> {take($text,$error,$ok)=$input;return $error;}
$r result<string>="ok";$impossible=invalid($r);return 0;
"""
    for program, expected in [(source, (0, b'73abab4seed1717170Tchanged', b'')),
                              (failure, (1, b'', b'result_requires_real_error\n'))]:
        (app/'main.phs').write_text(program)
        result = subprocess.run([php, repo/'compiler/tests/llvm_entry_resident.php', app, facts, work/'main.ll', work/'main.cpp'],
                                input='build\n', text=True, capture_output=True)
        assert result.returncode == 0 and json.loads(result.stdout).get('emitted') == 1, (result.stdout, result.stderr)
        for suffix in ['.ll', '.cpp']:
            exe = work/'program'
            subprocess.run([clang, '-w', '-stdlib=libc++', '-std=c++23', '-O2', '-I', repo/'runtime/generated/public',
                            work/('main'+suffix), runtime, '-o', exe], check=True)
            run = subprocess.run([exe], capture_output=True, timeout=5)
            assert (run.returncode, run.stdout, run.stderr) == expected, run
