"""Compare the published PCRE2 entry points, including write-back, graphemes and binary strings."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, regex, pcre, runtime = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
source = r'''
$end int=17;$begin int=regex_find_span("/B/","A\0B",0,$end);echo $begin,",",$end,";";
$begin=regex_find_span("/z/","A\0B",0,$end);echo $begin,",",$end,";";
$match bool=regex_test("/b$/i","A\0B");echo $match?"Y":"N";
$invalid=regex_test("/[/","abc");echo isset($invalid)?"?":"F";
echo string_grapheme_count("A🇷🇴B"),string_grapheme_slice("A🇷🇴B",1,1);
$numbers vector<string>=[];$n int=preg_match("/(A.)(B)/s","A\0B",$numbers);echo $n,":",$numbers[1],$numbers[2];
$miss=preg_match("/[/","",$numbers);echo isset($miss)?"?":"F",count($numbers);
$named hash<string,string>=[];$n=preg_match("/(?<letter>a)/","a",$named);echo $named["letter"];
$rows vector<vector<string>>=[];$n=preg_match_all("/(.)/","xy",$rows,PREG_SET_ORDER);echo $n,$rows[1][1];
$parts vector<string>=preg_split("/,+/","a,,b,c");echo $parts[0],$parts[2];
$count int=99;$out string=preg_replace("/a/","x","aaa",2,$count);echo $out,$count;
echo preg_quote("a+b");
struct Capture {public regex_offset_capture $cell;}
function keep(regex_offset_capture $cell): regex_offset_capture { return $cell; }
$spans vector<regex_offset_capture>=preg_split_offsets("/,/","ab,cd");$saved Capture;$saved->cell=keep($spans[1]);echo $saved->cell->text,$saved->cell->byte_offset;
$m mixed=[];$n=preg_match("/(?<token>b)/","aab",$m,PREG_OFFSET_CAPTURE);
$token=$m["token"];echo (string)$token[0],(int)$token[1];$mark string="!";$format function<string(vector<string>)>=fn($row)=>$row[0].$mark;
$out=regex_replace_callback("/a/",$format,"aa",1);echo $out;
$identity function<string(mixed)>=fn($row)=>(string)$row[0];
$count=1;$out=preg_replace_callback("/./",$identity,"a\0b",$count,$count);echo $out,$count;
$failure=preg_replace_callback("/[/",$identity,"z",-1,$count);echo isset($failure)?"Y":"F",$count;
$offset function<string(vector<regex_offset_capture>)>=fn($r)=>$r[0]->text."!";
$items vector<string>=["aa","ba"];$changed vector<string>=preg_replace_callback(["/a/"],$offset,$items,-1,$count,PREG_OFFSET_CAPTURE);
echo $changed[0],$changed[1],$count;
$stop function<string(mixed)>=function(mixed $row):string {
    if ((string)$row[0]==="b") { throw new Exception("stop"); } return (string)$row[0];
};
$count=99;try { preg_replace_callback("/./",$stop,"ab",-1,$count); }
catch(Exception $e) { echo $e->get_message(),$count; }
$rules hash<function<string(vector<string>)>,string>=["/a/"=>$format,"/!/"=>fn($row)=>"b"];
$out=regex_replace_callback_array($rules,"aa",1);echo $out;
$table hash<function<string(mixed)>,string>=["/a/"=>fn($r)=>"b","/b/"=>$identity];
$out=preg_replace_callback_array($table,"a",-1,$count);echo $out,$count;
$table["/b/"]=$stop;$count=99;try { preg_replace_callback_array($table,"a",-1,$count); }
catch(Exception $e) { echo $e->get_message(),$count; }
$table->remove("/b/");$table["/[/"]=$identity;
$bad=preg_replace_callback_array($table,"a",-1,$count);echo isset($bad)?"Y":"F",$count;
$patterns hash<string,string>=["z"=>"/a/","y"=>"/b/"];$replacements vector<string>=["b","!"];
$out=preg_replace($patterns,$replacements,"abba",-1,$count);echo $out,$count;
$inputs vector<string>=["a","q"];$kept hash<string,int>=preg_filter(["/a/","/x/"],["x","a"],$inputs,-1,$count);echo $kept[0],count($kept),$count;
$empty hash<function<string(vector<regex_offset_capture>)>,string>=[];$count=37;
if (cli_argc()>1) {
    try { preg_replace_callback_array($empty,"abc",-1,$count,0); }
    finally { echo $count; }
}
$out=preg_replace_callback_array($empty,"abc",-1,$count,PREG_OFFSET_CAPTURE);echo $out,$count;
return 0;
'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    (work/'module.json').write_text('{"general_api":true,"dependencies":{"runtime":{"modules":["regex"]}}}')
    (work/'main.phs').write_text(source)
    result = subprocess.run([php, repo/'compiler/tests/llvm_entry_resident.php', work, facts, work/'main.ll', work/'main.cpp'],
                            input='build\n', text=True, capture_output=True)
    assert result.returncode == 0 and json.loads(result.stdout).get('emitted') == 1, (result.stdout, result.stderr)
    expected = b'2,3;-1,3;YF3' + '🇷🇴'.encode() + b'1:A\x00BF0a2yacxxa2a\\+bcd3b2a!aa\x00b1F0a!a!ba!3stop2abab2stop99F99!!!!6a12abc0'
    for suffix in ['.cpp', '.ll']:
        exe = work/'program'
        subprocess.run([clang, '-w', '-stdlib=libc++', '-std=c++23', '-O2', '-I', repo/'runtime/generated/public',
                        work/('main'+suffix), regex, pcre, runtime, '-o', exe], check=True)
        run = subprocess.run([exe], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), (suffix, run)

        failed = subprocess.run([exe, 'invalid-flags'], capture_output=True, timeout=5)
        assert failed.returncode == 1 and failed.stdout == expected[:-4] + b'37', (suffix, failed)
        assert b'capture flags do not match callback row' in failed.stderr, (suffix, failed)
