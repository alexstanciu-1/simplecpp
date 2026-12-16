"""Recheck boundaries through production manifests and standalone executable builds."""
from concurrent.futures import ThreadPoolExecutor
import json
import sys
from pathlib import Path
import subprocess
import tempfile
from audit import ROOT, MATRIX, read_table, write
from cross import cases, record, enum, tag

probes = [(c['case_id'], c['source'], c['output'], '') for c in cases if c['case_id'].startswith('9.')]
for name,expr,out in [('read','echo $x + 1;', '4'), ('write','$x += 1; echo $x + 1;', '5'),
                      ('step','++$x; echo $x + 1;', '5'), ('fallback','echo $x ?? (int32)0;', '3')]:
    probes.append(('numeric.'+name,'$x ?int32 = (int32)3; '+expr,out,'numeric'))
probes.extend([
    ('numeric.off','$x ?int32 = (int32)3; echo $x + 1;','4',''),
    ('io.off','$h = io_stdout(); echo isset($h);','true',''),
    ('io.handle','$h = io_stdout(); $a = $h; echo isset($a);','true','io'),
    ('io.stream','$h file_stream = fopen("test.dat","w+b"); $a = $h; echo (int)fputs($h,"ok"), fclose($a);','2true','io'),
    ('io.invalid','$h = fopen("a","x");','','io'),
    ('async.sync-unique',record+'function f():unique<R> { return new R(); } $x = f(); echo $x->n;', '7',''),
    ('async.sync-plain','struct A { public int $n = 7; } function f():A { $a A; return $a; } $x = f(); echo $x->n;', '7',''),
    ('async.wait-int','async function f():int { return 7; } $x = async_wait(f()); echo $x;', '7',''),
    ('async.wait-nullable','async function f():?int { return 7; } $x = async_wait(f()); echo $x ?? 0;', '7',''),
    ('async.wait-string','async function f():string { return "ok"; } $x = async_wait(f()); echo $x;', 'ok',''),
    ('async.local-plain','struct A { public int $n = 7; } async function f():int { $a A; await async_sleep_ms(1); return $a->n; } echo await f();', '7',''),
    ('async.wait-inline',record+'async function f():R { $v R; return $v; } $x = async_wait(f()); echo $x->n;', '7',''),
    ('async.wait-weak',record+'async function f(shared<R> $v):weak<R> { return weak($v); } $a shared<R> = new R(); $x = async_wait(f($a)); echo lock($x)->n;', '7',''),
    ('async.wait-result','async function f():result<int> { return 7; } $x = async_wait(f()); echo $x + 1;', '8',''),
    ('async.scalar','async function f():int { return 7; } echo await f();','7',''),
    ('async.enum',enum+'async function f():E { return E::A; } $v = await f(); echo $v === E::A;', 'true',''),
    ('async.result','async function f():result<int> { return 7; } $v = await f(); echo $v + 1;', '8',''),
    ('async.unique-typed',record+'async function f():unique<R> { $a unique<R> = new R(); return move($a); } $x unique<R> = await f(); echo $x->n;', '7',''),
    ('async.inline-plain','struct A { public int $n = 7; } async function f():A { $a A; return $a; } $x = await f(); echo $x->n;', '7',''),
    ('async.blocking',record+'async function f():shared<R> { return new R(); } $x = async_wait(f()); echo $x->n;', '7',''),
    ('enum.text','enum P { case None; case Some(string); } $v = P::Some("ok"); echo match ($v) { P::None => "", P::Some($s) => $s };','ok',''),
    ('enum.class','class C { public int $n = 7; } enum P { case None; case Some(C); } $a = new C(); $v = P::Some($a); $a->n = 8; echo match ($v) { P::None => 0, P::Some($r) => $r->n };','8',''),
    ('enum.record',record+'enum P { case None; case Some(R); } $a R; $v = P::Some($a); echo match ($v) { P::None => 0, P::Some($r) => $r->n };','7',''),
    ('result.tag',tag+'function make():result<P> { return P::Some(5); } $r = make(); if (take($v) = $r) { echo match ($v) { P::None => 0, P::Some($n) => $n }; }','5',''),
    ('result.weak',record+'function watch(shared<R> $x):result<weak<R>> { return weak($x); } $s shared<R> = new R(); $v = watch($s); if (take($w) = $v) { echo lock($w)->n; }','7',''),
    ('result.optional-field',record+'function make():result<?R> { $x R; return $x; } $r = make(); if (take($v) = $r) { echo $v->s; }','x',''),
    ('result.shared-field',record+'function make():result<shared<R>> { return new R(); } $r = make(); if (take($v) = $r) { echo $v->s; }','x',''),
    ('result.optional-owner','class C {} function f():result<?C> { return null; } $r = f(); echo is_success($r), $r === null;', 'truetrue',''),
    ('result.checked-order','function bad():result<int> { echo "L"; return new Exception("X"); } function side():int { echo "R"; return 2; } try { echo bad() + side(); } catch (Exception $e) { echo "C"; }','L',''),
])

