"""Compile the mirrored accessors and inspect parameter-vector access in emitted C++."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

mirror = (repo / 'compiler-scpp/03_parse/structures/functions.phs').read_text()
api = re.search(r'^interface statement_return_target\b.*?^}', mirror, re.M | re.S)[0]
abstract = (repo / 'compiler-scpp/03_parse/structures/abstract.phs').read_text()
labels = re.search(r'^interface named_argument_target\b.*?^}', abstract, re.M | re.S)[0]
source = api + labels + """
class ast_parameter_declaration {
    public string $label;
    public function __construct(set:$label) {}
    public function name():string {return $this->label;}
    public function effective_default():?int {return null;}
}
class type_definition { public virtual function tag():int {return 0;} }
class Signature { public ?int $reference_origin; public function __construct(set:$reference_origin) {} }
class lambda_type_definition extends type_definition {
    public Signature $signature;
    public function __construct(set:$signature) {}
}
"""
for original, name in [('ast_function_declaration', 'Named'), ('ast_lambda_expression', 'Lambda')]:
    owner = re.search(r'^(?:final )?class ' + original + r'\b.*?^}', mirror, re.M | re.S)[0]
    methods = owner[owner.index('public override function parameter_name'):owner.index('\n\t}', owner.index('public override function is_async')) + 3]
    fields = ('public bool $is_async = true; public bool $is_implicit_entry = false; public ?int $reference_return_origin = 0;'
              if name == 'Named' else 'public ?type_definition $type_def;')
    source += f'class {name} implements statement_return_target, named_argument_target {{' + fields + """
    public readonly vector<ast_parameter_declaration> $parameters;
    public bool $returns_reference = true;
    public function __construct(ast_parameter_declaration $a, ast_parameter_declaration $b) {
        $this->parameters = [$a,$b];
    }
    public override function return_type_def():type_definition {return new type_definition();}
    """ + methods + '}'
source += """
function check(statement_return_target $owner, ast_parameter_declaration $a, ast_parameter_declaration $b):bool {
    return $owner->parameter_count() === 2 && $owner->parameter_at(0) === $a
        && $owner->parameter_at(1) === $b && $owner->returns_reference() && !$owner->is_implicit_entry();
}
$a = new ast_parameter_declaration("a"); $b = new ast_parameter_declaration("b");
$n = new Named($a,$b); $l = new Lambda($b,$a);
if ($n->parameter_name(1) !== "b" || $l->parameter_name(1) !== "a" || !$l->parameter_required(1)) {return 5;}
if (!check($n,$a,$b) || !check($l,$b,$a)) {return 1;}
if (!$n->is_async() || $l->is_async() || $n->reference_return_origin() !== 0) {return 2;}
if ($l->reference_return_origin() !== null) {return 3;}
$l->type_def = new lambda_type_definition(new Signature(1));
if ($l->reference_return_origin() !== 1) {return 4;}
return 8;
"""
with TemporaryDirectory() as directory:
    work = Path(directory)
    revisions(work, 'php', dict(main=source), [(None, None, b'')])
    cpp = '\n'.join(path.read_text() for path in (work / 'php-out').rglob('*.cpp'))
    for name, operation in [('parameter_count', 'size()'), ('parameter_at', 'at(var_slot)')]:
        bodies = re.findall(r'::scpp_(?:virtual_|slot_)' + name + r'(?:_[0-9a-f]+)?\([^)]*\)\s*\{([^}]+)\}', cpp)
        assert len(bodies) == 2, (name, bodies)
        for body in bodies:
            # The generated receiver is a reference. Both operations access its vector in place.
            assert body.splitlines() == ['', '\t[[maybe_unused]] auto& scpp_self = *this;',
                                         f'\treturn ((scpp_self).parameters).{operation};'], body
