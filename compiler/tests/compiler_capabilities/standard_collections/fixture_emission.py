"""On-demand collection emission audit. WORK contains sdk-cpp and sdk-llvm publications."""
import argparse
import collections
import concurrent.futures
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[4]
FIXTURES = ROOT/'compiler/tests/fixtures/lowered_ir'
# compatibility.py already tests these with application-specific runtime oracles.
COVERED = {name + '_module' for name in ('runtime', 'json', 'io', 'process', 'datetime', 'numeric', 'regex')}
TYPES = re.compile(rb'\b(?:vector|hash)\s*<')
MODES = ('cpp', 'llvm')
# lowered_ir_errors.py injects one compiler mirror source into each of these projects.
MIRROR = {'scope_inventory_order': '03_parse/collect/scope.phs',
          'sorted_key_vectors': 'compiler/sorted_keys.phs', 'string_flags': 'compiler/string_flags.phs'}


def projects():
    """Use manifest source lists or the ordinary main.phs plus siblings rule in lowered_ir.php."""
    for folder in sorted({p.parent for p in FIXTURES.rglob('*.phs')}):
        name = folder.relative_to(FIXTURES).as_posix()
        if name in COVERED or folder.name == 'catalog':
            continue
        manifest = folder/'module.json'
        sources = sorted(folder.glob('*.phs'))
        if manifest.exists():
            data = json.loads(manifest.read_text())
            if set(data.get('dependencies', {})) - {'runtime'}:
                raise ValueError(f'Unreviewed dependency in {name}')
            if 'sources' in data:
                sources = [folder/p for p in data['sources']]
            if name in MIRROR:
                sources.append(ROOT/'compiler-scpp'/MIRROR[name])
            yield name, sources, data
        elif (folder/'main.phs').exists():
            yield name, sources, None
        else:
            for source in sources:
                yield source.relative_to(FIXTURES).as_posix(), [source], None


def stage_project(app, sources, manifest):
    app.mkdir()
    for source in sources:
        shutil.copyfile(source, app/source.name)
    if manifest is None:
        entry = 'main.phs' if len(sources) > 1 else sources[0].name
        manifest = {'name': 'app', 'general_api': True, 'sources': [s.name for s in sources], 'entry': entry}
    (app/'module.json').write_text(json.dumps(manifest))
    return manifest


def check_surface(name, runs):
    """Compare distinct resolved types within each compilation, before lowering."""
    baseline = runs['production-cpp']['surface']
    installed = runs['cpp-cpp']['surface']
    for label, run in runs.items():
        expected = baseline if label.startswith('production-') else installed
        if run['surface'] != expected or not expected['facts']:
            raise AssertionError((name, label, run, expected))
    if installed['native'] or baseline['applied'] or any(
            baseline[family] != installed[family] for family in ('vector', 'hash')):
        raise AssertionError((name, baseline, installed))


def element_rejection(runs):
    """Report a common blocker only when every SDK pairing has the same sole cause."""
    installed = [runs[f'{provider}-{target}'] for provider in MODES for target in MODES]
    if any(run['stage'] != 'prepare' for run in installed):
        return False
    messages = {run['message'] for run in installed}
    lines = installed[0]['message'].splitlines()
    return len(messages) == 1 and bool(lines) and all(
        ': Generic record argument must satisfy Element: ' in line for line in lines)


