"""K-B checked binary operations. Run as for boxed_conversions.py."""
from pathlib import Path
import sys
import tempfile

from fields import clients, observe


def program():
    source = ['''
function change(mixed &$x):mixed { echo "R"; $x = 2; return 1; }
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
        for bad in ('$x == 1', '$x != null', '$x == $y', '$x & 1.0', '$x + "a"'):
            client.build('binary', '$x mixed=2; $y dynamic=3; $z=' + bad + ';', error='Unsupported boxed binary')
        out, report, paths = client.build('binary', program(), modules=['numeric'])
        verify(out / 'bin/program')
        if sanitized:
            verify(client.instrument(out, paths, sanitized))
        print(client.name, 'checked binary operations passed', flush=True)
