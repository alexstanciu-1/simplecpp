"""On dev002 after measure.py --destinations. Arguments: fresh output, measurements, reference checkout.

Isolate the cost of the general copy operation on a widened enum. Only rewrite the
disposable C++ fixture. Nothing here changes the emitter or general alias rules.
"""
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
modes = ['oldvisible', 'visible', 'fresh']


def try_fresh(directory):
    edits = 0
    for file in sorted(directory.rglob('*.cpp')):
        source = file.read_text()
        lines = [line for line in source.splitlines() if '->append_copy(v0)' in line]
        if len(lines) != 1 or 'stride0->stride' not in source or 'd0->stride' not in source:
            raise ValueError(f'Unexpected append fixture in {file}')
        line = lines[0]
        receiver = line.strip().split('->append_copy')[0]
        # Only the widened input is already a private word and cannot alias a growing vector.
        candidate = f'''    if (stride0->stride != d0->stride) {{
        auto* storage = {receiver};
        __builtin_memcpy(storage->fresh_slot(stride0->stride), v0, stride0->stride);
        storage->finish_append();
    }} else {{
{line}
    }}'''
        file.write_text(source.replace(line, candidate))
        edits += 1
    if edits != 2:
        raise ValueError('Expected visible caller and definition units')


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
    keys = []
    for mode in (modes if backend == 'cpp' else modes[:2]):
        name = f'{mode}{count}'
        keys.append(f'split-{backend}-{name}-plain')
        dest = root / ('split' + backend + name)
        if mode == 'fresh':
            shutil.copytree(root / f'splitcppvisible{count}', dest)
            try_fresh(dest)
        else:
            tool = (reference if mode == 'oldvisible' else Path('.')) / 'compiler/tools/lowered_ir.php'
            env = dict(os.environ, SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='visible')
            run(['php', tool, backend, app / 'module.json', dest], env=env)
    compile_times = measure(keys, lambda k, i: build(k), 9)
    sizes = {k: build(k, True)[:4] for k in keys}
    runs = measure(keys, lambda k, i: execute(k, i + 1), 33)
    print(json.dumps(dict(count=count, compile=compile_times, sizes=sizes, runs=runs)), flush=True)


for length in (1, 32):
    for target in ('cpp', 'llvm'):
        probe(length, target)
