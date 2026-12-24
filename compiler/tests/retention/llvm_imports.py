"""Opt-in import checks. Build scpp_llvm_helpers and scpp_llvm_executor first."""
import argparse
import hashlib
import json
import re
from pathlib import Path
import shutil
import statistics
import subprocess as sp
import tempfile
import threading

from llvm_native import Build, FLAGS, ROOT, command
from llvm_executor import configure, sources, expected, monitor, WORKER

SDK = WORKER.parent
PROFILES = ['owners','owners3','owners4','owners-native']


def isolated_sdk(work):
    sdk = work/'sdk'
    sdk.mkdir()
    for name in ['scpp_llvm_executor', 'scpp_llvm_executor.sdk', 'libscpp_llvm_support.a', 'native-layout']:
        (sdk/name).symlink_to(SDK/name)
    for ext in ['json','bc']:
        shutil.copy(SDK/f'scpp_llvm_helpers.{ext}', sdk)
    return sdk


def validation(work):
    out = work/'stage'
    ir = work/'test.ll'
    bc = SDK/'scpp_llvm_helpers.bc'
    target = 'scpp_owner_drop_unique'
    def check(source, digest=None, error=None):
        out.write_bytes(b'')
        ir.write_text(source)
        request = dict(version=2, lanes=1, level=2, pie=True, functions=False, data=False,
                       units=[[str(ir), str(out), {target:False}]],
                       bundle=dict(path=str(bc), digest=digest or hashlib.sha256(bc.read_bytes()).hexdigest()))
        result = sp.run([WORKER],input=json.dumps(request),text=True,capture_output=True,timeout=10)
        if error:
            assert result.returncode and error in result.stdout+result.stderr and not out.stat().st_size, result
        else:
            assert result.returncode == 0 and json.loads(result.stdout)[0]['imported']==1, result
            assert target not in command('llvm-nm-18','--extern-only','--defined-only',out)
    good = f'declare void @{target}(ptr) nounwind\ndefine void @f(ptr %x) {{call void @{target}(ptr %x) ret void}}'
    check(good)
    check(good, '0'*64, 'digest mismatch')
    check(good.replace('(ptr)', '(ptr inreg)'), error='incompatible')
    check(good.replace('declare void', 'declare fastcc void'), error='incompatible')
    check(good.replace('(ptr)', '(i64)').replace('(ptr %x)', '(i64 %x)'), error='incompatible')
    check(good.replace('declare void @'+target+'(ptr) nounwind', 'define void @'+target+'(ptr) {ret void}'),
          error='incompatible')


def fallback(work):
    # The archive is sufficient even when the optional SDK was never published.
    sdk = work/'archive'
    sdk.mkdir()
    for name in ('libscpp_llvm_support.a', 'native-layout'):
        (sdk/name).symlink_to(SDK/name)
    source = (ROOT/'experiments/descriptor_carriers/current.phs').read_text()
    for arm in ('clang', 'threaded'):
        if arm == 'threaded':
            for name in ('scpp_llvm_executor', 'scpp_llvm_executor.sdk'):
                (sdk/name).symlink_to(SDK/name)
        b = Build(work/arm, {'main.phs':'echo strong(3);return 0;', 'carrier.phs':source}, sdk)
        try:
            configure(b, arm)
            for level in (0, 2, 3):
                b.options['flags'] = [*FLAGS, f'-O{level}']
                assert not b.check(3, 2, True, fresh=True)['native']['imported']
                b.check(3, 0, False)
            if arm == 'threaded':
                b.options['llvm_imports'] = 'owners-native'
                b.check(3, failure='Build the scpp_llvm_helpers SDK target first')
                del b.options['llvm_imports']
                b.check(3, 0, False)
        finally:
            b.close()
    print('archive-only SDK and explicit missing-import failure passed')


