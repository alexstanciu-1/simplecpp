"""Static interface contracts through concrete names and effectful interface qualifiers."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

API = 'interface Op { public static function apply(int $x):int; }'
ADD = 'class Add implements Op { public static function apply(int $n):int {return $n+1;} }'
SUB = 'class Sub implements Op { public static function apply(int $n):int {return $n-1;} }'
MAIN = '''function pick(bool $add):Op {
    echo "Q"; if ($add) { return new Add(); } return new Sub();
}
function arg():int {echo "A"; return 7;}
echo Add::apply(n:3),pick(true)::apply(x:arg()),pick(false)::apply(x:arg()); return 8;'''


def prove(work):
    revisions(work, 'php', {'api': API, 'add': ADD, 'sub': SUB, 'main': MAIN}, [
        (None, None, b'4QA8QA6'),
        ('add', ADD.replace('int $n', 'string $n'), 'signature must match'),
        ('add', ADD.replace('static function', 'override function'), 'signature must match'),
        ('add', ADD, b'4QA8QA6'),
        ('api', API.replace('$x', '$renamed'), 'Unknown named argument: x'),
        ('main', MAIN.replace('x:arg()', 'renamed:arg()'), b'4QA8QA6'),
        ('main', 'function callWeak(weak<Op> $op):int {return $op::apply(4);} return 8;',
         'Lock the weak interface qualifier'),
        ('main', 'echo Op::apply(4); return 8;', 'requires a concrete qualifier'),
    ])


def inherited_dispatch(work):
    base = """class Base implements Op {
        public static function get():int {return static::value();}
        public static function value():int {return 1;}
    }"""
    child = 'class Child extends Base {public static function value():int {return 2;}}'
    main = 'function read(Op $op):int {return $op::get();} echo read(new Base()),read(new Child());return 8;'
    revisions(work, 'php', {
        'api': 'interface Op {public static function get():int;}',
        'base': base, 'child': child, 'main': main,
    }, [
        (None, None, b'12'),
        ('child', child.replace('return 2', 'return 3'), b'13'),
        ('child', child, b'12'),
    ])


if __name__ == '__main__':
    with TemporaryDirectory() as work:
        prove(Path(work))
    with TemporaryDirectory() as work:
        inherited_dispatch(Path(work))
