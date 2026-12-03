"""Measure grouped or per-site companions in the checkout containing this script (dev002)."""
from collections import Counter
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import time

root = Path(__file__).resolve().parents[2]
fixture = root/'compiler/examples/query_companion'
mode = sys.argv[1]
for count in map(int,sys.argv[2:]):
    with tempfile.TemporaryDirectory() as tmp:
        work = Path(tmp)
        app = work/'billing'
        app.mkdir()
        (app/'module.json').write_text(json.dumps({'expression_providers':{'query':{'provider':'trial','native_units':mode,'site_cache':'file'}}}))
        src = app/'main.phs'
        helpers = (fixture/'main.phs').read_text().split('function findInvoices')[0]
        queries = ''.join(f'function read{i}(int $id): App {{ return query {{ ROOT Invoices.{{Id WHERE Id=$id}} }}; }}\n' for i in range(count))
        src.write_text(helpers + queries + ''.join(f'echo read{i}(7)->Invoices[0]->Id;' for i in range(count)) + 'return 0;')
        exe = work/'emulator'
        worker = (fixture/'emulator.py').read_text().replace('ROOT\\s+', '(?:ROOT|PLUS)\\s+')
        worker = worker.replace("plans[handle] = 'orm_read_invoices'", "plans[handle] = '+1' if match[1] and match[1].strip()==b'PLUS' else ''")
        worker = worker.replace('return {helper}(${param[\'name\']});','return orm_read_invoices(${param[\'name\']}{helper});')
        log = work/'ops'
        exe.write_text(worker.replace("    response = dict",f"    with open({str(log)!r},'a') as f: print(request['op'],file=f)\n    response = dict"))
        exe.chmod(0o755)
        env = dict(os.environ,SCPP_EXPRESSION_PROVIDERS=json.dumps({'trial':{'executable':str(exe)}}))
        cfg = work/'toolchain.json'
        cfg.write_text(json.dumps(dict(cxx=shutil.which('clang++'),flags=['-std=c++23','-stdlib=libc++','-O2','-I',str(root/'runtime/generated/public')],link_flags=['-fuse-ld=mold'],jobs=8,cache='/tmp/scpp-query-study-qualification')))
        native = work/'native'
        before = {}
        for phase in ['cold','edit','noop']:
            if phase == 'edit': src.write_text(src.read_text().replace('query { ROOT','query { PLUS',1))
            log.write_text('')
            start = time.monotonic()
            p = subprocess.run(['php',root/'compiler/main.php','build',app,root/'build/clang/native-layout/facts.json',work/'out',native,cfg],env=env,capture_output=True,text=True)
            assert p.returncode == 0,(p.stderr,p.stdout[-1500:])
            elapsed = time.monotonic()-start
            data = {x.name:x.stat().st_mtime_ns for x in native.glob('*.o')}
            if phase == 'edit':
                changed = {k for k in data if before.get(k) != data[k]}
                bundle = json.loads((work/'out/manifest.json').read_text())
                companions = {k:'unit-'+hashlib.sha256(str(work/'out'/v).encode()).hexdigest()+'.o'
                              for k,v in bundle['sources'].items() if '#' in k}
                assert len(companions) == (1 if mode == 'file' else count)
                assert len(changed) == 1 and changed <= set(companions.values()), (changed,companions)
            assert subprocess.check_output([native/'program']) == (('7' if phase=='cold' else '8')+'7'*(count-1)).encode()
            print(mode,count,phase,round(elapsed*1000),sum(before.get(k)!=v for k,v in data.items()),dict(Counter(log.read_text().splitlines())),flush=True)
            before = data
