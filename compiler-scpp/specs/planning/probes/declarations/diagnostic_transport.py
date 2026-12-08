"""Native proof of the shared failure map, message dispatch and typed rethrow."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

sys.path.insert(0, str(Path(__file__).resolve().parents[5] / 'compiler/tests'))
from collection_goal_native import revisions

source = """
abstract class CompilerDiagnostic extends Exception {
    abstract public function diagnostic_text():string;
}
class SourceFailure extends CompilerDiagnostic {
    public int $offset=9;
    public override function diagnostic_text():string {return "single";}
}
class GroupFailure extends CompilerDiagnostic {
    public vector<SourceFailure> $items=[];
    public override function diagnostic_text():string {return "group";}
}
function replay(hash<CompilerDiagnostic,string> &$failed,string $key):void {throw $failed[$key];}
$leaf=new SourceFailure();
$group=new GroupFailure();$group->items[]=$leaf;
$failed hash<CompilerDiagnostic,string> = [];
$failed["one"]=$leaf;$failed["many"]=$group;
try {
    try {replay($failed,"one");}
    catch (CompilerDiagnostic $base) {echo $base->diagnostic_text();throw $base;}
} catch (SourceFailure $e) {if ($e !== $leaf) {return 1;} echo $e->offset;}
try {
    try {replay($failed,"many");}
    catch (Exception $root) {throw $root;}
} catch (GroupFailure $g) {
    if ($g !== $group || $g->items[0] !== $leaf) {return 2;} echo $g->diagnostic_text();
}
return 8;
"""

with TemporaryDirectory() as work:
    revisions(Path(work), 'php', dict(main=source), [(None, None, b'single9group')])
