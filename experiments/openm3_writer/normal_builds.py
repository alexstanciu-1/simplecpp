"""Compare the unmodified OpenM3 manifest through the normal PHP CLI or a retained host."""
import argparse
import difflib
import hashlib
import json
import os
from pathlib import Path
import subprocess
from time import perf_counter

from five_edits import edit_writer, feature


def digest(data):
    return hashlib.sha256(data).hexdigest()


def trial(pin, compiler, work, case, retained):
    work.mkdir(parents=True)
    subprocess.run(['tar', '-xf', pin/'invoice.tar', '-C', work], check=True)
    app, cpp, native = (work/name for name in ('app', 'cpp', 'native'))
    config = work/'toolchain.json'
    config.write_text(json.dumps(dict(json.loads((pin/'toolchain-j12.json').read_text()), jobs=8)))
    env = dict(os.environ, XDEBUG_MODE='off',
               SCPP_SOURCE_GENERATORS=json.dumps({'openm3.models': str(pin/'openm3-modelgen')}),
               SCPP_EXPRESSION_PROVIDERS=json.dumps({'openm3.orm': {'executable': str(pin/'openm3-query-provider')}}))
    command = ['php8.5', compiler/'compiler/main.php', 'build', app/'module.json',
               compiler/'build/clang/native-layout/facts.json', cpp, native, config]
    results = []
    host = None

    def stop():
        if host is not None:
            host.stdin.close()
            assert host.wait() == 0

    def build(phase):
        nonlocal host
        log = native/'.ninja_log'
        offset = len(log.read_bytes()) if log.exists() else 0
        start = perf_counter()
        if retained:
            if host is None:
                host = subprocess.Popen(['php8.5', Path(__file__).with_name('normal_host.php').resolve(),
                                         compiler, app/'module.json', cpp, native, config], cwd=app, env=env,
                                        stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
            host.stdin.write('build\n')
            host.stdin.flush()
            report = json.loads(host.stdout.readline())
        else:
            proc = subprocess.run(command, cwd=app, env=env, capture_output=True, text=True)
            if proc.returncode:
                raise RuntimeError(proc.stderr or proc.stdout)
            report = json.loads(proc.stdout)
        wall = (perf_counter()-start)*1000
        assert 'error' not in report, report
        n = report['native']
        assert n['exit_code'] == 0, n
        events = [row.split('\t') for row in log.read_bytes()[offset:].decode().splitlines() if not row.startswith('#')]
        checks = []
        for args in [[], ['--sql'], ['--sync', 'snapshots/invoice-partial.json'],
                     ['--resolve', 'App.Invoices.Number'], ['--audit']]:
            p = subprocess.run([native/'program', r'Omi\OpenM3\InvoiceProject', *args],
                               cwd=app/'samples/invoice', env=env, capture_output=True)
            if args == ['--audit'] and phase in ('first', 'restart', 'noop'):
                assert p.returncode == 0
                assert p.stdout == b'models 5 tables 5\ncolumns 20 relations 5\nindexed 4 sequences 1\n'
            else:
                assert p.returncode == (2 if args == ['--audit'] else 0)
            checks.append([p.returncode, digest(p.stdout), digest(p.stderr)])
        record = dict(phase=phase, wall_ms=round(wall, 2), native_ms=n['native_ms'],
                      events=events, checks=checks, preparation=report.get('preparation'),
                      rebuilt=report.get('rebuilt'))
        results.append(record)
        print(work.name, phase, round(wall), len(events), flush=True)
        (work/'results.json').write_text(json.dumps(results, indent=2))

    try:
        build('cold')
        files = ['samples/invoice/main.phs', 'samples/invoice/app/load_models.phs', 'modules/orm/schema.phs',
                 'modules/orm/mariadb/ddl.phs', 'modules/orm/mariadb/schema_sync.phs',
                 'samples/invoice/app/invoice_writes.phs']
        old = {f: (app/f).read_bytes() for f in files}
        feature(app, include_sync=case == 'ordinary')
        if case == 'writer':
            edit_writer(app)
        new = {f: (app/f).read_bytes() for f in files if (app/f).read_bytes() != old[f]}
        assert len(new) == 5
        diff = ''.join(line for f in new for line in difflib.unified_diff(
            old[f].decode().splitlines(True), new[f].decode().splitlines(True), f, f))
        (work/'workload.diff').write_text(diff)
        build('first')
        for f in new:
            (app/f).write_bytes(old[f])
        build('repeat')
        stop()
        host = None
        for f, data in new.items():
            (app/f).write_bytes(data)
        build('restart')
        build('noop')
        assert results[0]['checks'] == results[2]['checks']
        assert results[1]['checks'] == results[3]['checks'] == results[4]['checks']
        assert not results[4]['events']
        if not retained:
            assert results[4]['rebuilt'] is False
    finally:
        stop()


def compare(reference, candidate):
    assert (reference/'workload.diff').read_bytes() == (candidate/'workload.diff').read_bytes()
    before = json.loads((reference/'results.json').read_text())
    after = json.loads((candidate/'results.json').read_text())
    assert len(before) == len(after) == 5
    for old, new in zip(before, after):
        assert old['phase'] == new['phase'] and old['checks'] == new['checks']
        if new['phase'] in ('first', 'repeat', 'restart'):
            for build in (old, new):
                actions = [e[3] for e in build['events']]
                assert actions.count('program') == 1
                assert not any(name.endswith('.pch') for name in actions)
        print(f"{new['phase']:8s} {old['wall_ms']:8.1f} -> {new['wall_ms']:8.1f} ms")


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ['pin', 'compiler', 'work']:
        parser.add_argument(name, type=Path)
    parser.add_argument('case', choices=['ordinary', 'writer'])
    parser.add_argument('--retained', action='store_true')
    parser.add_argument('--compare', type=Path, help='Compare with a completed reference work directory.')
    args = parser.parse_args()
    trial(args.pin.resolve(), args.compiler.resolve(), args.work.resolve(), args.case, args.retained)
    if args.compare:
        compare(args.compare, args.work)
