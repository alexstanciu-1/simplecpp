"""A nominal JSON result owns its record, preserves errors, and pins a previously evaluated member."""
from pathlib import Path
import json
import subprocess
import sys
import tempfile

php, clang, facts, library, runtime = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
source = r'''
data struct Packet { public vector<int> $data;public int $version=1;public function bump(int $v):int {$this->version+=$v;return $this->version;} }
data struct Label { public readonly string $text; }
data struct Batch {public vector<Packet> $packets;}
data class Envelope {public Packet $packet; public Label $label;}
function readPacket(string $text):result<Packet> {return json_decode_as($text,Packet::class);}
function forwardPacket(result<Packet> $input):result<Packet> {
    take($payload,$err,$ok)=$input;
    if(!$ok){return $err;} return $payload;
}
function replacePacket(result<Packet> &$r):int {$r=readPacket('{"data":[],"version":70}');return 4;}
$p=readPacket('{"data":[2,7]}');
$q=$p;
$p->version=8;echo $q->version,",",$p->version,",";
if($q!==true){return 1;}
echo $p->bump(replacePacket($p)),",",$p->version,";";
$p->version+=replacePacket($p);echo $p->version,",";$p->version=replacePacket($p);echo $p->version,";";
$v Packet=readPacket('{"version":3,"data":[9,-2]}');echo $v->version,",",$v->data[1],";";
$e Envelope=json_decode_as('{"label":{"text":"A\u0000B"},"packet":{"data":[37]}}',Envelope::class);
echo $e->label->text,",",$e->packet->data[0],";";
$batch Batch=json_decode_as('{"packets":[{"version":6},{"data":[2]}]}',Batch::class);echo $batch->packets[0]->version,",",$batch->packets[1]->data[0],";";
$cursor=json_pull_reader_create();$ok bool=$cursor->start('{"data":[5],"version":2}',"",8);
$direct Packet=Packet::decode($cursor);echo $direct->data[0],",",$direct->version,";";
foreach (['{"data":[1,false]}','{} junk','{"version":2,"version":3}','{"unknown":5}'] as $bad) {
    $r=readPacket($bad);echo isset($r)?"bad":"F";
}
$errResult=forwardPacket(readPacket('{"unknown":5}'));take($ignored,$exc,$ok)=$errResult;
if($ok || !$exc){return 6;}
$goodResult=forwardPacket(readPacket('{"version":27}'));
if(take($ticket,$err,$ok)=$goodResult){echo $ticket->version;}
$missing=json_decode_as('{"packet":{},"label":{}}',Envelope::class);echo isset($missing)?"bad":"F";return 0;
'''
# Detect truncation or duplicate-handling mistakes across the first 64 fields.
wide = 'data struct Wide {' + ''.join(f'public int $f{i}=0;' for i in range(65)) + '}'
source = wide + source.replace('return 0;', r'''
$wide Wide=json_decode_as('{"f64":8,"f0":9,"f63":7}',Wide::class);
echo ":",$wide->f0,$wide->f63,$wide->f64;
$twice=json_decode_as('{"f64":8,"f64":7}',Wide::class);echo isset($twice)?"bad":"F";
{ $failed=json_decode_as('{"x":5} trailing',Tracked::class);echo isset($failed)?"bad":"F"; }
{ $good=json_decode_as('{"x":5}',Tracked::class);echo isset($good)?"T":"bad"; }echo "!";
return 0;''')
source = 'data class Tracked {public int $x;public function __destruct(){echo "D";}}' + source
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    (work/'module.json').write_text('{"general_api":true,"dependencies":{"runtime":{"modules":["json"]}}}')
    (work/'main.phs').write_text(source)
    result = subprocess.run([php, repo/'compiler/tests/llvm_entry_resident.php', work, facts, work/'main.ll', work/'main.cpp'],
                            input='build\n', text=True, capture_output=True)
    assert result.returncode == 0 and json.loads(result.stdout).get('emitted') == 1, (result.stdout, result.stderr)
    for suffix in ['.ll', '.cpp']:
        exe = work/'program'
        subprocess.run([clang, '-w', '-stdlib=libc++', '-std=c++23', '-O2', '-I', repo/'runtime/generated/public',
                        work/('main'+suffix), library, runtime, '-o', exe], check=True)
        run = subprocess.run([exe], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, b'1,8,12,70;70,4;3,-2;A\0B,37;6,2;5,2;FFFF27F:978FFTD!', b''), run
