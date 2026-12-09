"""Execute both PHS descriptor constructors with ordinary, qualified and variadic inputs."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

mirror = repo / 'compiler-scpp'
abstract = (mirror / '03_parse/structures/abstract.phs').read_text()
callbacks = (mirror / 'types/callback.phs').read_text()
model = abstract[abstract.index('enum passing_mode:'):abstract.index('enum ast_attachment_state:')]
model += '''
class type_definition { public string $name; public function __construct(set:$name) {} public virtual function tag():int {return 1;} }
interface native_sequence_type { public function write_type():type_definition; }
class test_sequence extends type_definition implements native_sequence_type {
    public type_definition $element;
    public function __construct(set:$element) { parent::__construct("vector<byte>"); }
    public override function write_type():type_definition { return $this->element; }
}
final class callback_type_definition extends type_definition {
''' + callbacks[callbacks.index('public private(set) type_definition $result'):callbacks.index('/** Spell the concrete')] + '}'
owned = callbacks.split('final class owned_callable_type extends', 1)[1]
model += ('final class owned_callable_type extends type_definition {'
          + owned[owned.index('public private(set) callback_type_definition $signature'):owned.index('###:migration_stub:class:owned_callable_type:method:matches')]
          + '}')
model += callbacks[callbacks.index('final class callable_signature_index'):callbacks.index('/** Explicit callable storage')]
# The focused project also needs the declared table descriptor used by the owned type.
model += """
class type_string extends type_definition {}
class application_hash_type extends type_definition {
    public owned_callable_type $value;
    public type_string $key;
    public function __construct(set:$value,set:$key) {parent::__construct("hash");}
}
"""
main = '''
$integer = new type_definition("int");
$byte = new type_definition("byte");
$seq = new test_sequence($byte);
$empty = new callback_type_definition($integer, []);
if ($empty->name !== "callback<int>" || (new owned_callable_type($empty))->name !== "function<int()>") { return 1; }
$modes hash<passing_mode,uint32> = [];
$modes[(uint32)0] = passing_mode::reference;
$modes[(uint32)1] = passing_mode::readonly_reference;
$sig = new callback_type_definition($integer, [$integer,$byte,$byte,$seq], $modes, (uint32)0, 3);
if ($sig->name !== "callback<int&,int&,const byte&,byte,byte...>") { return 2; }
if ((new owned_callable_type($sig))->name !== "function<int&(int&,const byte&,byte,byte...)>") { return 3; }
$owned = callable_signature_index::element($sig);
$equal = new callback_type_definition($integer, [$integer,$byte,$byte,$seq], $modes, (uint32)0, 3);
if ($owned !== callable_signature_index::element($equal)) { return 4; }
$plain = new callback_type_definition($integer, [$integer,$byte,$byte,$seq]);
if ($owned === callable_signature_index::element($plain)) { return 5; }
$other = new type_definition("int");
$different = new callback_type_definition($other, [$integer,$byte,$byte,$seq], $modes, (uint32)0, 3);
if ($owned === callable_signature_index::element($different)) { return 6; }
return 8;
'''
if __name__ == '__main__':
    with TemporaryDirectory() as work:
        revisions(Path(work), 'php', {'model': model, 'main': main}, [(None, None, b'')],
                  support_sources={'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
