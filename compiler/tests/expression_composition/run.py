"""Generate expression intersections with independent traces for both native backends."""
import argparse
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from collection_goal_native import revisions
from writable_inline_paths import llvm


# Each operand yields 3 once. Its observable prefix and final local state are
# derived from the source operation, independently of compiler inspection.
OPERANDS = {
    'literal': ('3', '', 3),
    'local': ('$x', '', 3),
    'parameter': ('$p', '', 3),
    'field': ('$box->n', '', 3),
    'index': ('$items[key_once()]', 'K', 3),
    'function': ('three()', 'F', 3),
    'reference': ('borrow($x)', 'R', 3),
    'callable': ('($op)()', 'F', 3),
    'operator': ('three()+0', 'F', 3),
    'cast': ('(int)three()', 'F', 3),
    'conditional': ('choose() ? $x : three()', 'C', 3),
    'match': ('match(key_once()) { 0 => $x, default => three() }', 'K', 3),
    'coalesce': ('$missing ?? three()', 'F', 3),
    'assignment': ('$x = three()', 'F', 3),
    'compound': ('$x += key_once()', 'K', 3),
    'conditional_assignment': ('$table[key_once()] ??= three()', 'KF', 3),
    'prefix': ('++$x', '', 3),
    'postfix': ('$x++', '', 4),
    'generic': ('forward<int>(three())', 'F', 3),
}

# The observation after the use distinguishes postfix delivery from the store.
USES = {
    'discard': ('@;', ''),
    'initializer': ('$answer int=@; echo $answer;', '3'),
    'rhs': ('$out=@; echo $out;', '3'),
    'return': ('return @;', '3'),
    'argument': ('print_value(@);', '3'),
    'operator': ('echo 10-@;', '7'),
    'cast': ('echo (string)@;', '3'),
    'condition': ('if (@) {echo "Y";}', 'Y'),
    'key': ('echo $lookup[@];', '7'),
    'loop': ('for ($i int=0; $i<1; @) { $i++; }', ''),
}

MODEL = """
class Box { public int $n=3; }
function choose():bool {echo "C"; return true;}
function key_once():int {echo "K"; return 0;}
function three():int {echo "F"; return 3;}
function &borrow(int &$n):int {echo "R"; return $n;}
function forward<T>(T $n):T {return $n;}
function print_value(int $n):void {echo $n;}
"""


def intersection(pairs):
    functions, calls, expected = [], [], []
    for producer, consumer in pairs:
        expression, prefix, after = OPERANDS[producer]
        statement, output = USES[consumer]
        initial = 2 if producer == 'prefix' else 3
        name = f'probe_{producer}_{consumer}'
        setup = f'$x int={initial};'
        setup += {
            'field': '$box=new Box();',
            'index': '$items vector<int> = [3];',
            'coalesce': '$missing ?int=null;',
            'conditional_assignment': '$table hash<int,int> = [];',
        }.get(producer, '')
        if consumer == 'rhs':
            setup += '$out int=0;'
        if consumer == 'key':
            setup += '$lookup hash<int,int> = [3=>7];'
        finish = '' if consumer == 'return' else 'return $x;'
        functions.append(f'function {name}(int $p, callback<int> $op):int {{ {setup} '
                         + statement.replace('@', f'({expression})') + finish + ' }')
        calls.append(f'echo {name}(3, three(...)), "|";')
        expected.append(prefix + output + ('' if consumer == 'return' else str(after)) + '|')
    return MODEL + '\n'.join(functions + calls + ['return 8;']), ''.join(expected).encode()


def run(name, source, expected, sdk):
    with TemporaryDirectory(prefix='expression-' + name + '-') as tmp:
        if sdk:
            llvm(Path(tmp), sdk.resolve(), source, (8, expected, b''))
        else:
            revisions(Path(tmp), 'php', {'main': source}, [(None, None, expected)])
    print(name, 'passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    parser.add_argument('--depth', type=int)
    parser.add_argument('--consumer', choices=USES)
    args = parser.parse_args()
    if args.depth:
        import depth
        for label, (source, expected) in depth.cases(args.depth).items():
            run(label, source, expected, args.sdk)
    elif args.consumer:
        run(args.consumer, *intersection((p, args.consumer) for p in OPERANDS), args.sdk)
    else:
        pairs = [('index', 'operator'), ('assignment', 'argument'), ('prefix', 'return'),
                 ('postfix', 'cast'), ('conditional_assignment', 'initializer'),
                 ('match', 'condition'), ('callable', 'key'), ('compound', 'loop'),
                 ('conditional', 'discard'), ('generic', 'rhs')]
        run('values', *intersection(pairs), args.sdk)
