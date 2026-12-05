"""Cross-file shared replacement, weak expiration and explicit unique transfer."""
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

if '--llvm' in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = """
function observe(shared<int> $amount):weak<int> {return weak($amount);}
function replace(shared<int> &$amount):void {$amount=make_shared(4);}
function tracked(weak<int> &$w):shared<int> {$v shared<int>=make_shared(7);$w=weak($v);return $v;}
function inspectCleared(shared<int> $v,weak<int> &$w):int {$v=null;$s shared<int>=lock($w);return isset($s) ? 1:0;}
function dropSource(shared<int> &$v):int {$v=null;return 8;}
function inspectLock(shared<int> $v,int $i,weak<int> &$w):int {$v=null;$s shared<int>=lock($w);return isset($s) ? 1:0;}
function consume(unique<int> $amount):int {return $amount->get();}
"""
main = """
$amount shared<int>=make_shared(7);$copy shared<int>=$amount;$watch weak<int>=observe($amount);
replace($amount);$copy->set(9);$selected shared<int>=lock($watch);
echo $selected->get(),$amount->get();$selected=null;$copy=null;
$gone shared<int>=lock($watch);echo isset($gone) ? 1 : 0;
$only unique<int>=make_unique(8);echo consume(move($only)),isset($only) ? 1 : 0,"|";
$w weak<int>;echo inspectCleared(tracked($w),$w),"|";$original shared<int>=tracked($w);
echo inspectCleared($original,$w),"|",inspectLock(lock($w),dropSource($original),$w),"|";
$f function<int(shared<int>,weak<int>&)>=inspectCleared(...);echo $f(tracked($w),$w);return 8;
"""
with TemporaryDirectory() as work:
    checks = {'rebuilt': {1: ['api'], 3: []}} if '--llvm' in sys.argv else {}
    # Rebuilding the repaired C++ source repeats the second executable (3.3–4.4 s for
    # the complete run on dev002). LLVM checks the repair and its zero-object outcome.
    edits = [(None,None,b'94080|0|1|0|0'), ('api', api.replace('make_shared(4)', 'make_shared(6)'), b'96080|0|1|0|0'),
             ('main', 'struct Ticket {public shared<int> $amount;}return 8;', 'Unsupported instance field type')]
    if '--llvm' in sys.argv or '--full' in sys.argv:
        edits.append(('main', main, b'96080|0|1|0|0'))
    revisions(Path(work), 'php', dict(main=main, api=api), edits, **checks)