def revisions(work):
    sdk = isolated_sdk(work)
    descriptor = sdk/'scpp_llvm_helpers.json'
    bc = sdk/'scpp_llvm_helpers.bc'
    record = json.loads(descriptor.read_text())
    src = sources(32,True)
    b = Build(work/'revisions',src,sdk)
    configure(b,'threaded')
    def check(count, error=None):
        result = b.check(expected(32),count, failure=error)
        if not error:
            row = result['native']
            if count == 0:
                assert not row['linked'] and row['imported'] == 0
            return row
    try:
        check(32)
        b.options['llvm_imports'] = 'owners3'
        initial = check(4)
        assert initial['imported'] == 4, initial
        check(0)
        # Shared-only units have no dependency on the extra unique symbol.
        b.options['llvm_imports'] = 'owners4'
        check(0)
        b.options['llvm_imports'] = 'owners'
        check(0)
        b.options['llvm_imports'] = 'owners-native'
        assert check(4)['imported'] > 8
        check(0)
        data = bc.read_bytes()
        bc.write_bytes(b'damaged')
        check(None, 'SDK mismatch')
        bc.write_bytes(data)
        check(0)
        # Revise a real bitcode file without changing behavior or touching the installed SDK.
        ll = command('llvm-dis-18',bc,'-o','-')
        def publish(text):
            sp.run(['llvm-as-18','-o',bc],input=text,text=True,check=True)
            record['bitcode'] = hashlib.sha256(bc.read_bytes()).hexdigest()
            descriptor.write_text(json.dumps(record))
        publish(ll.replace('x86_64-pc-linux-gnu','aarch64-unknown-linux-gnu'))
        check(None,'incompatible helper target')
        publish(ll.replace('owners.cpp','revised.cpp'))
        changed = check(4)
        assert set(changed['compiled']) == set(initial['compiled'])
        check(0)
        # An addition to an existing profile changes precisely the keys that gained a body.
        b.options['llvm_imports'] = 'owners3'
        record['groups']['base'].remove('scpp_owner_exact_value')
        descriptor.write_text(json.dumps(record))
        assert check(4)['imported'] == 0
        record['groups']['base'].append('scpp_owner_exact_value')
        descriptor.write_text(json.dumps(record))
        assert check(4)['imported'] == 4
        check(0)
        b.options['llvm_imports'] = 'absent'
        check(None,'Unknown LLVM import profile')
        print('selective revision, missing candidate, changed target, damaged SDK and retries passed')
    finally:
        b.close()


def demand(work):
    # A single edited unit gains and loses imports. The scalar neighbour never participates.
    scalar = 'function f(int $x):int {return $x;}'
    owner = ('struct Cell {public int $n = 0;} '
             'function f(int $x):int {$p shared<Cell> = new Cell(); $p->n = $x; return $p->n;}')
    b = Build(work/'demand', {'main.phs':'echo f(3);return 0;', 'f.phs':scalar})
    configure(b, 'threaded')
    b.options['llvm_imports'] = 'owners'
    try:
        b.check(3, 2, True, fresh=True)
        for text in (owner, scalar):
            (b.app/'f.phs').write_text(text)
            n = b.check(3, fresh=True)['native']
            manifest = json.loads((b.out/'llvm-manifest.json').read_text())
            calls = manifest['helper_calls']
            assert len(n['compiled']) <= 1
            if text == owner:
                assert n['imported'] == 1 and len(calls) == 1
                name, = calls
                assert set(calls[name]) == {'scpp_owner_' + op for op in
                                            ('exact_value', 'exact_require', 'exact_drop_shared')}, calls
                ir = (b.out/name).read_text()
                assert ir.count('define available_externally') == 2 and 'scpp_owner_lock' not in ir
            else:
                assert not calls and not n['imported']
            b.check(3, 0, False)
        print('selective helper addition and withdrawal passed')
    finally:
        b.close()


