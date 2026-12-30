"""On-demand dev002 comparison. Re-pin an archive-only test SDK without changing production settings."""
import hashlib
import json
from pathlib import Path
import re
import shutil
import statistics
import subprocess
import sys
import tempfile
import time

root = Path(sys.argv[1]).resolve()
sdk = root / 'sdk'
pin = json.loads((sdk / 'selection.json').read_text())['sha256']
source = """struct Cell {public int $x;}
function run(int $n):int {
    $sum int = 0;
    for ($i int = 0; $i < $n; $i++) {
        $a shared<Cell> = new Cell();
        $a->x = $i;
        $w = weak($a);
        $b = lock($w);
        $sum += $b->x;
    }
    return $sum;
}
echo run(2000000);
return 0;"""


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def archive_only(work):
    copy = work / 'archive'
    shutil.copytree(sdk / pin, copy)
    path = copy / 'primitives.json'
    data = json.loads(path.read_text())
    for item in data['index'].values():
        item.pop('body', None)
        item.pop('needs', None)
    for role in data['roles'].values():
        role['visible'] = False
    path.write_text(json.dumps(data))
    interface = copy / 'interface.json'
    api = json.loads(interface.read_text())
    api['files'][path.name] = digest(path)
    interface.write_text(json.dumps(api))
    dest = work / digest(interface)
    copy.rename(dest)
    return dest


def build(work, selected, mode, level, label):
    app = work / 'app'
    config = work / 'config.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=['-std=c++23', '-stdlib=libc++', level],
                                      sdk=dict(root=str(selected.parent), sha256=selected.name),
                                      cache=str(work / 'cache'))))
    out = work / label
    command = ['php', root / 'compiler/main.php', 'build', app, selected / 'native-layout/facts.json',
               out / 'gen', out / 'bin', config, '--ir-' + mode]
    start = time.perf_counter()
    report = json.loads(subprocess.check_output(command))
    elapsed = time.perf_counter() - start
    executable = Path(report['native']['executable'])
    if mode == 'llvm':
        assert report['native']['cpp_objects'] == 0
    return executable, elapsed


with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    (work / 'app').mkdir()
    (work / 'app/module.json').write_text(json.dumps(dict(name='app', sources=['main.phs'], general_api=True)))
    (work / 'app/main.phs').write_text(source)
    limited = archive_only(work)
    programs = {}
    for mode, selected, label in [('cpp', sdk / pin, 'cpp'), ('llvm', limited, 'archive'), ('llvm', sdk / pin, 'visible')]:
        for level in ['-O0', '-O2']:
            key = label + level
            exe, cold = build(work, selected, mode, level, key)
            _, warm = build(work, selected, mode, level, key)
            assert subprocess.check_output([exe]) == b'1999999000000'
            dis = subprocess.check_output(['objdump', '-d', exe], text=True)
            calls = re.findall(r'callq?\s+\w+ <(scpp_owner_\w+)>', dis)
            print(key, 'build_ms', round(cold*1000), 'noop_ms', round(warm*1000), 'bytes', exe.stat().st_size,
                  'owner call sites', sorted(calls), flush=True)
            if level == '-O2':
                programs[label] = exe
    samples = {key: [] for key in programs}
    for i in range(11):
        for key in (list(programs) if i % 2 else reversed(programs)):
            start = time.perf_counter_ns()
            assert subprocess.check_output([programs[key]]) == b'1999999000000'
            samples[key].append((time.perf_counter_ns() - start) / 2000000)
    for key, times in samples.items():
        print(key, 'ns/iteration including startup', round(statistics.median(times), 2))
