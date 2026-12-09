"""Exercise the actual plan publication, identity lookup and revision reuse with retained generations."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory
repo = Path(__file__).resolve().parents[5]
sys.path.insert(0,str(repo/'compiler/tests'))
from collection_goal_native import revisions

source = (repo/'compiler-scpp/04_analyze/prepare/destination.phs').read_text()
model = '''
class ast_statement {}
class ast_field_assignment extends ast_statement {}
class File { public int $revision=0; public function prepared_revision():int {return $this->revision;} }
class ast_function_body {
    public File $file;
    public function __construct(set:$file) {}
    public function root():File {return $this->file;}
}
''' + source.split('/** One plan entry.',1)[1].split('/** Visit nested',1)[0].split('*/',1)[1]
# Feed the validated candidate directly, leaving admission to full-body preparation.
start = model.index('$parent = $body->parent_node()')
end = model.index('\n\t}',start)
model = model[:start] + model[end:]
model = model.replace('private function __construct','public function __construct')
model += 'public function publish' + source.split('private function publish',1)[1].split('/** STATIC METHODS',1)[0] + '}'
model = model.replace('private function matches','public function matches')
main = '''
$f=new File(); $old=new ast_function_body($f); $plan=new Destination_Plan($old);
$append=new ast_statement(); $local=new ast_statement(); $first=new ast_field_assignment(); $second=new ast_field_assignment();
$list vector<ast_field_assignment> = [$first,$second];
$plan->publish($append,$local,$list);
$empty=$plan->writes($local); $miss=$plan->writes(new ast_statement()); $values=$plan->writes($append);
if ($empty === null || $miss !== null || $values === null) {return 1;}
$skipped vector<ast_field_assignment> = $empty;
$kept vector<ast_field_assignment> = $values;
if (count($skipped)!==0 || count($kept)!==2 || $kept[0]!==$first || $kept[1]!==$second) {return 2;}
if (!$plan->matches($old) || $plan->matches(new ast_function_body($f))) {return 3;}
$f->revision=1;
if ($plan->matches($old)) {return 4;}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work),'php',{'model':model,'main':main},[(None,None,b'')])
