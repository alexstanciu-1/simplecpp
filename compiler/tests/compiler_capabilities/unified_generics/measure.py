"""From root on dev002. Arguments are a fresh output directory and reference checkout."""
import csv
import json
import os
from pathlib import Path
import shutil
import sys
import time

sys.path.insert(0, 'experiments/generic_visibility')
from run import build, cc, execute, measure, root, run, source_manifest, src

records = '--records' in sys.argv
here = Path(__file__).parent
callbacks = '--callbacks' in sys.argv
methods = '--methods' in sys.argv
destinations = '--destinations' in sys.argv
tables = '--tables' in sys.argv
composition = methods or destinations or tables or '--composition' in sys.argv
if composition:
    here = here.parent / 'unified_composition'
if callbacks:
    here = here.parent / 'unified_callbacks'
if records:
    here = here.parent / 'unified_records'
app = root / 'input'
app.mkdir()
for name in json.loads((here / 'module.json').read_text())['sources'] + ['module.json']:
    shutil.copy(here / name, app / name)
workload = 'workload.inc'
for enabled, operations, main in [
    (methods, 'methods.inc', 'method_workload.inc'),
    (destinations, 'destination_ops.inc', 'destination_workload.inc'),
    (tables, 'table_ops.inc', 'table_workload.inc'),
]:
    if enabled:
        manifest = app / 'module.json'
        data = json.loads(manifest.read_text())
        data['dependencies'] = {'runtime': {'modules': ['numeric']}}
        manifest.write_text(json.dumps(data))
        shutil.copy(here / operations, app / 'ops.phs')
        workload = main
        break
shutil.copy(here / workload, app / 'main.phs')
specialized = source_manifest(app, 'spec')
keys = []
for backend in ['cpp', 'llvm']:
    run(cc + (['-DCPP'] if backend == 'cpp' else []) + ['-c', src / 'driver.cpp', '-o', root / (backend + '.o')])
    for route in ['spec', 'old', 'oldvisible', 'shared', 'visible']:
        keys.append(f'split-{backend}-{route}-plain')

samples = []
def compile_one(key, iteration):
    _, backend, mode, _ = key.split('-')
    old = mode.startswith('old')
    compiler = Path(sys.argv[2] if old else '.') / 'compiler/tools/lowered_ir.php'
    policy = 'visible' if mode.endswith('visible') else 'shared'
    env = dict(os.environ, SCPP_GENERIC_VISIBILITY=policy)
    if old:  # Historical checkout only.
        env['SCPP_SHARED_GENERICS'] = 'unified' if callbacks or composition else '1'
    manifest = specialized if mode == 'spec' else app / 'module.json'
    dest = root / ('split' + backend + mode)
    start = time.perf_counter()
    m = json.loads(run(['php', compiler, backend, manifest, dest], env=env))
    wall = (time.perf_counter() - start) * 1000
    frontend, backend_ms, optimizer, link, native = build(key)
    result = [wall, m['total_ns'] / 1e6, m['process_peak_bytes'], native, wall + native, frontend, backend_ms, optimizer, link]
    samples.append([key, iteration, *result])
    return result

def timed(key, iteration):
    result = execute(key, iteration + 1)
    samples.append([key, iteration, *result])
    return result

compile_times = measure(keys, compile_one, 3)
sizes = {key: build(key, True) for key in keys}
times = measure(keys, timed, 11)
(root / 'samples.json').write_text(json.dumps(samples))
with (root / 'results.csv').open('w') as stream:
    writer = csv.writer(stream, lineterminator='\n')
    workloads = ('constant,read,constant_relay,relay,construct,through,branch,mixed,string_read' if records else
                 'constant,identity,constant_add,add,twice,twice_i32,branch,control,string_loop')
    if callbacks:
        workloads = 'predicate,identity,constant_lambda,borrow,map1,map8,flags8,lambda,flag'
    if composition:
        workloads = 'flag,true_arm,replace_constant,pair,replace,false_arm,bool_input,string_input,string_output'
    if methods:
        workloads = 'constant,read,i8_constant,i64,u32,int_lookup,branch,string_lookup,string_output'
    if destinations:
        workloads = 'constant,store,i8_constant,u32,relay,pair,append_tag,replace_tag,string_store'
    if tables:
        workloads = 'bool_read,int_read,u16_read,u32_insert_last,int_fixed,i32_relay,enum_replace,u32_method,string_replace'
    writer.writerow(('backend,mode,php_ms,lower_emit_ms,php_peak,native_ms,total_ms,frontend_ms,backend_ms,optimizer_ms,link_ms,emitted,ir,text,stripped,hot_calls,' + workloads).split(','))
    for key in sorted(keys):
        writer.writerow([*key.split('-')[1:3], *compile_times[key], *sizes[key][:4],
                         sum(v[0] for v in sizes[key][4].values()), *times[key]])
