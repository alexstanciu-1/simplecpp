"""Owned snapshots, read-only aliases and signature recovery for named PHP packs."""
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

if "--llvm" in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions


provider = '''
function bump(int &$n):int {$n=$n+1;echo "B";return $n;}
function first(const vector<int> &$xs):int {return $xs[0];}
function collect(int &$n,int &...$xs):vector<int> {
    $n=9;$alias =& $xs;$copy=$alias;$copy[]=7;
    echo first($alias),count($alias);return $copy;
}
class Probe {
    public static function text(string &...$xs):string {return $xs[0];}
    public function flags(bool &...$xs):int {
        $total=0;foreach ($xs as $x) {if ($x) {$total=$total+1;}}return $total;
    }
}
function decimals(float &...$xs):float {return $xs[0];}
'''
entry = '''
$n=3;$copy=collect($n,$n,bump($n));echo ":",$n,":",$copy[0],$copy[1],$copy[2];
$p=new Probe();echo ":",$p->flags(),$p->flags(false,true),Probe::text("X");
if (decimals(1.5) === 1.5) {return 8;}return 1;
'''
adapter = 'function adapt(callback<int,bool...> $cb):int {$xs vector<bool> = [false,true];return $cb(true)+$cb(...$xs);}'
mutable = 'function flags(bool ...$xs):int {return count($xs);}'
readonly = mutable.replace('bool ...', 'bool &...')
static_target = 'class Flags {public static function size(bool &...$xs):int {return count($xs);}}'
use = adapter + '''
$op function<int(bool...)> = Flags::size(...);$xs vector<bool> = [true,false];
echo adapt(flags(...)),adapt(Flags::size(...)),$op(true),$op(...$xs);return 8;
'''
adapt_trace = b'3312'

unpack_provider = '''
function inspect(vector<int> &$source,int &...$snapshot):int {
    clean($source);return $snapshot[0]+count($snapshot);
}
class Reader {
    public static function size(int $base,int &...$xs):int {return $base+count($xs);}
    public function sizeOf(int &...$xs):int {return count($xs);}
}
'''
unpack_entry = '''
function prefix():int {echo "P";return 3;}
function items():vector<int> {echo "V";$xs vector<int> = [8];return $xs;}
$xs vector<int> = [7,9];echo inspect($xs,...$xs),":",count($xs),":";
echo Reader::size(base:prefix(),...items()),":";
$r=new Reader();echo $r->sizeOf(...$xs);return 8;
'''
unpack_trace = b'9:0:PV4:0'

with TemporaryDirectory(prefix='scpp-readonly-unpack-') as directory:
    revisions(Path(directory), 'php', dict(main=unpack_entry, provider=unpack_provider), [
        (None, None, unpack_trace),
        ('provider', unpack_provider.replace('sizeOf(int &...', 'sizeOf(float &...'), 'Unpacked argument requires vector<float64>'),
        ('provider', unpack_provider, unpack_trace),
    ])

with TemporaryDirectory(prefix='scpp-readonly-variadic-') as directory:
    revisions(Path(directory), 'php', dict(main=entry, provider=provider), [
        (None, None, b'B32:9:347:01X'),
        ('provider', provider + mutable + static_target, b'B32:9:347:01X'),
        ('main', use, adapt_trace),
        ('provider', provider + readonly + static_target, adapt_trace),
        ('provider', provider + readonly.replace('bool &...', 'int &...') + static_target, 'Callback target signature mismatch'),
        ('provider', provider + mutable + static_target, adapt_trace),
        ('child', 'class More extends Probe {public static function text(string &...$xs):string {return $xs[0];}}', adapt_trace),
        ('provider', provider.replace('string &...', 'string ...') + mutable + static_target, 'Static redeclaration signature must match exactly'),
        ('provider', provider + mutable + static_target, adapt_trace),
    ])

records = '''
struct Point {public int $x=3;}
class Counter {public int $n=5;}
struct Batch {
    public int $size=0;
    public function __construct(Point &...$xs) {$this->size=count($xs);}
}
function points(Point &...$xs):int {
    $copy=$xs[0];$copy->x=8;$original=$xs[0];return $copy->x*10+$original->x;
}
function counters(Counter &...$xs):void {$handle=$xs[0];$handle->n=9;}
'''
record_entry = '''
$p Point;$c=new Counter();echo points($p),":",$p->x,":";
$owners vector<Counter> = [$c];counters(...$owners);echo $c->n;
$batch Batch($p);$size function<int(Point...)> = fn(&...$xs)=>count($xs);
echo ":",$batch->size,":",$size($p,$p);
return 8;
'''
record_trace = b'83:3:9:1:2'
with TemporaryDirectory(prefix='scpp-readonly-pack-elements-') as directory:
    revisions(Path(directory), 'php', dict(main=record_entry, provider=records), [
        (None, None, record_trace),
        ('provider', records.replace('$copy->x=8;', '$xs[0]=$copy;'), 'read-only variadic pack'),
        ('provider', records.replace('$handle->n=9;', '$xs[0]=new Counter();'), 'read-only variadic pack'),
        ('provider', records.replace('Point &...', 'byte &...'), 'Unavailable runtime specialization'),
        ('provider', records.replace('Point &...', 'byte ...'), 'Unavailable runtime specialization'),
        ('provider', records, record_trace),
    ])
