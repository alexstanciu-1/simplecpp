"""Compare actual emitted append paths on dev002 after measure.py --destinations.

Arguments: fresh output, measurements, reference checkout. The disposable C++
rewrite used to motivate this change remains in the Goal 13 commit.
"""
import time
import json
import os
from pathlib import Path
import shutil
import sys

sys.path.insert(0, 'experiments/generic_visibility')
from run import build, execute, measure, root, run

measurements = Path(sys.argv[2]).resolve()
reference = Path(sys.argv[3]).resolve()
for driver in ('cpp.o', 'llvm.o'):
    shutil.copy(measurements / driver, root / driver)

def probe(count, backend):
    app = root / f'input{backend}{count}'
    shutil.copytree(measurements / 'input', app)
    if count > 1:
        main = app / 'main.phs'
        text = main.read_text()
        start = text.index('append_value<NarrowCode>')
        end = text.index('return $x;', start)
        main.write_text(text[:start] + f'''for($i=0;$i<{count};$i++){{
        append_value<NarrowCode>($v,$tag);
    }}
    for($i=0;$i<{count};$i++){{
        if($v[$i]!==$tag){{return -1;}}
    }}
    ''' + text[end:])
    keys = [f'split-{backend}-{mode}{count}-plain' for mode in ('oldvisible', 'visible')]

    def compile_one(key, iteration):
        mode = key.split('-')[2]
        dest = root / ('split' + backend + mode)
        tool = (reference if mode.startswith('old') else Path('.')) / 'compiler/tools/lowered_ir.php'
        env = dict(os.environ, SCPP_GENERIC_VISIBILITY='visible')
        if mode.startswith('old'):  # Historical checkout only.
            env['SCPP_SHARED_GENERICS'] = 'unified'
        start = time.perf_counter()
        stats = json.loads(run(['php', tool, backend, app / 'module.json', dest], env=env))
        php = (time.perf_counter() - start) * 1000
        native = build(key)
        return [php, stats['total_ns'] / 1e6, stats['process_peak_bytes'], *native, php + native[-1]]

    compile_times = measure(keys, compile_one, 9)
    sizes = {k: build(k, True)[:4] for k in keys}
    runs = measure(keys, lambda k, i: execute(k, i + 1), 33)
    print(json.dumps(dict(count=count, compile=compile_times, sizes=sizes, runs=runs)), flush=True)


for length in (1, 32):
    for target in ('cpp', 'llvm'):
        probe(length, target)
