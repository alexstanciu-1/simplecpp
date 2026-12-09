"""Run the mirror's Exception publication and actual runtime signature constructor."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

types = repo / 'compiler-scpp/types'
base = (types / 'definition.phs').read_text().split('abstract class type_definition\n', 1)[1]
runtime = (types / 'runtime.phs').read_text()
exception = (types / 'exception.phs').read_text().split('namespace scpp\\compiler;', 1)[1]
# Include the production fields and constructors. Omit unrelated preparation/adapter contracts.
model = 'abstract class type_definition\n' + base.split('/** METHODS */', 1)[0] + '}\n'
model += '''abstract class inheritable_type_definition extends type_definition {}
final class Scalar extends type_definition {public function __construct(string $name) {parent::__construct($name);}}
'''
model += 'class runtime_function {\n' + runtime.split('/** PROPERTIES */', 1)[1].split('protected static function generated_type', 1)[0]
for method in ['public override function name()', 'public override function return_type_def()']:
    model += method + runtime.split(method, 1)[1].split('\n\t}', 1)[0] + '\n}\n'
model += '}\n'
model += exception.split('###:migration_stub:class:type_exception:method:prepare_condition', 1)[0]
model += exception.split('/** STATIC METHODS */', 1)[1]
model = model.replace('public override function', 'public function')

main = '''
$string = new Scalar("string");
$integer = new Scalar("int64");
$type = type_exception::instance("Exception", "error.hpp", "error_handle", "create_error", "message", $string, $integer);
$again = type_exception::instance("ignored", "ignored", "ignored", "ignored", "ignored", $string, $integer);
if ($again !== $type || $type->name !== "Exception" || $type->cpp_type() !== "error_handle") {return 1;}
$headers = $type->cpp_headers();
if ($headers[0] !== "error.hpp") {return 2;}
$factory = $type->factory_function();
if ($again->factory_function() !== $factory || $factory->name() !== "make" || $factory->return_type_def() !== $type) {return 3;}
if (!$factory->type_qualified || $factory->receiver_method || $factory->symbol !== "create_error" || $factory->header !== "error.hpp") {return 4;}
$input = $factory->parameters[0];
if (lock($input) !== $string) {return 5;}
if ((int)$factory->required_parameters !== 1) {return 12;}
$msg = $type->runtime_method("get_message");
if ($msg === null) {return 6;}
if ($msg !== $again->runtime_method("get_message") || $msg->return_type_def() !== $string || !$msg->receiver_method || $msg->symbol !== "message") {return 7;}
$receiver = $msg->parameters[0];
if (lock($receiver) !== $type) {return 9;}
$line = $type->runtime_method("get_line");
$file = $type->runtime_method("get_file");
if ($line === null || $file === null) {return 10;}
if ($line->return_type_def() !== $integer || $file->return_type_def() !== $string || $type->runtime_method("unknown") !== null) {return 11;}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model': model, 'main': main}, [(None, None, b'')],
              support_sources={'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
