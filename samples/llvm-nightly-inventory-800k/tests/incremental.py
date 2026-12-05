"""Measure resident and restarted C++/LLVM builds; check every revision against fresh lowering."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
from statistics import median
import subprocess as sp
import sys
import tempfile
from time import perf_counter

from checkpoint import materialize
from scenario import archive, expected, facts, repo
sys.path.insert(0,str(repo/"samples/tests"))
from native_revision import compile_native, lowered

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--size', type=int, nargs='+', default=[200000, 400000, 800000])
parser.add_argument('--php', default='php')
parser.add_argument('--output', type=Path, required=True)
parser.add_argument('--mode', choices=('resident','restart','both'), default='both')
parser.add_argument('--large-edit', action='store_true', help='Apply the five-file booking feature directly to the baseline')
parser.add_argument('--optimization', choices=('0','1','2','3'), help='native optimization level for both backends')
parser.add_argument('--jobs', type=int, help='maximum native compile jobs for both backends')
options = parser.parse_args()
if options.jobs is not None and options.jobs < 1:
    parser.error('--jobs must be positive')
native_flags = ['-O'+options.optimization] if options.optimization else []
php = [options.php, '-d', 'memory_limit=-1']
cli = [*php, repo/'compiler/main.php']
rows = []
edits = ['cold','noop','weekly','settlement','layout','incompatible','stale-caller','repaired','five']


feature_units = ['contract_terms','inventory','pricing','settlement','reconciliation']
if options.large_edit:
    edits = ['cold', 'large']


def modify(app, revision, path, old, new):
    p = app/path
    text = p.read_text()
    assert text.count(old) == 1, (path, old)
    p.write_text(text.replace(old, new))
    # Every edit is a separate generation even for stat-based readers.
    os.utime(p, (1700000000+revision,)*2)


def apply(app, edit):
    def replace(path, old, new):
        modify(app, edits.index(edit), path, old, new)
    if edit == 'large':
        patch = Path(__file__).with_name('five-file-edit.patch')
        sp.run(['patch', '--batch', '--fuzz=0', '-s', '-p1', '-i', patch.resolve()], cwd=app, check=True)
        for unit in feature_units:
            os.utime(app/(unit+'.phs'), (1700000001,)*2)
    elif edit == 'weekly':
        replace('weekly_rate.phs', '($nights - 1)', '($nights - 2)')
    elif edit == 'settlement':
        replace('settlement.phs', 'return $terms->bookingFee + $terms->lateFee;',
                'return $terms->bookingFee + $terms->lateFee + 75;')
    elif edit == 'layout':
        replace('model.phs', 'struct NightlyStock {','struct NightlyStock {\n    public int $maintenanceRooms = 0;')
    elif edit == 'incompatible':
        replace('pricing.phs', 'charge(int $nights, int $nightly)', 'charge(int $nights, int $nightly, int $handling)')
    elif edit == 'stale-caller':
        for name in ('weekly_rate','nightly_rate','package_rate'):
            path = name+'.phs'
            replace(path,'charge(int $nights, int $nightly)', 'charge(int $nights, int $nightly, int $handling)')
            text = (app/path).read_text()
            updated = re.sub(r'return ([^;]+);', r'return \1 + $handling;', text)
            replace(path,text,updated)
    elif edit == 'repaired':
        replace('pricing.phs','$stay->arrival, $nightly);', '$stay->arrival, $nightly, 17);')
    elif edit == 'five':
        replace('contract_terms.phs', '$offer->service = $service;', '$offer->service = $service + 25;')
        replace('inventory.phs', '$night = $stock->night;', '''$night = $stock->night;
    if ($stock->capacity > 2) { $stock->capacity = $stock->capacity - 1; }''')
        replace('pricing.phs', 'return $amount;', 'return $amount + 5;')
        replace('booking.phs','price_calendar($policy, $calendar, $requested);','price_calendar($policy, $calendar, $requested) + 30;')
        replace('reconciliation.phs','return "confirmed";','return "confirmed revised";')


def outputs(edit):
    def reached(step):
        return step in edits and edits.index(edit) >= edits.index(step)
    free = 1 + reached('weekly')
    late = 1500 + 75*(reached('settlement') or edit == 'large')
    handling = 17*reached('repaired')
    revised = edit in ('five', 'large')
    surcharge = 35*(edit == 'five') + 5*(edit == 'large')
    label = 'confirmed revised' if revised else 'confirmed'
    booked = 19000 + handling + surcharge
    scenario = expected.decode().replace('confirmed\n', label+'\n').replace('19000',str(booked))
    scenario = scenario.replace('1500 refunded 17500',f'{late} refunded {booked-late}')
    scenario = scenario.replace('66500 57000 68300', f'{66500+handling} {(7-free)*9500+handling} {68300+handling}')
    def airport(a,b):
        rates = [8250 if n%7 < 2 else 8500 for n in range(a,b)]
        return sum(rates) - free*rates[0] + (100+25*revised)*(b-a) + handling + surcharge
    a,b,amended = airport(0,7),airport(2,9),airport(1,9)
    batch = (f'bookings 400 amended 200 cancelled 400 active 0\nretained {late*200} refunded {(amended+b-late)*200}\n'
             f'gross {(a+b)*200} amended value {amended*200} free Friday {4-revised}\n')
    return [((),0,scenario), (('quote','airport_business'),0,f'{label} {a}\n'),
            (('quote','unknown'),0,'not offered 0\n'), (('bad',),2,'usage: batch | quote property\n'),
            (('batch',),0,batch)]


def execute(exe, edit):
    for argv, status, stdout in outputs(edit):
        r = sp.run([exe,*argv],capture_output=True)
        assert (r.returncode,r.stdout,r.stderr) == (status,stdout.encode(),b''), (edit,argv,stdout,r)


def batch_time(exe):
    times = []
    for _ in range(5):
        start = perf_counter()
        run = sp.run([exe,'batch'],capture_output=True,check=True)
        times.append((perf_counter()-start)*1000)
        assert run.stdout == outputs('cold')[-1][2].encode() and not run.stderr
    return median(times)


def publish(app, out, backend):
    r = sp.run([*cli,*(['llvm'] if backend=='llvm' else []),'project',app,facts,out],capture_output=True,text=True)
    return json.loads(r.stdout) if r.returncode==0 else {'error': r.stderr.strip()}


def matrix(work,target,mode):
    app=work/'app'
    size=materialize(app,target)
    hosts={}
    last={}
    try:
        for edit in edits:
            apply(app,edit)
            for backend in ('llvm','cpp'):
                gen=work/backend
                if mode=='resident' and edit=='cold':
                    cmd=([*cli,'llvm','resident',app,facts,gen] if backend=='llvm' else
                         [*php,repo/'compiler/tests/incremental_executable.php',app,gen])
                    hosts[backend]=sp.Popen(cmd,stdin=sp.PIPE,stdout=sp.PIPE,text=True)
                start=perf_counter()
                if mode=='resident':
                    h=hosts[backend]
                    h.stdin.write('build\n' if backend=='llvm' else '{}\n')
                    h.stdin.flush()
                    r=json.loads(h.stdout.readline())
                else:
                    r=publish(app,gen,backend)
                pub_ms=(perf_counter()-start)*1000
                row=dict(source_bytes=size,mode=mode,backend=backend,edit=edit,publish_ms=pub_ms)
                if options.jobs or native_flags:
                    row.update(jobs=options.jobs, compile_flags=native_flags)
                if edit in ('incompatible','stale-caller'):
                    diag=r.get('error','')
                    assert 'charge' in diag.lower(), (backend,edit,r)
                    with tempfile.TemporaryDirectory(dir=work) as fresh:
                        assert publish(app,Path(fresh),backend)['error'].splitlines()[0]==diag.splitlines()[0], (backend,edit,diag)
                    exe,exe_hash,prev,good=last[backend]
                    assert hashlib.sha256(exe.read_bytes()).digest()==exe_hash and lowered(gen,backend)==prev
                    execute(exe,good)
                    row.update(diagnostic=diag.replace(str(app),'<app>'),wall_ms=pub_ms)
                else:
                    assert 'error' not in r,r
                    exe,objects,link,cc_ms,link_ms=compile_native(gen,backend,repo,archive,options.jobs,native_flags)
                    end=perf_counter()
                    snap=lowered(gen,backend)
                    changed=sum(last.get(backend,(None,None,{},None))[2].get(k)!=h for k,h in snap.items())
                    with tempfile.TemporaryDirectory(dir=work) as fresh:
                        fresh=Path(fresh)
                        oracle=publish(app,fresh,backend)
                        assert 'error' not in oracle and snap==lowered(fresh,backend),(mode,edit,backend)
                    execute(exe,edit)
                    last[backend]=(exe,hashlib.sha256(exe.read_bytes()).digest(),snap,edit)
                    expected_objects={'large':feature_units, 'noop':[], 'weekly':['weekly_rate'], 'settlement':['settlement'],
                                      'five':['contract_terms','inventory','pricing','booking','reconciliation']}.get(edit)
                    if backend=='llvm' and edit=='layout':
                        if os.environ.get('SCPP_LLVM_BACKEND') == 'fresh':
                            # Providers return NightlyStock by value. These consumers also embed its layout or table descriptor.
                            suppliers = [str(p.relative_to(app).with_suffix('')) for p in (app/'contracts').glob('*.phs')]
                            expected_objects = suppliers + ['catalog','contract_terms','inventory','main','operations','pricing','reconciliation']
                        else:
                            expected_objects=['model']
                    if expected_objects is not None:
                        assert set(objects)=={'nightly-inventory/'+f+'.phs' for f in expected_objects}, (mode,backend,edit,objects)
                    assert link==(edit!='noop')
                    row.update(objects=objects,linked=link,native_compile_ms=cc_ms,link_ms=link_ms,wall_ms=(end-start)*1000,
                               changed_outputs=changed,prepared=r.get('prepared',r.get('preparation',{}).get('prepared')),
                               emit_ms=r.get('emit_ms'),prepare_ms=r.get('prepare_ms'),frontend_ms=r.get('frontend_ms'))
                    if backend=='llvm':
                        state=json.loads((gen/'llvm-state.json').read_bytes())['state']
                        row.update(units=len(state['files']),bodies=sum(len(f['bodies']) for f in state['files'].values()),
                                   emitted=len(r['rendered']))
                        if edit in ('weekly','settlement') and 'bodies' in r:
                            row['prepared_body_names']=r['bodies']
                    elif 'emitted_sources' in r:
                        row['emitted']=len(r['emitted_sources'])
                    if edit=='cold':
                        row['batch_ms']=batch_time(exe)
                rows.append(row)
                options.output.write_text(json.dumps(rows,indent=2)+'\n')
                print(size,mode,backend,edit,len(row.get('objects',[])),round(row['wall_ms']),flush=True)
    finally:
        for h in hosts.values():
            h.stdin.close()
            h.wait()


for target in options.size:
    for mode in (['resident','restart'] if options.mode=='both' else [options.mode]):
        with tempfile.TemporaryDirectory() as work:
            matrix(Path(work),target,mode)
