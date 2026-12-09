"""PHP distinguishes method names from bare carrier extraction in one application."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

METHODS = '''class Reader {
    public function take(int $n):int {return $n+1;}
    public function function(int $n):int {return $n+3;}
}
class Factory {
    public static function take(int $n):int {return $n+2;}
    public static function indirect(int $n):int {return self::take($n);}
}
function guarded(?Reader $r):int {return $r?->take(5) ?? 9;}
function payload():result_or_false<int> {return 7;}'''
MAIN = '''$r = new Reader();
echo $r->function(5), $r->take(1), guarded($r), guarded(null), Factory::take(2), Factory::indirect(3);
if (take($value) = payload()) {echo $value;}
return 8;'''

with TemporaryDirectory() as work:
    revisions(Path(work), 'php', dict(methods=METHODS, main=MAIN), [
        (None, None, b'8269457'),
        ('methods', METHODS + 'function take():int {return 0;}', 'Expected identifier'),
        ('methods', METHODS, b'8269457'),
    ])
