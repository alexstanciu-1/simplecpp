"""Sized integer slots retain their native width and enum field defaults preserve exact bytes."""
from pathlib import Path
import json
import subprocess
import sys
import tempfile

from boxed_containers_quick import FIELDS, ENTRY
from nullable_scalar_fields_native import fields, observe, main as nullable_main

php, clang, facts, archive = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
source = r'''
enum Kind:string {case Open="A\0B";case Closed="C";}
struct Counters {
    public int8 $small=-127;
    public int16 $short=-32000;
    public uint16 $count=65000;
    public int32 $signed=-2000000000;
    public uint32 $large=4000000000;
    public uint64 $wide;
    public Kind $kind=Kind::Open;
}
$a Counters;$b=$a;
$b->large++;$b->wide=stable_hash_string_u64("");$b->kind=Kind::Closed;
echo $a->small,",",$a->short,",",$a->count,",",$a->signed,",",$a->large,",",$b->large,",",$b->wide,":",enum_value($a->kind),":",enum_value($b->kind);
return 0;
'''
mutation = r'''
class Holder {public mixed $data;public function __destruct(){echo "D";}}
function rebind(Holder &$h):int { $h=new Holder();echo "R";return 6; }
$h=new Holder(); $h->data=(mixed)["team"=>[0=>2]]; $h->data["team"][0]+=rebind($h);
echo "E";return 8;
'''
removed = r'''
class Holder {public mixed $data;}
function erase(Holder $h):int { $row=$h->data["team"];$row->remove(0);$h->data["team"]=$row;echo "R";return 6; }
$h=new Holder();$h->data=(mixed)["team"=>[0=>2]];
try {$h->data["team"][0]+=erase($h);} finally { $row=$h->data["team"];echo count($row); }return 0;
'''
kind_checks = r'''
function vectorOnce(int &$calls):vector<int> {$calls+=1;return [];}
function integerOnce(int &$calls):int {$calls+=1;return 0;}
function boxedOnce(int &$calls):mixed {$calls+=1;return false;}
$calls=0;
$x mixed=[null, false, 0, 0.0, "0", []];
if(!is_null($x[0]) || !is_bool($x[1]) || !is_int($x[2]) || !is_float($x[3]) || !is_string($x[4]) || !is_array($x[5])){return 1;}
$d dynamic="0";if(is_int($d)||is_bool($d)||!is_string($d)){return 2;}
$fixed fixed_array<byte,2>=[1,2];if(!is_array($fixed)||is_null($fixed)){return 3;}
if(!is_array(vectorOnce($calls))||is_bool(integerOnce($calls))||!is_bool(boxedOnce($calls))){return 4;}
echo $calls;return 0;
'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    project = work/'app'
    project.mkdir()
    (project/'module.json').write_text('{"general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}')
    unit = project/'main.phs'
    expected = b'-127,-32000,65000,-2000000000,4000000000,4000000001,14695981039346656037:A\0B:C'
    for program, status, output, error in [
        (source, 0, expected, b''),
        (FIELDS + ENTRY, 8, b'7:10:110:2000', b''),
        (fields + observe + nullable_main, 8, b'7;2.5;T;N;N;N;0;0;F;N;N;N;', b''),
        (mutation, 8, b'RDED', b''),
        (kind_checks, 0, b'3', b''),
        (removed, 1, b'R0', b'boxed_missing_key\n'),
    ]:
        unit.write_text(program)
        result = subprocess.run([php, repo/'compiler/tests/llvm_entry_resident.php', project, facts, work/'main.ll', work/'main.cpp'],
                                input='build\n', text=True, capture_output=True, check=True)
        assert json.loads(result.stdout).get('emitted') == 1, result.stdout
        for backend, suffix in [('cpp', '.cpp'), ('llvm', '.ll')]:
            generated, exe = work/('main'+suffix), work/backend
            subprocess.run([clang, '-O2', '-w', '-std=c++23', '-stdlib=libc++', '-I', repo/'runtime/generated/public',
                            generated, archive, '-o', exe], check=True)
            run = subprocess.run([exe], capture_output=True, timeout=5)
            assert (run.returncode, run.stdout, run.stderr) == (status, output, error), run
