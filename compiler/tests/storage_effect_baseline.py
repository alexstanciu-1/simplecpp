"""Reproduce the NG01 and NG02 boundaries on a staged Runtime 2 compiler."""
import argparse
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

from writable_projections import verify_ir


MODEL = """
struct Slot { public int $n=1; }
class Session { public vector<Slot> $rows; }
$x Slot;
$s=new Session();
$s->rows[]=$x;
"""
HELPERS = """
function two():int {return 2;}
function wrap():int {return two();}
"""


def cases():
    for name, body, error in [
        ('direct', '$s->rows[0]->n=two();', None),
        ('saved', '$n=wrap(); $s->rows[0]->n=$n;', None),
        ('wrapper', '$s->rows[0]->n=wrap();', None),
    ]:
        yield name, HELPERS + MODEL + body + 'echo $s->rows[0]->n;', b'2', error
    for name, body in [
        ('while', 'while ($item->n<3) {$item->n++;}'),
        ('for', 'for ($i=0;$i<2;$i++) {$item->n++;}'),
        ('nested', 'foreach ($steps as $step) {$item->n+=$step;}'),
        ('handler', 'try {$item->n++;} finally {$item->n++;}'),
    ]:
        for root, target in [('local', '$a'), ('field', '$s->rows')]:
            setup = '$a vector<Slot>=[$x];' if root == 'local' else ''
            if name == 'nested':
                setup += '$steps vector<int>=[1,1];'
            loop = f'foreach ({target} as &$item) {{{body}}} echo {target}[0]->n;'
            yield name + '_' + root, MODEL + setup + loop, b'3', None
    yield 'unrolled', MODEL + '''
foreach ($s->rows as &$item) {$item->n++; $item->n++;}
echo $s->rows[0]->n;''', b'3', None


def check(sdk, source, output, error):
    with TemporaryDirectory(prefix='storage-baseline-') as tmp:
        folder = Path(tmp)
        (folder / 'module.json').write_text('{"name":"app","general_api":true}')
        (folder / 'main.phs').write_text(source + '\nreturn 8;')
        result = subprocess.run([sdk / 'scpp', 'run', folder], capture_output=True, timeout=60)
        if error:
            if result.returncode != 1 or result.stdout or error.encode() not in result.stderr:
                raise AssertionError(f'Expected {error!r}, got {result}')
        else:
            if (result.returncode, result.stdout, result.stderr) != (8, output, b''):
                raise AssertionError(result)
            verify_ir(folder)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=[name for name, *_ in cases()])
    args = parser.parse_args()
    os.environ['XDEBUG_MODE'] = 'off'
    for name, source, output, error in cases():
        if not args.case or args.case == name:
            print(name, flush=True)
            check(args.sdk.resolve(), source, output, error)
