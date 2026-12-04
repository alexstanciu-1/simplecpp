"""Measure one BillingRun scalar-field edit and its reversal using an isolated generated model."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import time

parser = argparse.ArgumentParser(description=__doc__)
for name in ('compiler', 'model', 'work'):
    parser.add_argument(name, type=Path)
args = parser.parse_args()
compiler, original, work = (p.resolve() for p in (args.compiler, args.model, args.work))
work.mkdir()
model, cpp, native = (work / name for name in ('model', 'cpp', 'native'))
shutil.copytree(original, model)
config = work / 'toolchain.json'
config.write_text(json.dumps(dict(cxx='clang++', jobs=10, flags=[
    '-std=c++23', '-stdlib=libc++', '-O2', '-I', str(compiler/'runtime/generated/public')])))
source = model/'BillingRun.phs'
saved = source.read_text()
old = '  public ?int $Id;'
assert saved.count(old) == 1
changed = saved.replace(old, old + '\n  public int $CompileProbe = 17;')
results = {}


def snapshot():
    return {str(p.relative_to(cpp)): hashlib.sha256(p.read_bytes()).hexdigest()
            for p in cpp.rglob('*') if p.suffix in ('.hpp', '.cpp')}


def build(label):
    log = native/'.ninja_log'
    start_offset = log.stat().st_size if log.exists() else 0
    before = snapshot()
    start = time.perf_counter()
    report = json.loads(subprocess.check_output([
        'php8.5', compiler/'compiler/main.php', 'build', model/'openm3.module.json',
        compiler/'build/clang/native-layout/facts.json', cpp, native, config]))
    elapsed = (time.perf_counter() - start) * 1000
    assert report['native']['exit_code'] == 0, report['native']['stdout'][-4000:]
    assert subprocess.check_output([native/'program']) == b'Billing workflows passed.\n'
    after = snapshot()
    events = [r.split('\t') for r in log.read_bytes()[start_offset:].decode().splitlines() if not r.startswith('#')]
    manifest = json.loads((cpp/'manifest.json').read_text())
    names = {'unit-' + hashlib.sha256(str(cpp/p).encode()).hexdigest() + '.o': p for p in manifest['translation_units']}
    objects = sorted(names[r[3]] for r in events if r[3] in names)
    files = sorted(k for k in before.keys() | after.keys() if before.get(k) != after.get(k))
    results[label] = dict(wall_ms=elapsed, native_ms=report['native']['native_ms'], objects=objects,
                          changed_files=files, link_ms=sum(int(r[1])-int(r[0]) for r in events if r[3]=='program'),
                          pch=sum(r[3].endswith('.pch') for r in events))
    print(label, round(elapsed), len(objects), 'App.cpp rebuilt', any(Path(o).name == 'App.cpp' for o in objects), flush=True)


def check_default():
    manifest = json.loads((cpp/'manifest.json').read_text())
    app = next(path for source, path in manifest['sources'].items() if source.endswith('/App.phs'))
    layout = next(p for p in cpp.rglob('*.hpp') if p.name.startswith('record_') and p.name.endswith('BillingRun.hpp'))
    probe = work/'read-field.cpp'
    probe.write_text(f'#include "{cpp/app}"\n#include "{layout}"\n'
                     'int main() { auto run = App::OpenM3::Billing::owner_BillingRun::make(); '
                     'return run->CompileProbe == 17 ? 0 : 1; }\n')
    objects = [native/('unit-'+hashlib.sha256(str(cpp/p).encode()).hexdigest()+'.o')
               for p in manifest['translation_units'] if p not in (app, 'entry.cpp')]
    flags = json.loads(config.read_text())['flags']
    subprocess.run(['clang++', *flags, probe, *objects, compiler/'build/clang/libscpp_runtime.a',
                    '-o', work/'read-field'], check=True)
    subprocess.run([work/'read-field'], check=True)


build('cold')
initial = snapshot()
source.write_text(changed)
build('field')
check_default()
assert any('CompileProbe' in p.read_text() for p in cpp.rglob('*BillingRun.hpp'))
source.write_text(saved)
build('reverse')
assert initial == snapshot()
(work/'results.json').write_text(json.dumps(results, indent=2))
