"""Run the mirrored formatter fields and reset methods against independently held owners."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

structures = repo / 'compiler-scpp/03_parse/structures'


def section(file, pattern):
    return re.search(pattern, (structures / file).read_text(), re.M | re.S)[0]


api = section('functions.phs', r'^interface callable_signature\b.*?^}')
trait = section('strings.phs', r'^trait ast_interpolation_conversion\b.*?^}')
cast = section('expressions.phs', r'^final class ast_cast_expression\b.*?^}')
# Only isolate the cast's prepared storage and reset from its unrelated syntax constructor.
cast_facts = cast[cast.index('public weak<'):cast.index('/** CONSTRUCTOR')]
part_reset = section('strings.phs', r'public override function reset_preparation\(\): void.*?^\t}')
cast_reset = cast[cast.index('public override function reset_preparation'):]

source = api + trait + '''
class type_definition {}
class Expr { public virtual function reset_preparation():void {} }
class Part extends Expr { use ast_interpolation_conversion; ''' + part_reset + ''' }
class Cast extends Expr {''' + cast_facts + cast_reset + '''
class EchoFacts {''' + section('output.phs', r'public weak_hash<[^>]+> \$formatters;') + '''}
class Target implements callable_signature {
    public override function name():string { return "to_string"; }
    public override function return_type_def():type_definition { return new type_definition(); }
}
function bind(Cast $c, Part $p, EchoFacts $e, callable_signature $target):void {
    $c->text_formatter = weak($target);
    $p->text_formatter = weak($target);
    $e->formatters[2] = weak($target);
}
function temporary(Cast $c, Part $p, EchoFacts $e):void { bind($c,$p,$e,new Target()); }
function check():int {
    $c = new Cast(); $p = new Part(); $e = new EchoFacts();
    $old = new Target(); $next = new Target();
    bind($c,$p,$e,$old);
    if (lock($c->text_formatter) !== $old || lock($p->text_formatter) !== $old || $e->formatters->lock(2) !== $old) { return 1; }
    bind($c,$p,$e,$next);
    if (lock($c->text_formatter) !== $next || lock($p->text_formatter) !== $next || $e->formatters->lock(2) !== $next) { return 2; }
    $c->reset_preparation(); $p->reset_preparation();
    if (lock($c->text_formatter) !== null || lock($p->text_formatter) !== null) { return 3; }
    temporary($c,$p,$e);
    if (lock($c->text_formatter) !== null || lock($p->text_formatter) !== null || $e->formatters->lock(2) !== null) { return 4; }
    return 8;
}
return check();
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', dict(main=source), [(None, None, b'')],
              support_sources={'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
