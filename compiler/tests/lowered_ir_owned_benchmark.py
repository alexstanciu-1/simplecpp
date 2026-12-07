"""Measure the 128-function Category 5 batch. Run the sustained benchmark on dev002."""
from pathlib import Path
from statistics import median
import argparse
import json
import os
import subprocess
import tempfile

from lowered_ir_native_phases import measure

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', default='php')
parser.add_argument('--rounds', type=int, default=9)
parser.add_argument('--native-builds', type=int, default=3)
args = parser.parse_args()
root = Path(__file__).resolve().parents[2]
native = root / 'compiler/05_backend/emit_llvm/native'
modes = ['current-cpp', 'cpp', 'llvm']


def emit(mode, source, out):
    r = subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, source, out], check=True,
                       stdout=subprocess.PIPE, cwd=root, env={**os.environ, 'XDEBUG_MODE': 'off'})
    return json.loads(r.stdout)


with tempfile.TemporaryDirectory() as tmp:
    work = Path(tmp)
    project = work / 'source'
    project.mkdir()
    (project / 'model.phs').write_text('struct Seat { public int $n=3; }\n'
                                      'function label(string $s,int $i):string {return "$s:$i";}')
    # Each call constructs and locks an owner, copies its strong handle, formats a
    # heap string in a foreign unit and returns a checksum based on both values.
    for unit in range(8):
        functions = []
        for i in range(unit * 16, (unit + 1) * 16):
            functions.append(f'function item{i}(int $count):int {{'
                             '$seat=new Seat(); $watch=weak($seat); $copy=lock($watch);'
                             f'$copy->n={i}; $s string=str_repeat("A\\0B",$count); '
                             '$result string=label($s,$seat->n); return strlen($result);}')
        (project / f'items{unit}.phs').write_text('\n'.join(functions))
    (project / 'main.phs').write_text('$count=cli_argc()+15; $sum=0;\n' +
                                     '\n'.join(f'$sum+=item{i}($count);' for i in range(128)) +
                                     '\nif ($sum === 6546) {return 17;} if ($sum === 6930) {return 18;} return 99;')
    samples = {mode: [] for mode in modes}
    for i in range(args.rounds + 1):
        for mode in modes[i % 3:] + modes[:i % 3]:
            receipt = emit(mode, project, work / mode)
            if i:
                samples[mode].append(receipt)
    for mode, rows in samples.items():
        print('backend', mode, json.dumps({k: median(row[k] for row in rows) for k in rows[0]}), flush=True)
    for i in range(args.native_builds):
        measure(project, work, modes[i % 3:] + modes[:i % 3], emit, 'clang++-18',
                root / 'build/clang/libscpp_runtime.a', root,
                [native / n for n in ('entry.cpp', 'cleanup.cpp', 'owners.cpp')], expected_exits=(17, 18))
