"""Measure the OpenM3 billing-small workload with two prepared compiler checkouts."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import time

parser = argparse.ArgumentParser(description=__doc__)
for name in ('fixture', 'reader', 'baseline', 'candidate', 'host', 'work'):
    parser.add_argument(name, type=Path)
parser.add_argument("--profiles-only", action="store_true")
args = parser.parse_args()
args.work.mkdir()
expected = b'Billing workflows passed.\n'
files = ('carrier_manifest', 'contract_calendar', 'milestone_billing', 'remittance', 'returns')


def measure(arm, trial, trace=False):
    compiler = getattr(args, arm).resolve()
    out = args.work.resolve() / f'{arm}-{trial}'
    cmd = ['python3', '-B', args.fixture/'samples/billing-small/compile.py', args.reader,
           compiler, '--workload', '--jobs', '10', '--output', out]
    text = subprocess.check_output(cmd, text=True)
    assert expected.decode() in text
    match = re.search(r'generation ([\d.]+) s, compile and link ([\d.]+) s, total ([\d.]+) s', text)
    cold = list(map(float, match.groups()))
    model, cpp, native = (out/n for n in ('model','cpp','native'))
    config = out/'toolchain.json'
    if trace:
        tc = json.loads(config.read_bytes())
        tc['flags'].append('-ftime-trace')
        config.write_text(json.dumps(tc))
    sources = {}
    markers = {}
    edited = {}
    for name in files:
        p = model/(name+'.phs')
        sources[p] = p.read_text()
        markers[p] = ('[edit '+name+'] ').encode()
        # Ten changed exception bodies per file, each replacing one line with two.
        edited[p], count = re.subn(r'^(\s*)throw new Exception\("([^"\n]+)"\);',
                                   lambda m: m[1]+'throw new Exception(\n'+m[1]+'    "'+
                                   markers[p].decode()+m[2]+'");', sources[p], count=10, flags=re.M)
        assert count==10, p
    stages = {}
    proc = None

    def request(label, expect_edit):
        nonlocal proc
        log = native/'.ninja_log'
        offset = log.stat().st_size
        start = time.perf_counter()
        if proc is None:
            proc = subprocess.Popen(['php8.5', args.host.resolve(), compiler, model/'openm3.module.json',
                                     cpp, native, config], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
        proc.stdin.write('build\n')
        proc.stdin.flush()
        report = json.loads(proc.stdout.readline())
        wall = (time.perf_counter()-start)*1000
        assert 'error' not in report, report.get('error')
        assert report['native']['exit_code']==0, report['native']
        rows = [r.split('\t') for r in log.read_bytes()[offset:].decode().splitlines() if not r.startswith('#')]
        objects = [r[3] for r in rows if r[3].endswith('.o')]
        manifest = json.loads((cpp/'manifest.json').read_text())
        names = {'unit-'+hashlib.sha256(str(cpp/file).encode()).hexdigest()+'.o':source
                 for source,file in manifest['sources'].items()}
        for source, partition in manifest.get('partitions',{}).items():
            for position,file in enumerate(partition.get('files',[])):
                object_name='unit-'+hashlib.sha256(str(cpp/file).encode()).hexdigest()+'.o'
                names.setdefault(object_name,source+'#'+str(position))
        assert subprocess.check_output([native/'program'])==expected
        binary=(native/'program').read_bytes()
        assert all((m in binary)==expect_edit for m in markers.values())
        times={}
        if trace:
            for obj in objects:
                for e in json.loads((native/Path(obj).with_suffix('.json')).read_bytes())['traceEvents']:
                    if e['name'] in ('Total Frontend','Total Backend'):
                        times[e['name']]=times.get(e['name'],0)+e['dur']/1000
        stages[label]=dict(wall_ms=wall, native_ms=report['native']['native_ms'],
                           link_ms=sum(int(r[1])-int(r[0]) for r in rows if r[3]=='program'),
                           objects=[names.get(o,o) for o in objects], **times)
        if label in ('first','reverse','restart'):
            assert {name.split('#')[0] for name in stages[label]['objects']}=={f'openm3_models/{n}.phs' for n in files}, stages[label]
        if label=='noop': assert all(r[3]=='.scpp-native-context' for r in rows), rows
    def stop():
        if proc:
            proc.stdin.close()
            assert proc.wait()==0
    try:
        request('prime',False)
        for label, inputs in [('first',edited),('reverse',sources),('restart',edited)]:
            if label=='restart':
                stop()
                proc=None
            for path,body in inputs.items(): path.write_text(body)
            request(label,inputs is edited)
        request('noop',True)
    finally:
        stop()
    print(arm,trial,cold[-1],*(round(stages[p]['wall_ms']) for p in ('first','reverse','restart')),flush=True)
    return dict(arm=arm, trial=trial, generation_s=cold[0], compile_link_s=cold[1], cold_s=cold[2],
                stages=stages, generated_bytes=sum(p.stat().st_size for p in cpp.rglob('*') if p.suffix in ('.cpp','.hpp')))


results=[]
for i in ([3] if args.profiles_only else range(4)):
    for arm in (('baseline','candidate') if i%2==0 else ('candidate','baseline')):
        results.append(measure(arm,i,trace=i==3))
        (args.work/'results.json').write_text(json.dumps(results,indent=2))