def audit(project, work):
    name, sources, manifest = project
    with tempfile.TemporaryDirectory(dir=work) as temporary:
        base = Path(temporary)
        app = base/'app'
        manifest = stage_project(app, sources, manifest)
        modules = manifest.get('dependencies', {}).get('runtime', {}).get('modules', [])
        runs = {}
        missing = {}
        for profile in ('production', *MODES):
            sdk = work/f'sdk-{profile}'
            if profile != 'production':
                pinned = sdk/(sdk/'current').read_text().strip()
                missing[profile] = [m for m in modules if not (pinned/f'{m}.module.json').is_file()]
            for backend in MODES:
                label = f'{profile}-{backend}'
                out = base/label
                out.mkdir()
                cmd = ['php', Path(__file__).with_suffix('.php'), app, out, backend,
                       '-' if profile == 'production' else sdk, work/'sdk-cpp']
                p = subprocess.run(cmd, cwd=ROOT, capture_output=True, timeout=30)
                if p.returncode or p.stderr:
                    raise RuntimeError((name, label, p.returncode, p.stderr[-500:], p.stdout[-500:]))
                runs[label] = json.loads(p.stdout)
        failed = {k for k, v in runs.items() if v['stage'] != 'ok'}
        production = {k for k in failed if k.startswith('production-')}
        if all(missing.values()) and all(
                runs[f'{profile}-{backend}']['stage'] == 'load' and
                runs[f'{profile}-{backend}']['message'] in {f'Unknown submodule: runtime::{m}' for m in missing[profile]}
                for profile in MODES for backend in MODES):
            status = 'module-off'
        elif production:
            status = 'production-failed'
        elif not failed:
            check_surface(name, runs)
            status = 'emitted'
        elif element_rejection(runs):
            status = 'element-rejected'
        else:
            status = 'installed-only'
        return {'case': name, 'status': status, 'missing': missing, 'runs': runs}


def check_execution(work, trials, emitted):
    """Require one successful six-way runtime observation per emitted project."""
    modes = {p+'-'+t for p in ('production', *MODES) for t in MODES}
    pins = {(work/('sdk-'+p)/'current').read_text().strip() for p in MODES}
    covered = set()
    for trial, suffix in zip(trials, ('', '', '_module'), strict=True):
        if {path.name for path in (trial/'installed').iterdir()} != pins:
            raise ValueError(f'Publication changed since {trial}')
        with (trial/'results.jsonl').open() as results:
            for line in results:
                row = json.loads(line)
                name = row['name'] + suffix
                if name in covered:
                    raise ValueError(f'Duplicate execution for {name}')
                rows = row['rows']
                if (set(row['passed']) != modes or set(rows) != modes or rows['production-cpp'][0] != 'pass'
                        or any(result != rows['production-cpp'] for result in rows.values())):
                    raise ValueError(f'Incomplete or divergent execution for {name}')
                covered.add(name)
    if covered != emitted:
        raise ValueError(f'Missing executions {sorted(emitted-covered)}, extra {sorted(covered-emitted)}')
    print(f'{len(covered)} emitted projects verified in all {len(modes)} configurations', file=sys.stderr)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--jobs', choices=range(1, 5), type=int, default=2)
    parser.add_argument('--only', action='append')
    parser.add_argument('--all', action='store_true', help='Include implicit and non-collection control projects')
    parser.add_argument('--execution', type=Path, nargs=3, metavar=('ORACLES', 'CONTROLS', 'SERVICES'),
                        help='Cross-check the three Trial directories against the full emission inventory')
    args = parser.parse_args()
    if args.execution and (not args.all or args.only):
        parser.error('--execution requires --all without --only')
    work = args.work.resolve(strict=True)
    cases = [p for p in projects() if (not args.only or p[0] in args.only)
             and (args.all or any(TYPES.search(s.read_bytes()) for s in p[1]))]
    if not cases or len(cases) > 150 or args.only and set(args.only) - {p[0] for p in cases}:
        parser.error('Check fixture selection and audit bounds')
    counts = collections.Counter()
    emitted = set()
    with concurrent.futures.ThreadPoolExecutor(args.jobs) as pool:
        for row in pool.map(lambda case: audit(case, work), cases):
            counts[row['status']] += 1
            if row['status'] == 'emitted':
                emitted.add(row['case'])
            print(json.dumps(row), flush=True)
    print(dict(counts), file=sys.stderr)
    if args.execution:
        check_execution(work, args.execution, emitted)
    if counts['installed-only'] or counts['element-rejected'] or counts['production-failed']:
        raise SystemExit(1)


if __name__ == '__main__':
    main()
