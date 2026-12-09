"""PHP enum keyword spellings survive default substitution, lowering and incremental relinking."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

CASES = '''enum Visibility:int {case public=0; case protected=1; case private=2;}
enum Action:int {
    case move=3; case empty=4; case null=5; case string=6; case weak=7; case shared=8; case unique=9; case take=10; case lock=11; case set=12;
    public const fixed_array<Action,1> PICKS = [self::empty];
}'''
API = '''function pick(Visibility $v=Visibility::public):Visibility {return $v;}
class Base {public virtual function tag():int {return 1;}}
class Leaf extends Base {public int $n=7;}
function narrow(Base $x):Leaf {return object_cast($x,Leaf::class);}'''
MAIN = '''echo enum_name(pick()), enum_name(pick(Visibility::protected)), enum_name(Visibility::private);
echo enum_name(Action::move), enum_name(Action::PICKS[0]), enum_name(Action::null), enum_name(Action::string), enum_name(Action::weak), enum_name(Action::shared), enum_name(Action::unique), enum_name(Action::take), enum_name(Action::lock), enum_name(Action::set), narrow(new Leaf())->n;
return 8;'''
EXPECTED = b'publicprotectedprivatemoveemptynullstringweakshareduniquetakelockset7'

with TemporaryDirectory() as work:
    revisions(Path(work), 'php', dict(kinds=CASES, api=API, main=MAIN), [
        (None, None, EXPECTED),
        ('kinds', CASES.replace('case public=', 'case exposed='), 'Unknown enum case'),
        ('kinds', CASES, EXPECTED),
    ])
