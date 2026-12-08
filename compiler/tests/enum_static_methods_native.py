"""PHP enum static signatures, lexical access, and cross-file edit/recovery."""
from pathlib import Path
import re
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

API = '''namespace Ops {
enum Kind:int {
    case add=1;
    public static function compound(int $token): ?self {
        if ($token === 7) { return self::add; }
        return null;
    }
    static private function code(?self $selected):int {
        if ($selected === null) { return 0; }
        return 1;
    }
    public static function show(?self $selected = null):void {echo self::code($selected);}
}
}'''
MAIN = '''use Ops\\Kind as Op;
Op::show();
Op::show(Op::compound(7));
Op::show(Op::compound(2));
return 8;'''

# Exercise the six mirrored declarations independently of unrelated stubs in the
# same files. Only the two external AST argument types need stand-ins here.
def mirrored_enum(path, name):
    text = (Path(__file__).resolve().parents[2] / 'compiler-scpp' / path).read_text()
    return re.search(rf'^enum {name}\b.*?^}}', text, re.M | re.S)[0]


mirrors = '\n'.join([
    'namespace Port { interface name_binding {} class ast_expression {}',
    mirrored_enum('02_tokenize/structures.phs', 'token_kind'),
    mirrored_enum('03_parse/structures/expressions.phs', 'binary_operator'),
    mirrored_enum('types/definition.phs', 'constant_dispatch'),
    mirrored_enum('compiler/flavor.phs', 'flavor'),
    'function check():void {'
    'flavor::require_source_path("probe", flavor::php);'
    '$op = binary_operator::compound(token_kind::plus_assign);'
    '$label = new ast_expression();'
    '$n = constant_dispatch::integer_label($label);'
    '$name = constant_dispatch::enum_case_name($label);'
    '$bytes = constant_dispatch::string_label_bytes($label);'
    '}}',
])
MAIN = MAIN.replace('return 8;', 'Port\\check(); return 8;')

with TemporaryDirectory() as work:
    revisions(Path(work), 'php', dict(api=API, main=MAIN, mirror=mirrors), [
        (None, None, b'010'),
        ('api', API.replace('public static function show', 'private static function show'), 'Cannot call private method'),
        ('api', API.replace('return self::add;', 'return $this;'), 'Static method has no this receiver'),
        ('api', API.replace('function compound(', 'function renamed('), 'Unknown static method'),
        ('api', API, b'010'),
    ])
