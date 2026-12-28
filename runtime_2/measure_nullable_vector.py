"""Matched ordinary vector throughput and isolated reserved-header presence measurements."""
import argparse
import json
import os
from pathlib import Path
import re
import statistics
import subprocess
import time


VECTOR = '''
function total(int $n):int {
    INIT
    PRESENCE_CHECK
    $v->reserve($n);
    for($i=0;$i<$n;$i++) {$v[]=$i;}
    $sum=0;for($i=0;$i<$n;$i++) {$sum+=$v[$i];}
    return $sum;
}
echo total(COUNT);
'''
PROBE = '''
@format = private constant [5 x i8] c"%ld\\0A\\00"
@slots = private global [2 x [2 x i64]] [[2 x i64] [i64 0, i64 0], [2 x i64] [i64 0, i64 1]], align 8
declare i1 @probe(ptr)
declare i32 @printf(ptr, ...)
define i32 @main() {
entry:
  br label %loop
loop:
  %i = phi i64 [0, %entry], [%next, %loop]
  %sum = phi i64 [0, %entry], [%total, %loop]
  %choice = and i64 %i, 1
  %slot = getelementptr [2 x [2 x i64]], ptr @slots, i64 0, i64 %choice
  %present = call i1 @probe(ptr %slot)
  %weight = zext i1 %present to i64
  %total = add i64 %sum, %weight
  %next = add i64 %i, 1
  %done = icmp eq i64 %next, COUNT
  br i1 %done, label %finish, label %loop
finish:
  call i32 (ptr, ...) @printf(ptr @format, i64 %total)
  ret i32 0
}
'''
FLAG = '''
define i1 @probe(ptr %slot) {
  %address = getelementptr i8, ptr %slot, i64 8
  %flag = load i64, ptr %address, align 8
  %present = icmp eq i64 %flag, 0
  ret i1 %present
}
'''
COUNT_ALLOCATIONS = '''
@count = private global i64 0
@fmt = private constant [5 x i8] c"%ld\\0A\\00"
@llvm.global_dtors = appending global [1 x {i32,ptr,ptr}] [{i32,ptr,ptr} {i32 65535,ptr @report, ptr null}]
declare ptr @__real_malloc(i64)
declare i32 @dprintf(i32,ptr,...)
define ptr @__wrap_malloc(i64 %bytes) {
  %old = load i64, ptr @count
  %next = add i64 %old, 1
  store i64 %next, ptr @count
  %p = call ptr @__real_malloc(i64 %bytes)
  ret ptr %p
}
define internal void @report() {
  %n = load i64, ptr @count
  call i32 (i32,ptr,...) @dprintf(i32 2, ptr @fmt, i64 %n)
  ret void
}
'''


def build_vector(stage, out, program):
    app = out/'app'
    app.mkdir(parents=True)
    (app/'module.json').write_text(json.dumps(dict(name='app', sources=['main.phs'], general_api=True)))
    (app/'main.phs').write_text(program)
    config = out/'config.json'
    config.write_text(json.dumps(dict(runtime_provider='runtime_2', runtime_sources=['collections'],
                                     cxx='clang', flags=['-O1'], cache=str(out/'cache'))))
    command = [os.getenv('PHP', 'php'), stage/'compiler/main.php', 'build', app,
               stage/'compiler/metadata/linux-x86_64.json', out/'gen', out/'bin', config, '--ir-llvm']
    timing = dict()
    for label in ('cold', 'warm'):
        start = time.perf_counter_ns()
        with (out/f'{label}.json').open('w') as log:
            subprocess.run(command, stdout=log, check=True, env={**os.environ, 'XDEBUG_MODE':'off'})
        timing[label] = (time.perf_counter_ns()-start)/1e6
        report = json.loads((out/f'{label}.json').read_text())['native']
        assert not report['cpp_objects']
        if label == 'warm':
            assert not report['compiled'] and not report['linked']
    return Path(report['executable']), sorted((out/'gen').glob('llvm-*.ll')), timing


