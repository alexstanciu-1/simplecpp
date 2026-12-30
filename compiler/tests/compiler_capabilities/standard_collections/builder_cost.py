"""On demand. Build in fields.py's WORK, then measure the printed directory on an idle core."""
import json
from pathlib import Path
import statistics
import sys
import tempfile
import time

from fields import clients
from run import FLAGS, ROOT, TARGETS, run

COUNT = 200000
SOURCE = r'''
$args=cli_arguments();
$part="0123456789abcdef";
$sum=0;
if ($args[1]==="text") {
    for ($i=0; $i<ITERATIONS; ++$i) {
        $b=text_builder_create();
        text_builder_reserve_bytes($b,64);
        for ($j=0; $j<4; ++$j) { text_builder_append_string($b,$part); }
        $sum+=strlen(text_builder_to_string($b));
    }
} else if ($args[1]==="parts") {
    for ($i=0; $i<ITERATIONS; ++$i) {
        $p=string_parts_builder_create();
        string_parts_builder_reserve($p,4);
        for ($j=0; $j<4; ++$j) { string_parts_builder_append_string($p,$part); }
        $sum+=strlen(string_parts_builder_to_string($p));
    }
} else {
    for ($i=0; $i<ITERATIONS; ++$i) { $sum+=strlen(str_repeat($part,4)); }
}
echo $sum;
return 0;
'''.replace('ITERATIONS', str(COUNT))


def build(work):
    trial = Path(tempfile.mkdtemp(prefix='builder-cost-', dir=work))
    print(trial, flush=True)
    app = trial / 'app'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True, sources=['main.phs'])))
    (app / 'main.phs').write_text(SOURCE)
    cfg = trial / 'native.json'
    cfg.write_text(json.dumps(dict(cxx='clang++', runtime_provider='native-reference',
                                    flags=[*FLAGS, '-I', str(ROOT / 'runtime/generated/public')])))
    for mode in TARGETS:
        out = trial / ('reference-' + mode)
        run('php', 'compiler/main.php', 'build', app, ROOT / 'build/clang/native-layout/facts.json',
            out / 'gen', out / 'bin', cfg, '--ir-' + mode)
    for client, _ in clients(work, trial):
        client.build('cost', SOURCE)


def measure(trial):
    programs = sorted(trial.glob('*/bin/program')) + sorted(trial.glob('*/*-cost/bin/program'))
    assert len(programs) == 6
    for workload in ('text', 'parts', 'repeat'):
        samples = {p: [] for p in programs}
        for i in range(8):
            for program in programs[i % 6:] + programs[:i % 6]:
                start = time.perf_counter_ns()
                result = run(program, workload)
                elapsed = time.perf_counter_ns() - start
                assert (result.stdout, result.stderr) == (str(64 * COUNT), '')
                if i:
                    samples[program].append(elapsed / COUNT)
        for program, values in samples.items():
            print(workload, program.parents[1].name, round(statistics.median(values), 2), 'ns/op')


if __name__ == '__main__':
    (measure if '--measure' in sys.argv else build)(Path(sys.argv[1]).resolve())
