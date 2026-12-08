"""Optional enum instance fields retain nominal identity and independent presence."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

kinds = 'namespace Lib { enum Kind:int { case Zero=0; case Other=7; } enum Foreign {case Zero=0;} }'
model = r'''namespace Model {
use Lib\Kind;
struct Token {public ?Kind $kind;}
class Packet {public ?Kind $absent = null; public ?Kind $selected = Kind::Zero;}
}'''
# The private layout's only use of this foreign enum is its nullable field.
private_model = r'''namespace Model {
use Lib\Foreign;
class LocalPacket {public ?Foreign $state = null;}
function create_local():void {$packet = new LocalPacket();}
}'''
main = r'''use Model\Token;
use Model\Packet;
use Lib\Kind;
Model\create_local();
$t Token;
$p = new Packet();
if ($t->kind === null) {echo "A";}
if ($p->absent === null) {echo "B";}
echo enum_value($p->selected ?? Kind::Other);
$t->kind = Kind::Other;
echo enum_value($t->kind ?? Kind::Other);
$p->selected = null;
if ($p->selected === null) {echo "C";}
return 8;'''

with TemporaryDirectory() as work:
    revisions(Path(work), 'php', dict(kinds=kinds, model=model, private_model=private_model, main=main), [
        (None, None, b'AB07C'),
        ('kinds', kinds.replace('Other=7', 'Other=300'), b'AB0300C'),
        ('kinds', kinds.replace('Zero=0', 'Renamed=0'), 'Unknown enum case'),
        ('kinds', kinds, b'AB07C'),
        ('model', model.replace('= Kind::Zero', '= Foreign::Zero').replace(r'use Lib\Kind;', r'use Lib\Kind; use Lib\Foreign;'), 'conversion'),
        ('model', model, b'AB07C'),
    ])