for case in read_table(MATRIX/'owner-source-cases.tsv'):
    if case['expected_stage'] == 'emit':
        output = 'PCFOP' if case['case_id'].endswith('.rollback') else ''
        probes.append((case['case_id'],case['source'],output,''))

for typ, suffix in [('int','scalar'), ('nullable<int>','optional')]:
    expr = 'v' if suffix == 'scalar' else '(v ?? 0)'
    probes += [
        ('cpp.'+suffix,f'async {typ} f() {{ return 7; }} {typ} v = await f(); echo {expr};','7',''),
        ('js.'+suffix,f'async function f():{typ} {{ return 7; }} let v:{typ} = await f(); echo {expr};','7',''),
        ('py.'+suffix,f'async def f() -> {typ}:\n    return 7\nv: {typ} = await f()\nreturn 0\n','','')]

clang = ['clang++','-std=c++23','-stdlib=libc++','-Wno-override-module','-I',ROOT/'runtime/generated/public']
build = ROOT / 'build/clang'


def run(args, cwd):
    return subprocess.run(args,cwd=cwd,timeout=60,capture_output=True,text=True)


def check(probe):
    key, source, expected, module = probe
    with tempfile.TemporaryDirectory() as tmp:
        path = Path(tmp)
        suffix = key.split('.')[0]
        if suffix not in ('cpp','js','py'):
            suffix = 'phs'
        entry = 'main.'+suffix
        (path/entry).write_text(source if suffix=='py' or key[0].isupper() else source+' return 0;')
        manifest = path/'module.json'
        data = dict(entry=entry,sources=[entry])
        if key.startswith('io.'):
            data['general_api'] = True
        if module:
            data['dependencies'] = {'runtime':{'modules':[module]}}
        manifest.write_text(json.dumps(data))
        row = dict(case_id=key,expected_stdout=expected)
        failure = key in ('result.checked-order','io.invalid')
        row['expected_exit'] = int(failure)
        row['expected_stderr'] = {'result.checked-order':'carrier_no_value', 'io.invalid':'unsupported stream mode'}.get(key,'')
        for mode in ('cpp','llvm'):
            out = path/mode
            p = run(['php',ROOT/'compiler/tools/lowered_ir.php',mode,manifest,out], ROOT)
            stage = 'generate'
            if not p.returncode:
                units = sorted(out.rglob('*.cpp'))
                if mode=='llvm':
                    for ir in out.rglob('*.ll'):
                        subprocess.run(['opt-18','-passes=verify','-disable-output',ir],check=True)
                        units.append(ir)
                    units.append(support)
                libs = [build/'libscpp_io.a'] if module=='io' else []
                p = run([*clang,*units,*libs,build/'libscpp_runtime.a','-o',path/'app'],path)
                stage = 'build'
                if not p.returncode:
                    p = run([path/'app'],path)
                    stage = 'pass' if (p.returncode,p.stdout,p.stderr)==(int(failure),expected,row['expected_stderr']+'\n' if failure else '') else 'runtime'
            row[mode] = stage
            row[mode+'_exit'] = p.returncode if stage in ('pass','runtime') else ''
            row[mode+'_stderr'] = p.stderr.strip()[:120] if stage in ('pass','runtime') else ''
            row[mode+'_detail'] = (p.stdout if stage=='pass' else (p.stderr or p.stdout).replace(tmp,'<tmp>').replace(str(ROOT),'<root>').strip().split('\n')[0][:210])
        return row


if __name__ == '__main__':
    io = '--io' in sys.argv
    probes = [p for p in probes if p[0].startswith('io.') == io]
    with tempfile.TemporaryDirectory() as tmp:
        path = Path(tmp)
        support = path/'support.o'
        native = ROOT/'compiler/05_backend/emit_llvm/native'
        (path/'support.cpp').write_text(''.join(f'#include "{native/f}"\n' for f in ('entry.cpp','cleanup.cpp','owners.cpp','errors.cpp','tasks.cpp','boxed.cpp','packs.cpp')))
        subprocess.run([*clang,'-c',path/'support.cpp','-o',support],check=True)
        with ThreadPoolExecutor(5) as pool:
            write('io.tsv' if io else 'boundary.tsv', list(pool.map(check,probes)))
