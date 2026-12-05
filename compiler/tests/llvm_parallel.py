"""Joined workers share admitted slices and publish results in submission order."""
from pathlib import Path
import re
import subprocess
import sys
import tempfile

php, clang, facts, archive = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
source = '''
struct Point { public int $x=3; }
function point_sum(segment<Point> $s):int {
    $s[0]->x+=2; return $s[0]->x;
}
function point_hash(hash_segment<Point,string> $s):int {
    $sum=0; foreach($s as $key=>$v){$v->x+=1;$sum+=$v->x;} return $sum;
}
function first(read_segment<int> $view):int { return $view[0]; }
function update(segment<int> $dst,read_segment<int> $src):int {
    $dst[0]=$dst[0]+first($src)+count($dst);
    return $dst[0];
}
function collect(vector<int> &$v,int $offset):vector<int> {
    return mt_join(update(segment($v,1,1),segment($v,0,1)),
                   update(segment($v,$offset,1),segment($v,0,1)));
}
function grow(vector<int> &$v):segment_range { $v[]=40; return balanced_range(count($v),4,3); }
function range_end(segment_range $r):int { return $r->offset+$r->length; }
function fill(vector<int> &$v,int $size):vector<int> {
    return parallel (workers: 3) {
        job (each: $i in 0 ..< $size, workers: 2, write: $s=segment($v,$i,1), value: $base=$i+10) {
            $s[0]=$s[0]+$base; return $s[0];
        }
    };
}
function increment(hash_segment<int,int> $view):int {
    $digits=0; foreach($view as $k => $v){$digits=$digits*10+$k; $v+=1;} return $digits;
}
$v vector<int>=[2,10,20];
if(cli_argc()>1){$bad=collect($v,1);return 1;}
$r=collect($v,2);echo $r[0],",",$r[1],":",$v[1],",",$v[2];
$r=mt_join(first(segment($v,0,1)),first(segment($v,grow($v))));
echo ":",$r[0],",",$r[1],",",range_end(balanced_range(4,4,3));
$r=fill($v,3);echo ":",$r[0],",",$r[1],",",$r[2],",",$v[2],",",count(fill($v,0));
$h hash<int,int>=[2=>10,3=>20];$r=mt_join(increment(segment($h,0,2)));echo ":",$r[0],",",$h[2],",",$h[3];
$p Point; $points vector<Point>=[$p]; $r=mt_join(point_sum(segment($points,0,1)));echo ":",$r[0],",",$points[0]->x,",",$p->x;
$map hash<Point,string>=[];$map["old"]=$p;$map["live"]=$p;$map->remove("old");
$r=mt_join(point_hash(segment($map,0,1)));echo ":",$r[0],",",$map["live"]->x;
return 0;
'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    unit = work/'main.phs'
    unit.write_text(source)
    checked = []
    for backend, suffix in [('cpp', '.cpp'), ('llvm', '.ll')]:
        generated, exe = work/('main'+suffix), work/backend
        subprocess.run([php, repo/'compiler/main.php', backend, 'php', unit, facts, generated], check=True)
        subprocess.run([clang, '-O2', '-w', '-std=c++23', '-stdlib=libc++', '-I', repo/'runtime/generated/public',
                        generated, archive, '-o', exe], check=True)
        results = []
        for args in ([], ['overlap']):
            run = subprocess.run([exe, *args], capture_output=True, timeout=5)
            results.append((run.returncode, run.stdout, run.stderr))
        checked.append(results)
    assert checked[0] == checked[1], checked
    good, bad = checked[0]
    assert good == (0, b'13,23:13,23:2,40,4:12,24,35,35,0:23,11,21:5,5,3:4,4', b''), good
    assert bad[0] != 0 and not bad[1] and b'Overlapping exclusive segments' in bad[2], bad

    # Keep the actual input alive outside the failing source call. An empty stdout alone
    # cannot distinguish rejection before dispatch from a worker mutating a borrowed slot.
    ir = generated.read_text()
    symbol = re.search(r'define ptr @(\w*' + 'collect'.encode().hex() + r')\(ptr %caller, ptr %arg0, i64 %arg1\)', ir)
    assert symbol, ir
    probe = work/'admission.cpp'
    probe.write_text('''#include "string_frame.hpp"
#include <scpp/vectors.hpp>
#include <stdexcept>
extern "C" void* SYMBOL(llvm_string_frame*, scpp::vector_int64*, int64_t);
int main() {
    llvm_string_frame frame;
    scpp::vector_int64 v;
    v.append(int64_t{2}); v.append(int64_t{10}); v.append(int64_t{20});
    for (int64_t invalid : {1, 3}) {
        try { SYMBOL(&frame, &v, invalid); return 1; }
        catch (const std::invalid_argument&) { if (invalid != 1) return 2; }
        catch (const std::out_of_range&) { if (invalid != 3) return 3; }
        if (v.at(0) != 2 || v.at(1) != 10 || v.at(2) != 20) return 4;
    }
}
'''.replace('SYMBOL', symbol[1]))
    generated.write_text(ir.replace('define i32 @main(', 'define i32 @source_main('))
    subprocess.run([clang, '-O2', '-w', '-std=c++23', '-stdlib=libc++', '-I', repo/'runtime/generated/public',
                    '-I', repo/'runtime/src/output', generated, probe, archive, '-o', exe], check=True)
    subprocess.run([exe], check=True, timeout=5)
