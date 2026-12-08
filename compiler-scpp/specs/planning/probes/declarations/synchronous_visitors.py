"""Exercise the four mirror signatures with stateful native visitor implementations."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

ROOT = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(ROOT / 'compiler/tests'))
from collection_goal_native import revisions

cpp = ROOT / 'compiler-scpp/05_backend/cpp'
emitter = (cpp / 'emit.phs').read_text()
generator = (cpp / 'generator.phs').read_text()


def contract(source, name):
    return re.search(rf'^interface {name}\b.*?^}}', source, re.M | re.S)[0]


def method(source, name, body):
    signature = re.search(rf'^\s*((?:public|private) (?:static )?function {name}\([^\n]+?: void)$', source, re.M)[1]
    return signature + ' {' + body + '}\n'


api = contract(emitter, 'cpp_type_visitor') + '\n' + contract(generator, 'cpp_generator_binding_visitor')
types = '''
class type_definition {}
class ast_function_declaration { public type_definition $leaf; public function __construct(set:$leaf) {} }
class ast_local_declaration {}
class ast_foreach_statement {}
class ast_statement_block {
    public ast_local_declaration $local;
    public ast_foreach_statement $loop;
    public function __construct(set:$local, set:$loop) {}
}
'''
walker = 'class Walk {\n' + method(generator, 'visit_application_types',
    'self::visit_signature_application_types($function, $visit);') + method(emitter, 'visit_signature_application_types',
    'self::visit_signature_type_dependencies($function->leaf, $visit);'
    'self::visit_signature_type_dependencies($function->leaf, $visit, true);') + method(emitter, 'visit_signature_type_dependencies',
    '$visit->visit($type, $collection_slot);') + method(generator, 'visit_generator_bindings',
    '$visit->visit_foreach($block->loop); $visit->visit_local($block->local);') + '''
    public function bindings(ast_statement_block $block, cpp_generator_binding_visitor $visit):void {
        self::visit_generator_bindings($block, $visit);
    }
}'''
main = '''
class Trace implements cpp_type_visitor, cpp_generator_binding_visitor {
    public int $calls = 0;
    public override function visit(type_definition $type, bool $collection_slot = false):void {
        $this->calls++; if ($collection_slot) {echo "C";} else {echo "T";}
    }
    public override function visit_foreach(ast_foreach_statement $loop):void {$this->calls++; echo "F";}
    public override function visit_local(ast_local_declaration $local):void {$this->calls++; echo "L";}
}
$trace = new Trace();
$walk = new Walk();
$walk->visit_application_types(new ast_function_declaration(new type_definition()), $trace);
$walk->bindings(new ast_statement_block(new ast_local_declaration(), new ast_foreach_statement()), $trace);
echo $trace->calls;
return 8;'''

with TemporaryDirectory() as work:
    revisions(Path(work), 'php', dict(api=api, types=types, walker=walker, main=main), [
        (None, None, b'TCFL4'),
        ('api', api.replace('visit_local(', 'visit_other('), None),
        ('api', api, b'TCFL4'),
    ])
