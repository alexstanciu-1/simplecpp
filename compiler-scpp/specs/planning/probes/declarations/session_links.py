"""Run the authored module graph and source identity paths through native ownership."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

source = (repo/'compiler-scpp/01_prepare_inputs/modules.phs').read_text()
model = '''
enum flavor:int {case php=1;}
class ast_file_node {}
class scope {}
class Expression_Providers {}
class Dependency_Watches {}
class preparation_work {}
class type_availability { public function __construct(vector<string> $names,bool $general) {} }
''' + source.split('namespace scpp\\compiler;', 1)[1]

main = '''
function retired_source():source_unit {
    $old=new module("catalog","/old");
    $other=new module("library","/lib");
    $source=new source_unit($old,"item.phs",flavor::php,true);
    $old->sources["item.phs"]=$source;
    $old->entry_path="item.phs";
    $session=new compilation_session(["catalog"=>$old,"library"=>$other],$old);
    if ($session->entry !== $old || $session->entry_key() !== "catalog/item.phs") {throw new Exception("old entry");}
    $replacement=new source_unit($old,"item.phs",flavor::php,true);
    $old->sources["item.phs"]=$replacement;
    $units=$session->units();
    if ($units["catalog/item.phs"] !== $replacement) {throw new Exception("old inventory");}
    if ($old->entry_source() !== $replacement || $old->entry_source() === $source) {throw new Exception("replacement");}
    $old->sources=[];
    if ($old->entry_source() !== null || $other->entry_source() !== null) {throw new Exception("missing entry");}
    return $source;
}
$held=retired_source();
if (lock($held->module) !== null || $held->disk_path !== "/old/item.phs") {return 1;}
$module=new module("catalog","/new");
$unit=new source_unit($module,"item.phs",flavor::php);
$module->sources["item.phs"]=$unit;
$module->entry_path="item.phs";
$next=new compilation_session(["catalog"=>$module],$module);
if ($next->entry_key() !== "item.phs" || $next->source_key($held) !== "catalog/item.phs") {return 2;}
if ($unit->disk_path !== "/new/item.phs" || lock($unit->module) !== $module) {return 3;}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'main':main}, [(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
