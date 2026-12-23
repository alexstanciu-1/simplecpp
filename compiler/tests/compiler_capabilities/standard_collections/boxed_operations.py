"""K-B checked binary operations. Run as for boxed_conversions.py."""
from pathlib import Path
import sys
import tempfile

from fields import clients, observe


def program():
    source = ['''
function change(mixed &$x):mixed { echo "R"; $x = 2; return 1; }
function counted(int &$calls):mixed { ++$calls; return 2; }
function left():dynamic { echo "L"; return true; }
function right():dynamic { echo "R"; return 1; }
function exact(int &$x, string &$s, bool &$same):void { echo $x, $s, $same; }
$mode = cli_argc() - 1;
if ($mode === 1) { echo left() != right(); }
$a mixed = "1";
$b mixed = 1;
if ($mode === 2) { echo $a == $b; }
if ($mode === 3) { $a = []; echo $a != $a; }
if ($mode === 4) { $a = 1.5; echo $a & $b; }
if ($mode === 5) { $a = "a"; echo $a . $b; }
$calls int = 0;
if (is_int(counted($calls) + 2.0) || $calls !== 1) { return 7; }
if (!is_float(counted($calls) + 1.0) || $calls !== 2) { return 8; }
$x mixed = 1;
echo $x == change($x), (int)$x;
''']
    for i, family in enumerate(('mixed', 'dynamic')):
        source.append(r'''
$p@ FAMILY = null;
$q@ FAMILY = null;
if ($p@ != $q@) { return 11; }
$q@ = 0;
if ($p@ == $q@ || $q@ == $p@) { return 12; }
$p@ = true; $q@ = false;
if ($p@ == $q@) { return 13; }
$p@ = 2; $q@ = 2.0;
if ($p@ != $q@ || $q@ != $p@) { return 14; }
$p@ = "a\0b"; $q@ = "a\0c";
if ($p@ == $q@) { return 15; }
$s@ = $p@ . $q@;
$eq@ = $p@ == $p@;
$p@ = 2;
$n@ int16 = 3;
$v@ = $n@ << $p@;
if (($n@ & $p@) !== 2 || ($p@ | $n@) !== 3 || ($p@ ^ $n@) !== 1 || ($p@ >> 1) !== 1) { return 16; }
exact($v@, $s@, $eq@);
'''.replace('@', str(i)).replace('FAMILY', family))
    return ''.join(source) + 'return 0;'


def equality_matrix(client):
    # All ordered pairs, both truth directions, plus an unsupported container.
    literals = ['null', 'true', '1', '1.0', '"1"', '[1]']
    cases = []
    code = ['$mode = cli_argc() - 1;']
    for family in ('mixed', 'dynamic'):
        code.append(f'$a{family} {family} = null; $b{family} {family} = null;')
        for side, name in enumerate(('a', 'b')):
            for index, value in enumerate(literals):
                factor = 12 if side == 0 else 2
                code.append(f'if (($mode / {factor}) % 6 === {index}) {{ ${name}{family} = {value}; }}')
        a, b = '$a' + family, '$b' + family
        code.append(f'if ($mode < {len(cases) + 72}) {{ if ($mode % 2 === 0) {{ echo {a} == {b}; }}'
                    f' else {{ echo {a} != {b}; }} return 0; }}')
        for left in range(6):
            for right in range(6):
                numeric = {left, right} <= {2, 3}
                comparable = 5 not in (left, right) and (left == right or 0 in (left, right) or numeric)
                for negate in (False, True):
                    truth = (left == right or numeric) != negate
                    cases.append((0, b'true' if truth else b'false', b'') if comparable else (1, b'', b'boxed_scalar_kind\n'))
    out, _, _ = client.build('pairs', '\n'.join(code) + '\nreturn 2;')
    for count, expected in enumerate(cases):
        actual = observe(out / 'bin/program', *(['x'] * count))
        assert actual == expected, (client.name, count, actual, expected)


def verify(exe):
    success = b'Rtrue2' + b'12a\0ba\0ctrue' * 2
    for count, effects in enumerate([success, b'LR', b'', b'', b'', b'']):
        result = observe(exe, *(['x'] * count), host_exception=count != 0)
        expected = (1, effects, b'boxed_scalar_kind\n') if count else (0, effects, b'')
        assert result == expected, (exe, count, result)


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='box-operations-', dir=root))
    for client, sanitized in clients(root, work):
        equality_matrix(client)
        for bad in ('$x == 1', '$x != null', '$x == $y', '$x & 1.0', '($x + 2.0) & 1', '$x + "a"'):
            client.build('binary', '$x mixed=2; $y dynamic=3; $z=' + bad + ';', error='Unsupported boxed binary')
        out, report, paths = client.build('binary', program(), modules=['numeric'])
        verify(out / 'bin/program')
        if sanitized:
            verify(client.instrument(out, paths, sanitized))
        _, again, _ = client.build('binary', program(), modules=['numeric'])
        assert not again['rebuilt'] and not again['native'].get('linked'), again
        client.build('binary', program().replace('$n0 << $p0', '($p0 + 1.0) << $p0'),
                     error='Unsupported boxed binary', modules=['numeric'])
        changed = program().replace('$n0 << $p0', '$n0 | $p0')
        expected = b'Rtrue2' + b'3a\0ba\0ctrue12a\0ba\0ctrue'
        for label in ('binary', 'clean'):
            edited, _, _ = client.build(label, changed, modules=['numeric'])
            assert observe(edited / 'bin/program') == (0, expected, b'')
        for suffix, declarations in [('cpp', 'mixed x=2; mixed y=2.0; dynamic a=3; dynamic b=1;'),
                                     ('js', 'let x:mixed=2; let y:mixed=2.0; let a:dynamic=3; let b:dynamic=1;')]:
            code = declarations + ' if (x==y && a!=b) { echo a & 1, 1 << b; } return 0;'
            built, _, _ = client.build('binary-' + suffix, code, suffix=suffix)
            assert observe(built / 'bin/program') == (0, b'12', b'')
        print(client.name, 'checked binary operations passed', flush=True)
