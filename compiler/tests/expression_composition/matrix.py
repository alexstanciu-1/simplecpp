"""Generate and run the 22 by 18 GC15 expression matrix with independent verdicts."""
import argparse
from collections import Counter
from concurrent.futures import ThreadPoolExecutor, as_completed
from dataclasses import asdict
import json
import os
from pathlib import Path
import subprocess
import sys
import time
import traceback

import depth
from matrix_cases import Case, CONSUMERS, DEPTHS, MODEL, PRODUCERS, async_controls, intersection

ROOT = Path(__file__).resolve().parents[3]
DELAY = 'async function delayed():int {echo "A";await async_sleep_ms(1);echo "B";return 3;}'
SAMPLE = ['index.operator', 'prefix.update', 'literal.mutable', 'throw.argument', 'field.field_receiver']
EAGER = {
    'initializer': '$x int=@;',
    'argument': 'consume(three(),@,seven());',
    'operator': 'echo @+7;',
    'rhs': '$x int=1; $x=@;',
    'return': 'return @;',
}


def eager(name):
    statement = EAGER[name].replace('@', '(throw Exception::make("stop"))')
    decl = f'function eager_{name}():int {{echo "B";{statement}}}'
    expected = 'BX'
    if name == 'argument':
        decl += '\nfunction consume(int $first,int $second,int $third):void {echo "called";}'
        expected = 'BFX'
    return Case('eager.' + name, decl, f'try {{eager_{name}(); echo "late";}} catch(Exception $e) {{echo "X";}}', expected)


def inventory():
    cells = [intersection(p, c) for c in CONSUMERS for p in PRODUCERS]
    assert len({cell.name for cell in cells}) == 22 * 18
    assert all(bool(cell.error) != bool(cell.expected) for cell in cells)
    return cells


def program(cases):
    if cases[0].name.startswith('depth.'):
        assert len(cases) == 1
        return cases[0].main, cases[0].expected
    helpers = dict.fromkeys(case.declarations for case in cases)
    delay = DELAY if any(case.asynchronous for case in cases) else ''
    main = '\n'.join(f'echo "{case.name}:"; {case.main} echo "|";' for case in cases)
    source = '\n'.join([MODEL, delay, *helpers, main, 'return 8;'])
    return source, ''.join(f'{case.name}:{case.expected}|' for case in cases)


def save(path, value):
    path.write_text(json.dumps(value, indent=2) + '\n')


def command(work, label, cmd, timeout=90):
    save(work / (label + '.json'), list(map(str, cmd)))
    with (work / (label + '.stdout')).open('wb') as stdout, (work / (label + '.stderr')).open('wb') as stderr:
        code = subprocess.run(cmd, stdout=stdout, stderr=stderr, timeout=timeout, cwd=work).returncode
    return code, (work / (label + '.stdout')).read_text(), (work / (label + '.stderr')).read_text()


def execute(work, cases, sdk):
    source, expected = program(cases)
    app = work / 'app'
    app.mkdir()
    save(app / 'module.json', dict(name='app', entry='main.phs', general_api=True, sources=['main.phs']))
    (app / 'main.phs').write_text(source)
    (work / 'expected.txt').write_text(cases[0].error or expected)
    if sdk:
        cmd = [sdk / 'scpp', 'build', app]
    else:
        config = work / 'config.json'
        save(config, dict(cxx='clang++', cache=str(work.parent / 'cache'),
                          flags=['-std=c++23', '-stdlib=libc++', '-O0', '-I', str(ROOT / 'runtime/generated/public')]))
        cmd = [os.getenv('PHP_EXECUTABLE', 'php'), ROOT / 'compiler/main.php', 'build', app,
               ROOT / 'build/clang/native-layout/facts.json', work / 'gen', work / 'bin', config, '--ir-cpp']
    status, stdout, stderr = command(work, 'build', cmd)
    error = stderr + stdout
    if cases[0].error:
        assert len(cases) == 1
        if status and cases[0].error in error and 'main.phs:' in error and 'Internal compiler error' not in error:
            return 'pass', ''
        return 'fail', 'expected ' + cases[0].error + ', got ' + (error[:600] if status else 'acceptance')
    if status:
        return 'fail', 'build failed: ' + error[:700]
    if sdk:
        executable = Path(stdout.strip())
        generated = app / '.scpp/debug/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        if not manifest['sources'] or manifest.get('support_sources') or manifest.get('native_sources'):
            return 'fail', 'missing LLVM IR or unexpected native support'
        for i, path in enumerate(manifest['sources'].values()):
            code, out, err = command(work, f'opt-{i}', ['opt-18', '-passes=verify', '-disable-output', generated / path])
            if code:
                return 'fail', 'opt-18: ' + (err + out)[:700]
    else:
        executable = Path(json.loads(stdout)['native']['executable'])
    status, actual, stderr = command(work, 'program', [executable], timeout=10)
    if (status, actual, stderr) != (8, expected, ''):
        return 'fail', f'expected 8 {expected!r}, got {status} {actual!r} {stderr!r}'[:850]
    return 'pass', ''


