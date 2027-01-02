"""BP03 fixed snapshots dominate moves and unwind before the frame is released."""
import argparse
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from frame_backing import trace_frame
from support import compile_case, verified_units


def source(count, mixed, unpaired):
    locals_ = ''.join(f'$x{i} Row<T>=$a;' for i in range(count))
    reads = '+'.join(f'count($x{i}->nodes)' for i in range(count))
    parameter = ', Box<T> $box' if mixed else ''
    arg = ',$b' if mixed else ''
    stage = '$y Box<T>=$box; echo leaf<T>($y);' if mixed else ''
    if unpaired:
        parameter, arg, stage = ', T $value', ',3', '$y T=$value;echo (int)$y;'
    return f"""
data struct Row<X> {{public string $filename;public vector<X> $nodes;}}
data struct Box<X> {{public buffer<X,128> $data;}}
function leaf<U>(const Box<U> &$x):int where U:Integer {{ return $x->data->initialized_count(); }}
function probe<T>(Row<T> $a, bool $fail{parameter}):int where T:Integer {{
    {locals_}
    {stage}
    try {{
        if ($fail) throw new Exception("stop");
        return {reads};
    }} finally {{echo $x0->filename,"|";}}
}}
$v vector<int>=[2];$a Row<int>={{filename:"managed filename longer than inline",nodes:$v}};
$z buffer<int,128>;$z->construct_next(2);$b Box<int>={{data:$z}};
try {{echo probe<int>($a,true{arg});}}catch(Exception $e){{echo $e->get_message(),"|";}}
echo probe<int>($a,false{arg});
"""


def verify(sdk, mixed, unpaired, valgrind):
    with TemporaryDirectory(prefix='fixed-frame-') as tmp:
        folder = Path(tmp)
        compile_case(folder, sdk, source(43, mixed, unpaired))
        ir = '\n'.join(verified_units(folder / '.scpp/debug/compiler/generated').values())
        body, = re.findall(r'^define i64 @fn_g\.probe\([^\n]*\{\n(.*?)^\}', ir, re.M | re.S)
        offsets = re.findall(r'getelementptr i8, ptr %frame.fixed, i64 (\d+)', body)
        if list(map(int, offsets)) != list(range(0, 2088 if unpaired else 2064, 24)):
            raise AssertionError(offsets)
        name = ('1' if mixed else '3' if unpaired else '') + 'managed filename longer than inline|'
        expected = name + 'stop|' + name + '43'
        size = 3096 if mixed else 2088 if unpaired else 2064
        trace_frame(ir, expected, f'alloc {size}\nfree\n' * 2, all_units=True,
                    failure=('', f'alloc {size}\nallocation_failed\n'))
        if valgrind:
            exe = folder / 'build/debug' / folder.name
            run = subprocess.run(['valgrind', '--quiet', '--leak-check=full', '--errors-for-leak-kinds=all',
                                  '--error-exitcode=98', exe], capture_output=True, text=True, timeout=30)
            if (run.returncode, run.stdout, run.stderr) != (0, expected, ''):
                raise AssertionError(run)
        print(size, expected)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument('--mixed', action='store_true')
    mode.add_argument('--unpaired', action='store_true')
    parser.add_argument('--valgrind', action='store_true')
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.mixed, args.unpaired, args.valgrind)
