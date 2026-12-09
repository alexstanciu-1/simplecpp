"""Run PHP generation retirement and the PHS signature against old and new record owners."""
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

source = (repo / 'compiler-scpp/03_parse/structures/structs.phs').read_text()
signature = source.split('final class data_constructor_signature implements', 1)[1]
signature = signature[signature.index('{'):signature.index('\n}') + 2]
factory = source.split('private static function field_constructor', 1)[1].split('\n\t/** METHODS */', 1)[0]
field_name = source.split('public override function name(): string', 1)[1].split('\n\t}', 1)[0]
model = '''
interface ast_record_member {}
class ast_function_declaration implements ast_record_member {
    public string $short_name;
    public function __construct(set:$short_name) {}
}
class ast_instance_field {
    public string $short_name;
    public bool $is_private;
    public bool $is_protected;
    public function __construct(set:$short_name, set:$is_private=false, set:$is_protected=false) {}
    public function name(): string''' + field_name + '''
    }
    public function required_data_input():bool { return false; }
}
class ast_record_declaration {
    public ?data_constructor_signature $signature;
    public hash<ast_instance_field,string> $fields;
    public function __construct(string $name, set:$fields, vector<ast_record_member> $members=[]) {
        $this->signature = self::field_constructor($name,$members);
    }
    private static function field_constructor''' + factory + '}\nfinal class data_constructor_signature ' + signature.replace('override function', 'function')
main = r'''
$id = new ast_instance_field("id");
$base = new ast_record_declaration("Sales\\Base", ["id"=>$id]);
$inherited = $base->signature;
if ($inherited === null) { return 1; }
$inherited->prepare(null,$base->fields);

$old ?ast_record_declaration = new ast_record_declaration("Sales\\Invoice",
    ["private"=>new ast_instance_field("private",true),"total"=>new ast_instance_field("total"),"protected"=>new ast_instance_field("protected",false,true)]);
$watch = weak($old);
$oldField = weak($old->fields["total"]);
$signature = $old->signature;
if ($signature === null) { return 2; }
$signature->prepare($inherited,$old->fields);
$signature->prepare($inherited,$old->fields);
$amount = new ast_instance_field("amount");
$current = new ast_record_declaration("Sales\\Invoice",["amount"=>$amount]);
$newSig = $current->signature;
if ($newSig === null || $newSig === $signature) { return 3; }
$newSig->prepare($inherited,$current->fields);
$old = null;
if (lock($watch) !== null || $signature->name() !== "Sales\\Invoice") { return 4; }
if ($signature->parameter_count() !== 2 || $signature->parameters[0] !== $id || $signature->parameters[1] !== lock($oldField)) { return 5; }
if ($signature->parameter_name(0) !== "id" || $signature->parameter_name(1) !== "total") { return 9; }
if ($newSig->parameter_count() !== 2 || $newSig->parameters[0] !== $id || $newSig->parameters[1] !== $amount) { return 6; }
$authored = new ast_record_declaration("Sales\\Invoice",[],[new ast_function_declaration("__construct")]);
if ($authored->signature !== null) { return 7; }
return 8;
'''
with TemporaryDirectory() as work:
    app = Path(work) / 'php-project'
    app.mkdir()
    subprocess.run(['php', Path(__file__).with_suffix('.php'), app], cwd=repo, check=True)
    revisions(Path(work), 'php', {'model': model, 'main': main}, [(None, None, b'')])
