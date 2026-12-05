"""Flat destructuring through prepared index reads and ordered local writes."""
import hashlib
import json
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import guard, revisions
else:
    from collection_goal_native import guard, revisions

helper = 'function pair(int &$calls):vector<int> {$calls+=1;return [11,22,33];}'
source = """
class Row {public vector<int> $values;}
function digits(vector<int> $values):Iterator<int> {
    [$first,$last]=$values; yield $first; yield $last;
}
function frame():int { $v fixed_array<byte,65536>; [$x,$y]=$v; return (int)$x+(int)$y; }
function stable(vector<int> &$input):int {
    $x=0; [$x,$y]=$input; return $x+$y;
}
function aliased(mixed &$src,mixed &$out):int {
    [$out,$tail]=$src; return (int)$tail;
}
if(frame()!==0){return 12;}
$row=new Row();$row->values=[2,3];[$left,$right]=$row->values;if($left+$right!==5){return 13;}
$n=0; [$x,$y]=pair($n);
if ($n!==1 || $x!==11 || $y!==22) {return 1;}
$v vector<int>=[4,6]; if(stable($v)!==10){return 2;}
$h hash<int,string>=["b"=>2,"a"=>0];
["a"=>$x,'b'=>$z,"b"=>$z,]=$h;
if($x!==0 || $z!==2){return 3;}
$numbers hash<string,int>=[1=>"one",0=>"zero",-2=>"neg"];
$zero="";[$zero,$one]=$numbers; [-2=>$neg]=$numbers;
if($zero!=="zero" || $one!=="one" || $neg!=="neg"){return 4;}
$m mixed=[7,8]; if(aliased($m,$m)!==8 || (int)$m!==7){return 5;}
$m=[3,4];[$m,$tail]=$m;if((int)$m!==3 || (int)$tail!==4){return 10;}
[$a,$b]=[1,2];if((int)$a!==1 || (int)$b!==2){return 11;}
$d dynamic=["a"=>false]; ["missing"=>$miss,"a"=>$hit]=$d;
if($miss!==null || (bool)$hit){return 6;}
if(true){[$x,$inner]=$v;} [$x,$x]=$v;
if($x!==6){return 7;}
$sum=0;foreach(digits($v) as $digit){$sum+=$digit;}if($sum!==10){return 9;}
return 8;
"""
with TemporaryDirectory(prefix='php-destructure-') as tmp:
    root = Path(tmp)
    edits = [(None, None, b'')]
    if '--quick' not in sys.argv:
        edits += [
            ('helper', None, 'Unknown function'),
            ('helper', helper, b''),
            ('main', source.replace('[$x,$y]=$input', '["s"=>$x]=$input'), 'index'),
            ('main', source.replace('[$x,$y]=$input', '[$x,"k"=>$y]=$input'), 'Cannot mix'),
            ('main', source.replace('[$x,$y]=$input', '[$x,$y]="abc"'), 'requires an indexed collection'),
            ('main', source.replace('return 8;', 'echo $inner; return 8;'), 'Unknown or not-yet-initialized'),
            ('main', source, b''),
        ]
    revisions(root, 'php', {'main': source, 'helper': helper}, edits)
    if '--quick' not in sys.argv:
        cleanup = root / 'cleanup'
        cleanup.mkdir()
        owned = """
class Tracked {
    public int $id;
    public function __destruct(){echo "D",$this->id;}
}
function pair():vector<Tracked> {
    $a=new Tracked();$a->id=1;
    $b=new Tracked();$b->id=2;
    return [$a,$b];
}
[$first]=pair(); echo "A",$first->id;
return 8;
"""
        short = owned.replace('[$first]=pair(); echo "A",$first->id;', """
$first=new Tracked();$first->id=9;
try {[$first,$second,$third]=pair();} finally {echo "F",$first->id;}
""")
        revisions(cleanup, 'php', {'main': owned}, [(None, None, b'D2A1D1')])
        guard(root, 'php', 'owner-short', short, 'sequence_index_out_of_range', expected_stdout=b'D9D2F1D1')

    if llvm:
        field = root / 'field'
        field.mkdir()
        reader = 'function sum(Row &$row):int {[$x,$y]=$row->values; return $x+$y;}'
        sources = {'reader': reader, 'model': 'class Row {public vector<int> $values;}',
                   'main': '$row=new Row(); $row->values=[2,3]; echo sum($row); return 8;'}
        revisions(field, 'php', sources, [(None, None, b'5'), ('reader', reader.replace('$x+$y', '$x*$y'), b'6')],
                  rebuilt={1: ['reader']})
        ir_dir = field / 'php-ir'
        units = json.loads((ir_dir / 'llvm-state.json').read_bytes())['state']['ir']
        [reader_key] = [key for key in units if Path(key).stem == 'reader']
        body = (ir_dir / (hashlib.sha256(reader_key.encode()).hexdigest() + '.ll')).read_text()
        assert 'call ptr @scpp_llvm_copy_vector' not in body and 'call void @scpp_llvm_release_slot' not in body, body

    if not llvm:
        cpp = '\n'.join(p.read_text() for p in (root/'php-out').rglob('*.cpp'))
        assert re.search(r'const auto& (\w+) = var_input_\d+;\s+var_x_\d+ = \(\1\).at\(0L\);\s+\[\[maybe_unused\]\] scpp::int64 var_y_\d+ = \(\1\).at\(1L\);', cpp), cpp
        assert re.search(r'const auto& \w+ = var_numbers_\d+;', cpp)
        assert re.search(r'const auto& \w+ = \(var_row_\d+\)->values;', cpp)
        assert len(re.findall(r'pair_\(var_n_\d+\)', cpp)) == 1
    if '--quick' not in sys.argv:
        for label, setup, error in [
            ('short', '$v vector<int>=[11];', 'sequence_index_out_of_range'),
            ('conversion', '$v mixed=[11,"bad"];', 'boxed_scalar_kind'),
        ]:
            guard(root, 'php', label, setup + '''
$x=90;$y=80;
try {[$x,$y]=$v;} finally {echo $x,":",$y;}
return 8;''', error, expected_stdout=b'11:80')
