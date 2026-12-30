"""Measure grouped site reuse from edit through Ninja, checking each resulting executable."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import time

ROOT = Path(__file__).resolve().parents[2]
WORKER = r'''#!/usr/bin/env python3
import json, os, re, sys
from pathlib import Path
texts, plans = {}, {}
schema = int(Path('schema').read_text())
for line in sys.stdin:
    r = json.loads(line)
    op = r['op']
    reply = dict(version=1,id=r['id'])
    if op == 'source':
        texts[r['source']] = r['text'].encode()
    elif op == 'parse':
        m = re.compile(rb'\{ (VALUE|PLUS|STRICT|ROOT) (\$\w+) \}').match(texts[r['source']],r['opening'])
        handle = str(r['id'])
        kind = m[1].decode()
        plans[handle] = (kind,m.start(2))
        reply.update(end=m.end(),captures=[m.start(2)],handle=handle,root_type='App',
                     result_property=None if kind=='ROOT' else 'value')
    else:
        kind, at = plans[r['handle']]
        param, = r['parameters']
        if param['type']=='bool_t' and kind=='STRICT':
            reply['error'] = dict(offset=at,message='integer ID required')
        else:
            expr = '($arg0 ? 1 : 0)' if param['type']=='bool_t' else '$arg0'
            bonus = schema + (10 if kind == 'PLUS' else 0)
            reply['body'] = "$a App = ['value' => " + expr + " + " + str(bonus) + "]; return $a;"
    with open(os.environ['REQUEST_LOG'],'a') as log:
        print(json.dumps([op,r.get('opening'),r.get('parameters')]),file=log)
    print(json.dumps(reply),flush=True)
'''


def verify(work, mode, native, sites):
    llvm = mode == 'llvm'
    flags = [] if llvm else ['--ir-cpp']

    app = work/'billing'
    app.mkdir()
    out = work/'bundle'
    exe = work/'provider'
    exe.write_text(WORKER)
    exe.chmod(0o755)
    schema = app/'schema'
    schema.write_text('0')
    (app/'module.json').write_text(json.dumps({'expression_providers': {
        'query': {'provider':'trial','inputs':['schema']}}}))
    src = app/'main.phs'
    text = 'data struct App { public int $value; }\r\n'
    for i in range(sites-2):
        tag = 'STRICT' if i == 1 else 'VALUE'
        text += f'function q{i}(): int {{ $id = {i+2}; return query {{ {tag} $id }}; }}\r\n'
    # Two equal byte strings with separate lexical bindings in the same declaration.
    right = '$right = fn(int $id):int => query { VALUE $id };'
    text += ('function twins(): int { $left = fn(int $id):int => query { VALUE $id }; '
             + right + ' return $left(3)*100+$right(7); }\r\n')
    text += ''.join(f'echo q{i}()," ";' for i in range(sites-2)) + 'echo twins(); return 0;'
    log = work/'requests'
    env = dict(os.environ,REQUEST_LOG=str(log),SCPP_EXPRESSION_PROVIDERS=json.dumps({'trial':{'executable':str(exe)}}))
    build = ROOT/'build/clang'
    facts = build/'native-layout/facts.json'
    target = work/'native'
    cfg = dict(cxx=shutil.which('clang++'),flags=['-std=c++23','-stdlib=libc++','-O2','-I',str(ROOT/'runtime/generated/public')],
               link_flags=['-fuse-ld=mold'],jobs=8,cache='/tmp/scpp-query-study-qualification')
    config = work/'toolchain.json'
    config.write_text(json.dumps(cfg))
    if mode == 'resident':
        host = 'native_build_host.php' if native else 'incremental_executable.php'
        proc = subprocess.Popen(['php',ROOT/'compiler/tests'/host,app,out],env=env,stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True)
    else:
        proc = None
    values = list(range(2,sites))
    twin_result = 307

    def snapshot():
        return {p.name:p.stat().st_mtime_ns for p in target.glob('*.o')}

    def run(label, expected, bad=None):
        src.write_bytes(text.encode())
        old = snapshot()
        manifest = out/('llvm-manifest.json' if llvm else 'manifest.json')
        last = manifest.read_bytes() if bad else None
        log.write_text('')
        start = time.perf_counter()
        if proc:
            req = dict(action='incremental',cwd=str(work),app=str(app),bundle=str(out),native=str(target),
                       runtime=str(ROOT/'runtime'),facts=str(facts),config=cfg) if native else 'run'
            proc.stdin.write(json.dumps(req)+'\n')
            proc.stdin.flush()
            report = json.loads(proc.stdout.readline())
            error = report.get('error')
            if not bad and native:
                assert report.get('result',{}).get('native',{}).get('exit_code') == 0,report
        else:
            cmd = (['build',app,facts,out,target,config] if native else ['project',app,facts,out])
            p = subprocess.run(['php',ROOT/'compiler/main.php',*cmd,*flags,'--diagnostics=json'],env=env,capture_output=True,text=True,timeout=60)
            error = p.stderr if p.returncode else None
        ms = round((time.perf_counter()-start)*1000)
        after = snapshot()
        objects = sum(old.get(k)!=v for k,v in after.items())
        requests = [json.loads(row) for row in log.read_text().splitlines()]
        counts = Counter(row[0] for row in requests)
        tally = [counts[k] for k in ('source','parse','generate')]
        assert bool(error) == bool(bad),(label,error)
        assert tally == expected,(label,tally,expected)
        if bad:
            assert objects == 0 and manifest.read_bytes() == last
            opening = b'{ STRICT' if bad == 'integer ID required' else b'{ VALUE'
            at = text.encode().index(b'$id }', text.encode().index(opening))
            if proc:
                prefix = text.encode()[:at]
                assert f":{prefix.count(bytes([10]))+1}:{len(prefix.splitlines()[-1])+1}: {bad}" in error,error
            else:
                d, = json.loads(error)['diagnostics']
                assert (d['path'],d['start']) == ('billing/main.phs',at) and bad in d['message'],d
            if tally[1]: assert next(row[1] for row in requests if row[0]=='parse') == text.encode().index(opening)
        elif native:
            result = subprocess.check_output([target/'program']).decode()
            assert result == ' '.join(map(str,[*values,twin_result])),(label,result)
            if label in ('comment','remove comment','noop','recover'): assert objects == 0,(label,objects)
        print(mode,label,*tally,objects if native else '-',ms,flush=True)

    try:
        run('cold',[1,sites,sites])
        comment = '/* 開始 é */ '
        text = text.replace('function q0',comment+'function q0')
        run('comment',[0,0,0])
        text = text.replace('$id = 2;', '$other = 2;',1)
        run('cached diagnostic',[0,0,0],'Expected local provider capture')
        text = text.replace('$other = 2;', '$id = 2;',1)
        text = text.replace('query { VALUE','query { PLUS',1)
        values[0] += 10
        run('one body',[1,1,1])
        text = text.replace('$id = 2;', '$id = true;',1)
        values[0] = 11
        run('capture bool',[1,1,1])
        text = text.replace('$id = 3;', '/* 水 */ $id = false;',1)
        run('incompatible bool',[1,1,1],'integer ID required')
        text = text.replace('/* 水 */ $id = false;', '$id = 3;',1)
        run('recover',[0,0,0])
        middle = '$middle = fn(int $k):int => (query { ROOT $k })->value; '
        text = text.replace(right,middle+right).replace('$left(3)*100', '$middle(9)+$left(3)*100')
        twin_result += 9
        run('insert',[1,1,1])
        text = text.replace(middle,'').replace('$middle(9)+','')
        twin_result -= 9
        run('remove',[0,0,0])
        text = text.replace(comment,'')
        run('remove comment',[0,0,0])
        schema.write_text('1')
        values = [v+1 for v in values]
        twin_result += 101
        run('schema',[1,sites,sites])
        exe.write_text(WORKER+'\n# new executable\n')
        run('executable',[1,sites,sites])
        run('noop',[0,0,0])
        # Fresh compilation must publish byte-identical native code after the edit sequence.
        fresh = work/'fresh'
        subprocess.run(['php',ROOT/'compiler/main.php','project',app,facts,fresh,*flags],env=env,check=True,stdout=subprocess.DEVNULL)
        data = json.loads((out/('llvm-manifest.json' if llvm else 'manifest.json')).read_text())
        units = data['sources'].values() if llvm else data['translation_units']
        assert units
        for file in units:
            assert (out/file).read_bytes() == (fresh/file).read_bytes(),file
    finally:
        if proc:
            proc.stdin.close()
            proc.wait(timeout=10)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('mode', choices=['disk','resident','llvm'])
    parser.add_argument('--native', action='store_true')
    parser.add_argument('--sites',type=int,default=24)
    args = parser.parse_args()
    if args.mode == 'llvm' and args.native:
        parser.error('Use llvm for the disk cache')
    with tempfile.TemporaryDirectory() as folder:
        verify(Path(folder),args.mode,args.native,args.sites)
