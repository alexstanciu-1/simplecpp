"""A nullable enum default is a present nominal case only when the operand is omitted."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

kinds = 'namespace Lib { enum Kind:int {case Zero=0; case Other=7;} enum Foreign:int {case Zero=0;} }'
model = r'''namespace Model {
use Lib\Kind;
use Lib\Foreign;
function show(?Kind $k = Kind::Zero):void {echo $k?->name ?? "null", ":", $k?->value ?? -1, "|";}
function absent(?Kind $k = null):void {show($k);}
}'''
main = r'''use function Model\show;
use function Model\absent;
use Lib\Kind;
show(); show(null); show(Kind::Other); absent();
return 8;'''
trace = b'Zero:0|null:-1|Other:7|null:-1|'
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', dict(kinds=kinds, model=model, main=main), [
        (None, None, trace),
        ('model', model.replace('= Kind::Zero', '= Foreign::Zero'), 'conversion'),
        ('model', model, trace),
        ('kinds', kinds.replace('case Zero=0', 'case Renamed=0', 1), 'Unknown enum case'),
        ('model', model.replace('= Kind::Zero', '= Kind::Renamed'), trace.replace(b'Zero', b'Renamed')),
    ])