def time_pair(binaries, count, samples, expected):
    timings = {kind:[] for kind in binaries}
    for index in range(samples+1):
        pair = list(binaries.items())
        start_index = index % len(pair)
        pair = pair[start_index:] + pair[:start_index]
        if index // len(pair) % 2:
            pair.reverse()
        for label, exe in pair:
            start = time.perf_counter_ns()
            assert int(subprocess.check_output([exe], timeout=30)) == expected
            elapsed = time.perf_counter_ns()-start
            if index:
                timings[label].append(elapsed/count)
    return {key:dict(min=min(t), median=statistics.median(t), max=max(t), samples=t) for key,t in timings.items()}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('out', type=lambda path: Path(path).resolve(), help='fresh output directory')
    parser.add_argument('--baseline', type=lambda path: Path(path).resolve(), help='optional staged reference compiler for plain controls')
    parser.add_argument('--iterations', type=int, default=1000000)
    parser.add_argument('--presence-iterations', type=int, default=16000000)
    parser.add_argument('--samples', type=int, default=12)
    args = parser.parse_args()
    if args.iterations < 1 or args.presence_iterations < 2 or args.presence_iterations % 2 or args.samples < 1:
        parser.error('positive sample counts and an even presence loop count are required')
    args.out.mkdir()
    wrapper = args.out/'count.ll'
    wrapper.write_text(COUNT_ALLOCATIONS)
    stage = Path(__file__).resolve().parent
    vectors, summary = {}, dict(throughput_build_ms={}, allocation_calls={})
    expected = args.iterations*(args.iterations-1)//2
    for label, root, optional in [('plain',stage,False),('nullable',stage,True)] + (
            [('checkpoint',args.baseline,False)] if args.baseline else []):
        run = args.out/label
        initial = '$plain vector<int>; $v ?vector<int> = move($plain);' if optional else '$v vector<int>;'
        program = VECTOR.replace('INIT',initial).replace('PRESENCE_CHECK','if(!isset($v)) return -1;' if optional else '').replace('COUNT',str(args.iterations))
        exe, ir, build_ms = build_vector(root, run, program)
        vectors[label] = exe
        summary['throughput_build_ms'][label] = build_ms
        counted = run/'counted'
        subprocess.run(['clang','-O1','-Wno-override-module',*ir,wrapper,'-Wl,--wrap=malloc','-o',counted],check=True)
        observed = subprocess.run([counted],capture_output=True,check=True,text=True,timeout=30)
        assert int(observed.stdout)==expected, observed
        summary['allocation_calls'][label] = int(observed.stderr)
        if optional:
            app = next(p.read_text() for p in ir if 'define i32 @main(' in p.read_text())
            emitted, = re.findall(r'define internal i1 @nullable\.[\w.]+\.present\(ptr %slot\) \{\n.*?\n\}', app, re.S)
            reserved_probe = re.sub(r'define internal i1 @nullable\.[\w.]+\.present', 'define i1 @probe', emitted)+'\n'
    assert set(summary['allocation_calls'].values()) == {1}, summary
    summary['vector_ns_per_element'] = time_pair(vectors,args.iterations,args.samples,expected)

    loop = args.out/'probe.ll'
    loop.write_text(PROBE.replace('COUNT',str(args.presence_iterations)))
    probes = {}
    for label,body in [('flag',FLAG),('reserved',reserved_probe)]:
        helper = args.out/(label+'.ll')
        helper.write_text(body)
        exe = args.out/('presence-'+label)
        # Independent translation units keep both probe calls equally opaque to the driver.
        subprocess.run(['clang','-O1','-Wno-override-module',loop,helper,'-o',exe],check=True)
        probes[label] = exe
    summary['presence_ns_per_check'] = time_pair(probes,args.presence_iterations,args.samples,args.presence_iterations//2)
    report = json.dumps(summary,indent=2)
    (args.out/'report.json').write_text(report+'\n')
    print(report)


if __name__ == '__main__':
    main()
