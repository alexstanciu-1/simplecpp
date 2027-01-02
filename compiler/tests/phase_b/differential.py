"""BQ01 and BQ02 generated controls for local arithmetic, copy effects and lazy lifetimes."""
from pathlib import Path
import re
import sys

from support import reject_case, run_case


def generic_context(sdk):
    # The update is identical in each body. Only carry needs the generic payload descriptor.
    update = '$x+=3;echo "A",$x;'
    declarations = []
    calls = []
    for name, parameters, result, value in (
        ('ordinary', 'int &$x', 'int', '$x'),
        ('unused<T>', 'int &$x', 'int', '$x'),
        ('carry<T>', 'int &$x,T $v', 'T', '$v'),
    ):
        where = ' where T:Element' if '<T>' in name else ''
        declarations.append(f'function {name}({parameters}):{result}{where} {{{update}return {value};}}')
        calls.append('$n=4;')
        for binding, payload in [('int', '2'), ('string', '"managed payload longer than inline"')]:
            extra = ',' + payload if result == 'T' else ''
            calls.append(f'echo {name.replace("<T>", "<" + binding + ">")}($n{extra}),"|";')
        calls.append('echo $n,";";')
    output = 'A77|A1010|10;' * 2 + 'A72|A10managed payload longer than inline|10;'
    ir = run_case(sdk, '\n'.join(declarations + calls), output)
    for name in ('unused', 'carry'):
        (signature, body), = re.findall(rf'^define i64 @fn_g\.{name}\(([^)]*)\) \{{\n(.*?)^\}}', ir, re.S | re.M)
        assert ('%d0' in signature) == (name == 'carry')
        assert re.search(r'add (?:nsw )?i64 %\w+, 3', body)
        assert ir.count(f'call i64 @fn_g.{name}(') == 2
    print(output)


PRELUDE = """
class Child {public int $id;public function __destruct(){echo "D",$this->id;}}
struct Row {public Child $item;}
function make(int $id):Child {echo "M",$id;$x=new Child();$x->id=$id;return $x;}
function keep<T>(T $x):T where T:Element {echo "K";return $x;}
"""


def composition(sdk):
    arms = '$p?make(2):make(3)'
    variants = []
    for name, setup, arg in (
        ('named', f'$x={arms};', '$x'),
        ('inlined', '', arms),
        ('eager', '$x=make(2);$y=make(3);', '$p?$x:$y'),
    ):
        variants.append(f"""
function {name}(bool $p):void {{
    $r Row;{setup}
    $r->item=keep<Child>(keep<Child>({arg}));
    echo $r->item->id;
}}
{name}(true);echo "|";{name}(false);echo ";";
""")
    trace = 'M2KK2D2|M3KK3D3;'
    eager = 'M2M3KK2D3D2|M2M3KK3D2D3;'
    ir = run_case(sdk, PRELUDE + ''.join(variants), trace * 2 + eager)
    assert ir.count('define i64 @fn_g.keep(') == 1
    print(trace, eager)


def invalid(sdk):
    # policy.py also exercises the called specialization and the method variants.
    body = 'function bad<T>(T $x):T where T:Element {return $x+$x;}'
    reject_case(sdk, '#[Specialize]\n' + body, 'main.phs:2:49: Unsupported binary operands')
    reject_case(sdk, body + 'echo bad<int>(4);', 'main.phs:1:49: Unsupported binary operands')
    print('Element arithmetic rejected before and after demand')


if __name__ == '__main__':
    cases = {'context': generic_context, 'composition': composition, 'invalid': invalid}
    cases[sys.argv[2]](Path(sys.argv[1]).resolve())
