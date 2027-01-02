"""BP02.4 pending results, failed publication and managed carrier cleanup."""
from pathlib import Path
import sys
import subprocess
from tempfile import TemporaryDirectory

from support import compile_case, verified_units


PENDING = """
function maybe<T>(T $x,bool $ok):?T where T:Integer {
    try {if (!$ok) return null;return $x;}
    finally {echo "N"; $x=(T)9;}
}
function checked<T>(T $x,bool $ok):result<T> where T:Integer {
    try {if (!$ok) return new Exception("bad");return $x;}
    finally {echo "C"; $x=(T)9;}
}
function pending<T>(T $x):?T where T:Integer {
    try {return $x;} finally {echo "F";throw new Exception("stop");}
}
function observe<T>(T $x):void where T:Integer {
    $error=checked<T>($x,false);
    if (!is_success($error)) echo $error->error()->get_message();
}
$zero int8=maybe<int8>(0,true);
echo $zero;
$none=maybe<uint32>(4294967295,false);
if (isset($none)) return 1;
$max uint32=checked<uint32>(4294967295,true);
echo $max;
observe<int16>(0);
$held ?int8=(int8)7;
try {$held=pending<int8>(2);}catch(Exception $e){echo $e->get_message(),(int)$held;}
"""
MANAGED = """
class Item {
    public int $n=7;
    public function __destruct(){echo "D",$this->n;}
}
function wrap<T>(T $x,bool $cancel):?vector<T> where T:Element {
    $items vector<T>=[$x];
    try {return move($items);}
    finally {echo "F";if ($cancel) throw new Exception("cancel");}
}
function transit<U>(U $x,bool $cancel):?vector<U> where U:Element {
    return wrap<U>($x,$cancel);
}
function exercise():void {
    $live=transit<Item>(new Item(),false);
    try {$live=transit<Item>(new Item(),true);}
    catch(Exception $e){echo $e->get_message(),$live[0]->n;}
    $saved=$live;
    $live=null;
    echo $saved[0]->n;
}
exercise();
"""


def verify(sdk, source, expected, valgrind):
    with TemporaryDirectory(prefix='carrier-life-') as tmp:
        folder = Path(tmp)
        compile_case(folder, sdk, source)
        verified_units(folder / '.scpp/debug/compiler/generated')
        command = [folder / 'build/debug' / folder.name]
        if valgrind:
            command = ['valgrind', '--quiet', '--leak-check=full', '--errors-for-leak-kinds=all',
                       '--error-exitcode=98', *command]
        result = subprocess.run(command, capture_output=True, timeout=15)
        if (result.returncode, result.stdout, result.stderr) != (0, expected.encode(), b''):
            raise AssertionError((expected, result))
        print(expected)


if __name__ == '__main__':
    sdk = Path(sys.argv[1]).resolve()
    nested = """
function nest<T>(T $x):int where T:Integer {
    $v vector<T>=[$x];
    $a vector<vector<T>>=[$v];
    return (int)$a[0][0];
}
echo nest<int>(7);
"""
    verify(sdk, nested, "7", "--valgrind" in sys.argv)
    for source, expected in ((PENDING, 'N0NC4294967295CbadFstop7'), (MANAGED, 'FFD7cancel77D7')):
        verify(sdk, source, expected, '--valgrind' in sys.argv)
