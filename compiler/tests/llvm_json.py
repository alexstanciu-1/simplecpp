"""Cross-unit JSON decoding, checked failures and scalar/boxed encoding in the optional module."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, library, runtime = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text(json.dumps({'general_api': True, 'dependencies': {'runtime': {'modules': ['json']}}}))
    (app/'value.phs').write_text('function canonical(string $input):string {'
                                 '$value mixed=json_decode_mixed($input); return (string)json_encode($value);}'
                                 'function make_reader():json_pull_reader {return json_pull_reader_create();}'
                                 'function token(json_pull_reader $r):string {return (string)$r->read_number();}')
    (app/'record.phs').write_text('data class Node { public string $label; public ?Node $next=null; }'
                                  'data struct Pair {public Node $left; public Node $right;}'
                                  'function render(Pair $p):string {return json_encode($p);}')
    (app/'main.phs').write_text(r'''
echo canonical('{"x":[1,2],"s":"A\u0000B"}');
$r=json_decode("false"); $v dynamic=$r; echo (string)json_encode($v);
$n=json_decode_mixed("null"); echo isset($n) ? "present":"?";
$bad=json_decode("{"); echo isset($bad) ? "?":"invalid";
$x ?int=null; echo (string)json_encode($x); $x=0; echo (string)json_encode($x);
echo (string)json_encode(4), (string)json_encode(true), (string)json_encode("X\0Y");
$reader=make_reader(); $alias=$reader;
$ok bool=$reader->start("[1e9999,false]","invoice.json",8); $ok=$alias->begin_array();
$ok=$reader->next_element(); echo token($alias); $ok=$alias->next_element();
$f bool=$reader->read_boolean(); echo $f ? "?":"F"; $done bool=$alias->next_element();
$ok=$reader->finish_document(); echo $ok && !$done ? "done":"?";
$reject=make_reader(); $ok=$reject->start("[]","",1); echo isset($reject->reject("schema")) ? "?":"rejected";
$error ?json_parse_error=null;
$doc json_document=json_document_parse('{"items":[1e0,"A\u0000B"]}',$error);
$root json_node=json_document_root($doc); $items json_node=json_node_member($root,"items");
$first json_node=json_node_at($items,0); echo (string)json_node_number($first);
$last json_node=json_node_at($items,1); echo (string)json_node_string($last);
$invalid=json_document_parse('{"k":0,"k":1}',$error);
if(isset($invalid) || !isset($error)){return 4;}
$info json_parse_error=$error; echo $info->category,$error->byte_offset;
$node Node={label:"N\0L"};$p Pair={left:$node,right:$node};echo render($p);
$node->next=$node;$cycle=json_encode($node);$node->next=null;if(isset($cycle)){return 5;}
$empty ?Node=null;echo (string)json_encode($empty);
return 0;
''')
    cli = [php, repo/'compiler/main.php', 'llvm', 'project', app, facts, work/'ir']
    report = json.loads(subprocess.check_output(cli))
    exe = work/'program'
    subprocess.run([clang, '-w', '-stdlib=libc++', *report['modules'].values(), library, runtime, '-o', exe], check=True)
    run = subprocess.run([exe], capture_output=True)
    assert (run.returncode, run.stdout, run.stderr) == (0, br'{"x":[1,2],"s":"A\u0000B"}falsepresentinvalidnull04true"X\u0000Y"1e9999Fdonerejected1e0' + b'A\0Bduplicate_key7' +
        br'{"left":{"label":"N\u0000L","next":null},"right":{"label":"N\u0000L","next":null}}null', b''), run
