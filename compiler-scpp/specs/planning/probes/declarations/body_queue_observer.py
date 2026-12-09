"""Run the PHS body's queue lifecycle against the authored queue and weak-key buckets."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

structures = repo / 'compiler-scpp/03_parse/structures'
functions = (structures / 'functions.phs').read_text()
body = functions.split('final class ast_function_body extends', 1)[1]
decl = functions.split('class ast_function_declaration extends', 1)[1]
abstract = (structures / 'abstract.phs').read_text()
source = (structures / 'source.phs').read_text()
queue = (repo / 'compiler-scpp/04_analyze/prepare/structures.phs').read_text()


def methods(text, names):
    return '\n'.join(re.search(r'^\t(?:public|private|protected) [^\n]*function ' + name
                               + r'\(.*?^\t}', text, re.M | re.S)[0] for name in names)


model = queue[queue.index('final class pending_body_bucket'):]
model += abstract[abstract.index('enum ast_attachment_state:'):abstract.index('/** Only links installed')]
model += 'public virtual function invalidate_dependencies():void {}\n' + methods(abstract, ['enclosing_file']) + '\n}\n'
model += '''class ast_file_node extends ast_node {
    public int $preparation_revision = 0;
    private bool $prepared = false;
''' + methods(source, ['begin_preparation']) + '\n}\n'
model += '''class ast_record_declaration extends ast_node {public bool $observes_constructing_receiver=false;}
class ast_function_declaration extends ast_node {
    public bool $is_static=false;
    public bool $is_abstract=false;
    public string $short_name="";
    private string $source_key="";
    public uint32 $header_end=0;
    private ?ast_function_body $body=null;
'''
model += methods(decl, ['complete_body','attach_preparation_work','body','bind_source_key','bound_source_key','is_constructor']) + '\n}\n'
model += 'class entry_target {public uint8 $digits=31;}\nclass ast_local_declaration extends ast_node {}\n'
model += 'final class ast_function_body extends ast_node {\n'
model += body[body.index('private weak<preparation_work>'):body.index('/** METHODS */')]
model += methods(body,['declaring_function','attach_preparation_work','queue_change','invalidate_dependencies',
                       'reset_preparation','settle_preparation','is_prepared']) + '\n}\n'
model += '''
function publish(ast_file_node $file, bool $is_static=false):ast_function_declaration {
    $decl=new ast_function_declaration(0,0,true);
    $decl->attach($file);
    $decl->is_static=$is_static;
    ast_function_declaration::complete_body($decl,new ast_function_body(0,1));
    return $decl;
}
'''
main = '''
$file = new ast_file_node(0,1);
$old = publish($file);
$next ?ast_function_declaration = publish($file);
$queue ?preparation_work = new preparation_work();
$old->attach_preparation_work($queue,"src");
$old->attach_preparation_work($queue,"src");
$saved = $queue->pending();
if ($saved["src"][0] !== $old->body() || $queue->body_count() !== 1) {return 1;}
$old->body()->settle_preparation(1,2,3);
try {$old->attach_preparation_work($queue,"");return 2;} catch (Exception $error) {
    if ($error->get_message() !== "Preparation work requires a source key") {return 3;}
}
$old->body()->invalidate_dependencies();
if ($queue->pending_count() !== 1 || $queue->body_count() !== 1 || $file->preparation_revision !== 1) {return 4;}
$old->attach_preparation_work(null);
$old->attach_preparation_work(null);
$next->attach_preparation_work($queue,"src");
$next->body()->settle_preparation(1,0,0);
$queue->complete_emission();
$old->body()->invalidate_dependencies();
if ($queue->pending_count() !== 0 || !empty($queue->emission_sources())) {return 5;}
$next->body()->reset_preparation();
$next->body()->invalidate_dependencies();
$current=$queue->pending();
if ($current["src"][0] !== $next->body() || $saved["src"][0] !== $old->body()) {return 6;}
$fresh=new preparation_work();
$peer=publish($file);
$peer->attach_preparation_work($fresh,"src");
if ($queue->pending_count() !== $fresh->pending_count() || $queue->body_count() !== $fresh->body_count()) {return 7;}
$static=publish($file,true);
$static->attach_preparation_work($queue,"static");
$static->body()->invalidate_dependencies();
$sources=$queue->emission_sources();
if (!hash_contains($sources,"static") || $queue->body_count() !== 1 || $queue->pending_count() !== 1) {return 9;}
$held=$next->body();
$observer=weak($queue);
$next=null;
$queue=null;
if (lock($observer) !== null) {return 10;}
$held->invalidate_dependencies();
$old_local = new ast_local_declaration(2,3);
$held->byte_view_length = weak($old_local);
if (lock($held->byte_view_length) !== $old_local) {return 11;}
$held->reset_preparation();
if (lock($held->byte_view_length) !== null) {return 12;}
$replacement ?ast_local_declaration = new ast_local_declaration(2,3);
$held->byte_view_length = weak($replacement);
if (lock($held->byte_view_length) !== $replacement || lock($held->byte_view_length) === $old_local) {return 13;}
$replacement = null;
if (lock($held->byte_view_length) !== null) {return 14;}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'main':main}, [(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