def profiles(work):
    fixture = (ROOT/'experiments/descriptor_carriers/current.phs').read_text()
    for profile in PROFILES:
        b = Build(work/profile, {'main.phs':'echo strong(3);return 0;', 'carrier.phs':fixture})
        configure(b,'threaded')
        b.options['llvm_imports'] = profile
        try:
            n = b.check(3, 2, True, fresh=True)['native']
            # exclusive() uses direct storage while owned() still transports an ABI owner.
            calls = json.loads((b.out/'llvm-manifest.json').read_text())['helper_calls']
            used = {name for unit in calls.values() for name in unit}
            assert {'scpp_owner_direct_require', 'scpp_owner_direct_take', 'scpp_owner_exact_drop_unique',
                    'scpp_owner_drop_unique'} <= used, used
            assert n['imported'] == {'owners':5,'owners3':4,'owners4':5,'owners-native':20}[profile], n
            b.check(3, 0, False)
            (b.app/'main.phs').write_text('echo strong(4);return 0;')
            assert not b.check(4, 1, True, fresh=True)['native']['imported']
            (b.app/'carrier.phs').write_text(fixture+'\n// identical IR')
            b.check(4, 0, False)
            print(profile, 'clean builds and incremental checks passed')
        finally:
            b.close()


def volume(out):
    manifest = json.loads((out/'llvm-manifest.json').read_text())
    total = owner = bodies = 0
    for name in manifest['sources'].values():
        ir = (out/name).read_text()
        total += len(ir.encode())
        user = re.sub(r'^define available_externally .*?^}', '', ir, flags=re.M | re.S)
        direct = set(re.findall(r'(?:call|invoke) \w+ @(scpp_owner_\w+)\(', user))
        assert direct == set(manifest['helper_calls'].get(name, []))
        if direct:
            owner += len(ir.encode())
            bodies += ir.count('define available_externally')
    return total, owner, bodies


def sample(work, profile, memory):
    with tempfile.TemporaryDirectory(dir=work) as tmp:
        src = sources(256,True)
        # Keep the primary shared/weak calls, add one move-only function to each owner unit.
        for i in range(0,256,8):
            name = f'p{i}.phs' if i else 'main.phs'
            src[name] += (f'function exclusive{i}(int $x):int {{ $a unique<Cell{i}> = new Cell{i}(); '
                          f'$a->n = $x; $b unique<Cell{i}> = move($a); return $b->n; }}\n')
        b = Build(Path(tmp),src)
        configure(b,'clang' if profile == 'clang' else 'threaded')
        if profile and profile != 'clang':
            b.options['llvm_imports'] = profile
        stop, peaks = threading.Event(), [0.,0.]
        thread = threading.Thread(target=monitor,args=(b.p.pid,stop,peaks))
        try:
            if memory:
                thread.start()
            row = b.check(expected(256),256,True)
            n = row['native']
            assert n['qualification_cached']
            if profile in ('owners', 'owners3', 'owners4'):
                assert n['imported'] == (64 if profile == 'owners3' else 96), n
            noop = b.check(expected(256),0,False)
            return [row['ns']/1e6,n['native_ms'],n['objects_ms'],n['link_and_publish_ms'],noop['ns']/1e6,
                    n['imported'],*n['worker_ms'].values(),(b.native/'program').stat().st_size,*peaks,*volume(b.out)]
        finally:
            stop.set()
            if memory:
                thread.join()
            b.close()


def measure(work):
    b = Build(work/'warm',{'main.phs':'return 0;'})
    configure(b,'threaded')
    b.check('')
    b.close()
    modes = ['clang',None,'owners','owners-native']
    for memory in [False,True]:
        results = {m:[] for m in modes}
        for i in range(3 if memory else 4):
            for m in modes[i:]+modes[:i]:
                results[m].append(sample(work,m,memory))
        for m,rows in results.items():
            print('memory' if memory else 'compile',m,*(round(statistics.median(col),3) for col in zip(*rows)))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--measure',action='store_true')
    parser.add_argument('--quick',action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-imports-') as tmp:
        work = Path(tmp)
        if args.measure:
            measure(work)
        else:
            validation(work)
            if not args.quick:
                fallback(work)
                revisions(work)
                demand(work)
                profiles(work)
