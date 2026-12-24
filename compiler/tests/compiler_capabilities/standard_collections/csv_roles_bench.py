"""Run from each wide checkout with one installed SDK pin and a disposable work directory.

    taskset -c 6 python3 -B csv_roles_bench.py SDK_GENERATION WORK

The loop includes buffered file writes and cleanup. Count scalar operator new
separately. Verify every output byte outside the timed interval.
"""
from pathlib import Path
import statistics
import sys
import time

from run import Client, FLAGS, ROOT, TARGETS, run
from text_roles_bench import DRIVER


ROW = b'alpha,"beta,gamma","he said ""hi""",' + b'z' * 64 + b'\n'
SOURCE = r'''
$h file_stream = fopen("rows.csv","wb");
$fields vector<string> = ["alpha","beta,gamma","he said \"hi\"","''' + 'z' * 64 + r'''"];
for ($i = 0; $i < 50000; ++$i) {
    $n int = fputcsv($h,$fields);
    if ($n !== ''' + str(len(ROW)) + r''') {return 1;}
}
if (!fclose($h)) {return 2;}
return 0;
'''
COUNTER = DRIVER.split('DECLARATIONS')[0] + r'''
extern "C" int __real_main(int, char**);
extern "C" int __wrap_main(int argc, char** argv) {
    calls = bytes = 0;
    int status = __real_main(argc, argv);
    printf("%zu %zu\n", calls, bytes);
    return status;
}
'''


def probe(root, sdk, target):
    base = root/target
    (base/'app').mkdir(parents=True)
    for name in ('compiler', 'tools'):
        (base/name).symlink_to(ROOT/name, target_is_directory=True)
    client = Client(base, base, sdk, target)
    out, _, paths = client.build('csv', SOURCE, modules=('io',))
    program = out/'bin/program'
    expected = ROW * 50000
    samples = []
    for _ in range(10):
        start = time.monotonic_ns()
        run(program, cwd=base)
        samples.append((time.monotonic_ns() - start)/50000)
        assert (base/'rows.csv').read_bytes() == expected
    counter = base/'counter.cpp'
    counter.write_text(COUNTER)
    if target == 'llvm':
        paths += [sdk/'independent.a', sdk/'libscpp_llvm_support.a']
    run('clang++', *FLAGS, '-DCOUNT', '-Wl,--wrap=main,--wrap=_Znwm', counter,
        *(out/'bin').rglob('*.o'), '-Wl,--start-group', *dict.fromkeys(paths),
        '-Wl,--end-group', '-o', base/'count')
    counts = run(base/'count', cwd=base).stdout.split()
    assert (base/'rows.csv').read_bytes() == expected
    print(target, 'ns/row', statistics.median(samples[1:]), 'new/row, bytes/row',
          [int(value)/50000 for value in counts], 'exe', program.stat().st_size, flush=True)


if __name__ == '__main__':
    for backend in TARGETS:
        probe(Path(sys.argv[2]).resolve(), Path(sys.argv[1]).resolve(), backend)
