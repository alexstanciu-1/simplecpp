"""BP03 heap-backed calls with disjoint copies, surviving results and exception cleanup."""
import argparse
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from support import compile_case, verified_units


SOURCE = """
function keep<T>(T $x):T {return $x;}
function relay<T>(T $x, bool $fail):T {
    $n=0;
    while ($n<3) {
        $copy T=keep<T>($x);
        ++$n;
    }
    $saved T=keep<T>($x);
    try {
        if ($fail) throw new Exception("stop");
    } finally {
        $last T=keep<T>($x);
        echo "F";
    }
    return keep<T>($saved);
}
$slots buffer<string,85>;
$slots->construct_next("first managed string longer than inline");
try { $discarded=relay<buffer<string,85>>($slots,true); }
catch(Exception $e) { echo $e->get_message(),"|"; }
$left=relay<buffer<string,85>>($slots,false);
$slots->clear();
echo $left->read_initialized(0);
"""


def verify(sdk, valgrind):
    with TemporaryDirectory(prefix='frame-lifetime-') as tmp:
        folder = Path(tmp)
        compile_case(folder, sdk, SOURCE)
        units = verified_units(folder / '.scpp/debug/compiler/generated')
        body, = re.findall(r'^define i64 @fn_g\.relay\([^\n]*\{\n(.*?)^\}', '\n'.join(units.values()), re.M | re.S)
        if body.count('call i64 @fn_g.keep(') != 4 or body.count('call void @free(') != 1:
            raise AssertionError('Expected four shared keep sites and one final frame release')
        cmd = [folder / 'build/debug' / folder.name]
        if valgrind:
            cmd = ['valgrind', '--quiet', '--leak-check=full', '--errors-for-leak-kinds=all',
                   '--error-exitcode=98', *cmd]
        run = subprocess.run(cmd, capture_output=True, timeout=30)
        expected = b'Fstop|Ffirst managed string longer than inline'
        if (run.returncode, run.stdout, run.stderr) != (0, expected, b''):
            raise AssertionError(run)
        print(run.stdout.decode())


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('--valgrind', action='store_true')
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.valgrind)