def check(directory, cases, sdk):
    # A failed batch is split so unrelated cases still run. Keep the failed
    # aggregate intact alongside isolated reproducers, including all streams.
    directory.mkdir()
    started = time.monotonic()
    try:
        status, detail = execute(directory, cases, sdk)
    except Exception:
        detail = traceback.format_exc()
        (directory / 'exception.txt').write_text(detail)
        status = 'fail'
    elapsed = round(time.monotonic() - started, 3)
    save(directory / 'result.json', dict(cases=[c.name for c in cases], status=status, detail=detail, seconds=elapsed))
    if status == 'fail' and len(cases) > 1:
        mid = len(cases) // 2
        rows = check(directory / 'left', cases[:mid], sdk) + check(directory / 'right', cases[mid:], sdk)
        if all(r['status'] == 'pass' for r in rows):
            rows.append(dict(name='batch.' + directory.name, verdict='execute', status='fail',
                             detail=detail, path=str(directory), seconds=elapsed))
        return rows
    return [dict(name=c.name, verdict=c.verdict, status=status, detail=detail,
                 path=str(directory), seconds=elapsed) for c in cases]


def batches(cases, size):
    groups = {}
    for case in cases:
        if case.error or case.name.startswith(('depth.', 'eager.')) or case.asynchronous:
            yield [case]
        else:
            group = groups.setdefault(case.name.split('.')[1], [])
            group.append(case)
    for group in groups.values():
        for i in range(0, len(group), size):
            yield group[i:i+size]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path, help='also run LLVM 2 using this published SDK')
    parser.add_argument('--async-sdk', type=Path, help='cooperative SDK for the LLVM 2 await row')
    parser.add_argument('--backend', choices=['cpp', 'llvm2', 'both'])
    parser.add_argument('--out', type=Path, required=True, help='fresh results directory')
    parser.add_argument('--all', action='store_true', help='all cells, both depth families and separate direct eager checks')
    parser.add_argument('--list', action='store_true', help='write full static inventory and exit')
    parser.add_argument('--case', action='append', default=[], help='producer.consumer, repeatable')
    parser.add_argument('--depth', action='append', type=int, default=[], choices=DEPTHS)
    parser.add_argument('--eager', action='store_true')
    parser.add_argument('--jobs', type=int, default=1)
    parser.add_argument('--batch-size', type=int, default=10)
    args = parser.parse_args()
    if args.jobs < 1 or args.batch_size < 1:
        parser.error('jobs and batch size must be positive')
    out = args.out.resolve()
    out.mkdir(parents=True, exist_ok=True)
    if any(out.iterdir()):
        parser.error('choose a fresh --out directory')
    cells = inventory()
    save(out / 'inventory.json', [dict(**asdict(c), verdict=c.verdict) for c in cells])
    print('static matrix', len(cells), dict(Counter(c.verdict for c in cells)), flush=True)
    if args.list:
        return 0
    selected = args.case or ([] if args.all or args.depth or args.eager else SAMPLE)
    by_name = {c.name: c for c in cells}
    if set(selected) - set(by_name):
        parser.error('unknown case ' + str(set(selected) - set(by_name)))
    cases = cells.copy() if args.all else [by_name[k] for k in dict.fromkeys(selected)]
    for level in DEPTHS if args.all else dict.fromkeys(args.depth):
        for label, (source, expected) in depth.cases(level).items():
            cases.append(Case(f'depth.{label}.{level}', '', source, expected.decode()))
    if args.all or args.eager:
        cases += [eager(label) for label in EAGER]
    os.environ['XDEBUG_MODE'] = 'off'
    backends = args.backend or ('both' if args.sdk else 'cpp')
    if backends != 'cpp' and not args.sdk:
        parser.error('LLVM 2 requires --sdk')
    jobs = []
    for backend in ('cpp', 'llvm2') if backends == 'both' else [backends]:
        base = out / backend
        base.mkdir()
        controls = list(async_controls(cases, backend == 'llvm2'))
        for i, batch in enumerate(batches(cases + controls, args.batch_size)):
            sdk = None
            if backend == 'llvm2':
                sdk = (args.async_sdk or args.sdk) if batch[0].asynchronous else args.sdk
                sdk = sdk.resolve()
            jobs.append((backend, base / f'{i:03}-{batch[0].name}', batch, sdk))
    save(out / 'invocation.json', dict(args=sys.argv, root=str(ROOT), jobs=len(jobs)))
    rows = []
    with (out / 'outcomes.jsonl').open('w') as stream, ThreadPoolExecutor(max_workers=args.jobs) as pool:
        futures = {pool.submit(check, path, batch, sdk): backend for backend, path, batch, sdk in jobs}
        for future in as_completed(futures):
            for row in future.result():
                row['backend'] = futures[future]
                row['group'] = row['name'].split('.')[0] if row['name'].startswith(('eager.', 'depth.', 'batch.', 'async_control.')) else 'matrix'
                stream.write(json.dumps(row) + '\n')
                stream.flush()
                if row['status'] != 'pass':
                    print(row['backend'], row['name'], row['detail'][:350], flush=True)
                rows.append(row)
    summary = Counter(f"{r['backend']}.{r['group']}.{r['status']}" for r in rows)
    save(out / 'summary.json', dict(summary))
    print(dict(summary))
    return int(any(r['status'] != 'pass' for r in rows))


if __name__ == '__main__':
    raise SystemExit(main())
