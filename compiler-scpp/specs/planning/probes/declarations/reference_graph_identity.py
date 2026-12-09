"""Run native edge pinning, SCC traversal and retirement with old AST identities held."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory
repo = Path(__file__).resolve().parents[5]
sys.path.insert(0,str(repo/'compiler/tests'))
from collection_goal_native import revisions
source = (repo/'compiler-scpp/compiler/dependencies.phs').read_text()
model = '''
interface dependency_watcher {}
interface reference_call_node {public function cycle_return_target():?statement_return_target;}
interface reference_call_target {public function cycle_callee():?reference_call_node;}
interface statement_return_target {public function returns_reference():bool;}
class source_file {}
class ast_node {
    public function source():source_file {return new source_file();}
    public function byte_start():uint32 {return (uint32)0;}
}
class ast_function_declaration extends ast_node implements statement_return_target {
    public override function returns_reference():bool {return true;}
    public function name():string {return "fn";}
}
class ast_expression extends ast_node {}
class ast_function_body implements reference_call_node,dependency_watcher {
    public ast_function_declaration $decl;
    public function __construct() {$this->decl=new ast_function_declaration();}
    public override function cycle_return_target():?statement_return_target {return $this->decl;}
}
class symbol_entry implements reference_call_target {
    public ast_function_body $callee;
    public function __construct(set:$callee) {}
    public override function cycle_callee():?reference_call_node {return $this->callee;}
}
class diagnostic extends Exception {
    public string $message_text;
    public function __construct(source_file $s,uint32 $offset,set:$message_text) {}
}
'''
model += 'final class watch_targets' + source.split('final class watch_targets',1)[1].split('/** Invalidation target',1)[0]
model += source.split('/** Concrete closure targets',1)[1].split('/** Optional emission',1)[0].split('*/',1)[1]
graph = source[source.index('final class reference_adjacency'):]
model += graph[:graph.index('private static function group')].replace('private function edge','public function edge')
model += graph[graph.index('private function visit_edge'):].replace('private function visit(reference_call_node','public function visit(reference_call_node')
model = model[:-2] + 'public function errors():int {return count($this->errors);} }'
main = '''
function install(Reference_Call_Cycles $graph,ast_function_body $start):weak<ast_function_body> {
    $target=new ast_function_body();
    $graph->edge($start,$target); $graph->edge($start,$target); $graph->edge($target,$start);
    return weak($target);
}
function exercise(ast_function_body $old):weak<ast_function_body> {
    $targets=new watch_target_index();
    $graph=new Reference_Call_Cycles($targets,null);
    $edge=install($graph,$old);
    if (lock($edge)===null) {throw new Exception("Target expired during traversal");}
    $graph->visit($old);
    if ($graph->errors()!==2) {throw new Exception("Expected two cycle members");}
    $caller=new ast_function_body();
    $row=new watch_targets(); $symbol=new symbol_entry($caller);
    $row->symbols->put($symbol,true); $targets->entries->put($caller,$row);
    $self=new Reference_Call_Cycles($targets,null); $self->visit($caller);
    if ($self->errors()!==1) {throw new Exception("Missing direct cycle");}
    $targets->entries->remove($caller);
    $new_graph=new Reference_Call_Cycles($targets,null); $new_graph->visit($caller);
    if ($new_graph->errors()!==0) {throw new Exception("Retired invocation survived");}
    return $edge;
}
$old=new ast_function_body();
$released=exercise($old);
if (lock($released)!==null) {return 1;}
return 8;
'''
# Use the actual lazy-entry guard with no indirect sites in the timing control.
coordinator = source.split('final class Dependency_Watches',1)[1]
guard = coordinator.split('public function validate_reference_calls()',1)[1].split('public function worker_batch',1)[0]
model = model.replace('public function errors()', """
public function validate(vector<reference_call_node> $roots,?callable_site_index $sites):void {
    foreach ($roots as $root) {if (!hash_contains($this->order,$root)) { $this->visit($root); }}
}
public function errors()""")
model += """
class TimingCoordinator {
    private bool $reference_cycles_checked=false;
    private ?reference_call_roots $reference_callers=null;
    private ?callable_site_index $callable_sites=null;
    private ?reference_call_edges $closure_edges=null;
    private watch_target_index $targets;
    public function __construct() {$this->targets=new watch_target_index();}
    public function root(ast_function_body $body):void {
        $roots=new reference_call_roots(); $roots->bodies->put($body,true); $this->reference_callers=$roots;
    }
    public function edit():void {$this->reference_cycles_checked=false; $this->validate_reference_calls();}
    public function validate_reference_calls()""" + guard + "}"
from statistics import median
import subprocess
import resource
with TemporaryDirectory() as work:
    for rooted in [False, True]:
        setup = '$coordinator->root($old);' if rooted else ''
        program = main.replace('return 8;', '$coordinator=new TimingCoordinator();' + setup +
                               'for ($i=0;$i<10000;++$i) {$coordinator->edit();} return 8;')
        directory = Path(work)/str(rooted)
        directory.mkdir()
        revisions(directory,'php',{'model':model,'main':program},[(None,None,b'')],
                  support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
        cpu = []
        for iteration in range(5):
            before = resource.getrusage(resource.RUSAGE_CHILDREN)
            result = subprocess.run([directory/'php-native-0/program'])
            assert result.returncode == 8
            after = resource.getrusage(resource.RUSAGE_CHILDREN)
            cpu.append((after.ru_utime-before.ru_utime + after.ru_stime-before.ru_stime)*100)
        print(f'{int(rooted)} roots, median {median(cpu):.3f} us/validation including amortized startup')
