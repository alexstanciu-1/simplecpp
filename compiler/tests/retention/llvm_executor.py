"""Goal III. Build scpp_llvm_executor first. Run --measure only on dev002."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import signal
import statistics
import subprocess as sp
import tempfile
import threading
import time

from llvm_native import Build, FLAGS, ROOT, command

WORKER = ROOT/'build/clang/scpp_llvm_executor'
ARMS = ('clang', 'threaded')


def batch_checks(work):
    good = work/'good input.ll'
    good.write_text('define i64 @answer(){ret i64 42}\n')
    bad = work/'bad.ll'
    bad.write_text('illegal')
    items = []
    for i, path in enumerate([good, bad, work/'last.ll']):
        path.touch()
        temp = work/f'stage {i}'
        temp.touch()
        items.append([str(path), str(temp)])
    def send(units, status, **changes):
        request = dict(version=1, lanes=1, level=2, functions=False, data=False, pie=True, units=units)
        request.update(changes)
        run = sp.run([WORKER], input=json.dumps(request), text=True, capture_output=True, timeout=15)
        assert run.returncode == status, run
        if status != 2:
            return json.loads(run.stdout)
    send(items, 2, version=2)
    send(items, 2, level=4)
    send(items, 2, lanes=0)
    send([items[0], [str(bad), items[0][1]]], 2)
    send([[str(good), str(good)]], 2)
    assert not Path(items[0][1]).stat().st_size
    rows = send(items, 3)
    assert [r['status'] for r in rows] == ['ok','error','cancelled'] and 'bad.ll' in rows[1]['diagnostic']
    assert Path(items[0][1]).read_bytes().startswith(b'\x7fELF')
    assert all(not Path(out).stat().st_size for _, out in items[1:])
    bad.write_text('target triple = "aarch64-unknown-linux-gnu"\n')
    assert 'incompatible' in send([items[1]], 3)[0]['diagnostic']


def configure(b, arm, jobs=8):
    b.options.update(llvm_executor=arm, jobs=jobs, link_flags=['-fuse-ld=lld', '-Wl,--gc-sections'])


def switching(work):
    b = Build(work/'switch', {'main.phs':'echo f(6);return 0;', 'f.phs':'function f(int $x):int{return $x*7;}'})
    try:
        configure(b, 'clang')
        b.check(42, 2, True)
        configure(b, 'threaded')
        b.check(42, 2, True)
        configure(b, 'threaded', 1)
        b.check(42, 0, False)
        configure(b, 'clang')
        b.check(42, 0, True)
        configure(b, 'threaded')
        for opt in ['-g', '-Os', '-march=x86-64']:
            b.options['flags'] = FLAGS+[opt]
            b.check(42, failure='Unsupported threaded LLVM option')
        for i in range(4):
            b.options['flags'] = [*FLAGS, f'-O{i}', '-fPIC', '-ffunction-sections', '-fdata-sections']
            for arm in ARMS:
                configure(b, arm)
                b.check(42, 2, True)
                b.check(42, 0, False)
    finally:
        b.close()


def sources(size, mixed):
    code = {}
    calls = []
    for i in range(size):
        if mixed and i % 8 == 0:
            text = f'struct Cell{i} {{ public int $n = 0; }}\n'
            for j in range(8):
                name = f'part{i}' if j == 0 else f'more{i}x{j}'
                text += (f'function {name}(int $x): int {{ $a shared<Cell{i}> = new Cell{i}(); '
                         f'$a->n = $x * 3 + {i+j}; $w = weak($a); $b = lock($w); return $b->n; }}\n')
        else:
            text = f'function part{i}(int $x):int {{return $x*3+{i};}}\n'
        code[f'p{i}.phs'] = text
        calls.append(f'$s += part{i}(7);')
    main = '$s = 0;'+''.join(calls)+'echo $s;return 0;'
    return {'main.phs':main+code.pop('p0.phs'), **code}


def expected(size):
    return size*21+size*(size-1)//2


def children(pid):
    return Path(f'/proc/{pid}/task/{pid}/children').read_text().split()


def interrupt(work):
    b = Build(work/'kill', {'main.phs':'echo 1;return 0;'})
    try:
        configure(b, 'threaded', 1)
        b.check(1, 1, True)
        from llvm_emission import module
        module(b.app, sources(64, True))
        b.p.stdin.write('run\n')
        b.p.stdin.flush()
        deadline = time.monotonic()+15
        while time.monotonic() < deadline:
            pid = next((p for p in children(b.p.pid) if Path(f'/proc/{p}/exe').resolve() == WORKER), None)
            if pid:
                os.kill(int(pid), signal.SIGKILL)
                break
            time.sleep(.002)
        else:
            raise AssertionError('missing executor')
        row = json.loads(b.p.stdout.readline())
        assert 'LLVM batch failed' in row['error'], row
        assert command(b.native/'program') == '1'
        assert not list((b.native/'llvm-objects').glob('.scpp-entry-*'))
        b.check(expected(64), 64, True, fresh=True)
    finally:
        b.close()


def monitor(pid, stop, peaks):
    # Direct object-producing children only. Exclude the persistent PHP host and the link driver.
    while not stop.wait(.005):
        rss = pss = 0
        for child in children(pid):
            try:
                proc = Path('/proc')/child
                args = (proc/'cmdline').read_bytes().split(b'\0')
                if args[0] != bytes(WORKER) and b'-c' not in args:
                    continue
                values = (proc/'smaps_rollup').read_text().splitlines()
                for line in values:
                    if line.startswith('Rss:'):
                        rss += int(line.split()[1])
                    if line.startswith('Pss:'):
                        pss += int(line.split()[1])
            except OSError:
                continue
        peaks[0] = max(peaks[0], rss/1024)
        peaks[1] = max(peaks[1], pss/1024)


def sample(work, arm, size, mixed, jobs, memory=False):
    with tempfile.TemporaryDirectory(dir=work) as temporary:
        b = Build(Path(temporary), sources(size, mixed))
        configure(b, arm, jobs)
        stop, peaks = threading.Event(), [0., 0.]
        thread = threading.Thread(target=monitor, args=(b.p.pid,stop,peaks))
        try:
            if memory:
                thread.start()
            row = b.check(expected(size), size, True)
            n = row['native']
            assert n['qualification_cached']
            record = json.loads((b.native/'llvm-current/build.json').read_text())
            objects = sum((b.native/name).stat().st_size for name in record['objects'])
            return [row['ns']/1e6, n['native_ms'], n['objects_ms'], n['link_and_publish_ms'],
                    objects, (b.native/'program').stat().st_size, *peaks, *n['worker_ms'].values()]
        finally:
            stop.set()
            if memory:
                thread.join()
            b.close()


def run_matrix(work):
    warm = Build(work/'warm', {'main.phs':'echo 1;return 0;'})
    configure(warm, 'clang')
    warm.check(1)
    warm.close()
    cases = [(size, mix, 8, False) for mix in [False, True] for size in [1,4,16,64,256]]
    cases += [(256, True, j, False) for j in [1,4,16]] + [(256, True, 8, True)]
    for size, mix, jobs, memory in cases:
        rows = {arm:[] for arm in ARMS}
        for i in range(3):
            for arm in (ARMS if i%2 == 0 else ARMS[::-1]):
                rows[arm].append(sample(work,arm,size,mix,jobs,memory))
        for arm in ARMS:
            print('memory' if memory else 'compile', arm, size, 'mixed' if mix else 'even', jobs,
                  *(round(statistics.median(col),2) for col in zip(*rows[arm])))



def runtime_pair(label, paths, args, expected_out):
    times = {arm:[] for arm in ARMS}
    for i in range(14):
        for arm in (ARMS if i%2 == 0 else ARMS[::-1]):
            start = time.perf_counter_ns()
            result = command(paths[arm], *args)
            ms = (time.perf_counter_ns()-start)/1e6
            assert result == expected_out, (label, arm, result[:120])
            if i >= 2:
                times[arm].append(ms)
    for arm in ARMS:
        print('runtime', label, arm, paths[arm].stat().st_size,
              *(round(f(times[arm]),3) for f in (min, statistics.median, max)))


def execute(work):
    for managed, count in [(False, 10000000), (True, 1000000)]:
        label = 'owner' if managed else 'scalar'
        code = sources(2, managed)
        part = code['main.phs'].split('return 0;')[1]
        code = {'main.phs':f'$s = 0; for ($i = 0; $i < {count}; $i++) {{ $s += part0($i); }} echo $s;return 0;',
                'part.phs':part}
        paths = {}
        for arm in ARMS:
            b = Build(work/(label+arm),code)
            try:
                configure(b,arm)
                b.check(3*count*(count-1)//2,2,True)
                paths[arm] = b.native/'program'
                files = list((b.native/'llvm-objects').glob('*.o'))
                assembly = []
                for obj in files:
                    text = command('llvm-objdump-18', '-d', '--no-show-raw-insn', obj)
                    assembly.append(text.split('Disassembly of section',1)[-1])
                print('assembly', label, arm, sum(p.stat().st_size for p in files),
                      hashlib.sha256(''.join(sorted(assembly)).encode()).hexdigest()[:16])
            finally:
                b.close()
        runtime_pair(label, paths, [], str(3*count*(count-1)//2))


def queue(work):
    # Run only in a scratch checkout configured with the filesystem module.
    app = ROOT/'examples/queue-report'
    main = (app/'main.phs').read_text().replace('isset($source)', 'is_success($source)')
    snapshot = work/'snapshot.txt'
    snapshot.write_text(((app/'snapshot.txt').read_text().rstrip()+'\n')*10000)
    paths = {}
    for arm in ARMS:
        b = Build(work/arm, {'main.phs':main})
        (b.app/'module.json').write_bytes((app/'module.json').read_bytes())
        try:
            configure(b, arm)
            b.config.write_text(json.dumps(b.options))
            report = b.run()['native']
            paths[arm] = b.native/'program'
            assert command(paths[arm], app/'snapshot.txt') == (app/'expected.txt').read_text()
            print('queue build',arm,report['objects_ms'],report['cpp_and_plan_ms'],report['link_and_publish_ms'])
        finally:
            b.close()
    runtime_pair('queue',paths,[snapshot],
                 'waiting 20000 running 10000 failed 30000 invalid 20000\npayments failures 20000\nmail failures 10000\n')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--quick', action='store_true')
    parser.add_argument('--measure', action='store_true')
    parser.add_argument('--execute', action='store_true')
    parser.add_argument('--queue', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-llvm-executor-') as tmp:
        work = Path(tmp)
        if args.execute:
            execute(work)
        elif args.queue:
            queue(work)
        elif args.measure:
            run_matrix(work)
        else:
            batch_checks(work)
            if args.quick:
                print('LLVM batch validation and cancellation passed')
                raise SystemExit(0)
            switching(work)
            interrupt(work)
            print('batch validation, cancellation, switching, O0-O3, worker interruption and retry passed')
