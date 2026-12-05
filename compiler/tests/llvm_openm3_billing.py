"""Run the OpenM3 billing-small workload and five-file edit against a generated model directory."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import time

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('model', type=Path)
parser.add_argument('build', type=Path)
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++')
parser.add_argument('--layout', action='store_true', help='Compare two independent layout edits with fresh LLVM builds')
parser.add_argument('--jobs', type=int, default=8)
args = parser.parse_args()
compiler = Path(__file__).resolve().parents[1]
build = args.build.resolve()
names = ('carrier_manifest', 'contract_calendar', 'milestone_billing', 'remittance', 'returns')
expected = b'Billing workflows passed.\n'

with tempfile.TemporaryDirectory(prefix='llvm-openm3-billing-') as tmp:
    work = Path(tmp)
    app = work/'model'
    shutil.copytree(args.model, app)
    manifest = json.loads((app/'openm3.module.json').read_text())
    (app/'module.json').write_text(json.dumps(manifest))
    units = manifest['sources']
    original, edited = {}, {}
    for name in names:
        path, = [app/u for u in units if Path(u).name == name+'.phs']
        original[path] = path.read_text()
        edited[path], count = re.subn(r'^(\s*)throw new Exception\("([^"\n]+)"\);',
            lambda m: m[1]+'throw new Exception(\n'+m[1]+f'    "[edit {name}] '+m[2]+'");',
            original[path], count=10, flags=re.M)
        assert count == 10, path

    command = [sys.executable, compiler/'tools/llvm/native_build.py', work/'ir', work/'native',
               build/'libscpp_runtime.a', '--project', app, '--facts', build/'native-layout/facts.json',
               '--php', args.php, '--clang', args.clang, '--worker', build/'scpp_llvm_worker',
               '--jobs', str(args.jobs), '--compile-flag=-O2', '--resident']
    print(json.dumps({'sources': len(units), 'bytes': sum((app/u).stat().st_size for u in units)}), flush=True)
    if args.layout:
        def modules(folder):
            return {p.name: hashlib.sha256(p.read_bytes()).digest() for p in folder.glob('*.ll')}

        for name in ('PaymentAllocation', 'Product'):
            # Give both models the same cold starting state and a fully resident frontend.
            ir = work/(name+'-resident-ir')
            resident_command = command.copy()
            resident_command[2:4] = [ir, work/(name+'-resident-native')]
            path, = [app/u for u in units if Path(u).name == name+'.phs']
            previous = path.read_text()
            # Insert before existing properties to exercise changed offsets in reused callers.
            key = 'data class '+name+' {'
            assert previous.count(key) == 1
            changed_model = previous.replace(key, key+'\n  public int $LayoutRevision = 17;')
            with subprocess.Popen(resident_command, text=True, stdin=subprocess.PIPE, stdout=subprocess.PIPE) as process:
                try:
                    for stage in ('baseline', 'insert', 'restore'):
                        if stage != 'baseline':
                            path.write_text(changed_model if stage == 'insert' else previous)
                        start = time.monotonic()
                        process.stdin.write('build\n')
                        process.stdin.flush()
                        report = json.loads(process.stdout.readline())
                        elapsed = (time.monotonic()-start)*1000
                        assert 'error' not in report, report
                        run = subprocess.run([report['executable']], capture_output=True, timeout=30)
                        assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), run
                        current = modules(ir)
                        assert len(current) == len(units)
                        if stage == 'baseline':
                            base_ir = current
                            continue
                        rebuilt = sorted(u.split('/', 1)[1] for u in report['objects'])
                        assert str(path.relative_to(app)) in rebuilt and report['linked'], report
                        if stage == 'insert':
                            fresh = command[:-1].copy()
                            fresh[2:4] = [work/(name+'-ir'), work/(name+'-native')]
                            clean = json.loads(subprocess.check_output(fresh))
                            assert modules(work/(name+'-ir')) == current
                            oracle = subprocess.run([clean['executable']], capture_output=True, timeout=30)
                            assert (oracle.returncode, oracle.stdout, oracle.stderr) == (0, expected, b'')
                            # Observe the added field on a record the billing workflow actually constructs.
                            caller, variable = (('billing/settlement.phs', '$entry') if name == 'PaymentAllocation'
                                                else ('tests/partial_sale.phs', '$product'))
                            site = app/caller
                            source = site.read_text()
                            construction = source.index(variable+' '+name+' = {')
                            end = source.index('};', construction) + 2
                            site.write_text(source[:end] + '\n        echo "[field=", '+variable+'->LayoutRevision, "]";' + source[end:])
                            for observe in (True, False):
                                if not observe:
                                    site.write_text(source)
                                process.stdin.write('build\n')
                                process.stdin.flush()
                                check = json.loads(process.stdout.readline())
                                assert [u.split('/', 1)[1] for u in check['objects']] == [caller], check
                                observed = subprocess.run([check['executable']], capture_output=True, timeout=30)
                                assert observed.returncode == 0 and not observed.stderr, observed
                                if observe:
                                    assert b'[field=17]' in observed.stdout
                                    assert observed.stdout.replace(b'[field=17]', b'') == expected, observed
                                else:
                                    assert observed.stdout == expected and modules(ir) == current
                            affected = rebuilt
                        else:
                            assert current == base_ir and rebuilt == affected
                        print(json.dumps({'model': name, 'stage': stage, 'objects': rebuilt,
                                          'elapsed_ms': round(elapsed, 1), 'prepared': report['publication']['prepared'],
                                          'compile_ms': round(report['compile_ms'], 1), 'link_ms': round(report['link_ms'], 1)}), flush=True)
                finally:
                    process.stdin.close()
            assert process.returncode == 0
            # Reapply after stopping the host, using its saved publication and native object cache.
            path.write_text(changed_model)
            start = time.monotonic()
            restarted = json.loads(subprocess.check_output(resident_command, input=b'build\n'))
            elapsed = (time.monotonic()-start)*1000
            rebuilt = sorted(u.split('/', 1)[1] for u in restarted['objects'])
            assert rebuilt == affected and restarted['linked'] and modules(ir) == modules(work/(name+'-ir'))
            observed = subprocess.run([restarted['executable']], capture_output=True, timeout=30)
            assert (observed.returncode, observed.stdout, observed.stderr) == (0, expected, b'')
            print(json.dumps({'model': name, 'stage': 'restart-insert', 'objects': rebuilt,
                              'elapsed_ms': round(elapsed, 1), 'prepared': restarted['publication']['prepared'],
                              'compile_ms': round(restarted['compile_ms'], 1), 'link_ms': round(restarted['link_ms'], 1)}), flush=True)
            path.write_text(previous)
        sys.exit(0)
    for stages in [('cold', 'edit', 'revert'), ('restart-edit', 'no-op')]:
        with subprocess.Popen(command, text=True, stdin=subprocess.PIPE, stdout=subprocess.PIPE) as process:
            try:
                for stage in stages:
                    changed = stage in ('edit', 'restart-edit', 'no-op')
                    if stage in ('edit', 'revert', 'restart-edit'):
                        for path, content in (edited if changed else original).items():
                            path.write_text(content)
                    start = time.monotonic()
                    process.stdin.write('build\n')
                    process.stdin.flush()
                    report = json.loads(process.stdout.readline())
                    elapsed = (time.monotonic()-start)*1000
                    assert 'error' not in report, report
                    wanted = set(units) if stage == 'cold' else (set() if stage == 'no-op' else {str(p.relative_to(app)) for p in edited})
                    actual = {u.split('/', 1)[1] for u in report['objects']}
                    assert actual == wanted and report['compiled_objects'] == len(wanted), (stage, actual ^ wanted)
                    assert report['linked'] == bool(wanted), report
                    exe = Path(report['executable'])
                    run = subprocess.run([exe], capture_output=True, timeout=30)
                    assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), run
                    data = exe.read_bytes()
                    assert all((f'[edit {n}] '.encode() in data) == changed for n in names)
                    print(json.dumps({'stage': stage, 'elapsed_ms': round(elapsed, 1),
                                      'objects': len(actual), 'compile_ms': round(report['compile_ms'], 1),
                                      'link_ms': round(report['link_ms'], 1)}), flush=True)
            finally:
                process.stdin.close()
        assert process.returncode == 0
