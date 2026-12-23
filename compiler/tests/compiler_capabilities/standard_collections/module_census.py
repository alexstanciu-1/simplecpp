"""On-demand optional SDK grant and non-handle callback survey. Run at checkout root.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/module_census.py WORK

WORK/sdk-cpp/current must identify a full ten-module publication. The production
providers must also be built. Outputs stay under WORK. Unexpected diagnostics or
parity differences fail this survey. The known lowering gap is counted separately
so future fixes can turn whole rows green without preserving an error as a contract.
"""
from collections import Counter
import json
from pathlib import Path
import shutil
import sys
import tempfile

from census import compile_one
from run import FLAGS, ROOT, TARGETS, run

MODULES = {'regex', 'json', 'curl', 'io', 'mysqli', 'process', 'ui', 'filesystem', 'datetime', 'numeric'}


def inventory(trial, sdk):
    report = run('php', Path(__file__).with_suffix('.php'), sdk.parent, sdk.name).stdout
    (trial/'grants.json').write_text(report)
    inventory = json.loads(report)
    grants = inventory['grants']
    assert {m.removeprefix('runtime-') for m in grants} == MODULES, grants.keys()
    totals = Counter()
    missing = []
    for module, groups in grants.items():
        counts = {name: len(entries) for name, entries in groups.items()}
        totals.update(counts)
        print(module, counts)
        for group, entries in groups.items():
            missing.extend((module, group, key) for key, allowed in entries.items() if not allowed)
    print('Totals', dict(totals), flush=True)
    assert not missing, missing
    return inventory['records']


def cases(name, record):
    kind = 'int' if 'int' in record else 'bool'
    field = record[kind]
    yield 'argument', f'''function check_arg({name} $x): int {{
    $cb function<int({name})> = fn($arg) => 7;
    return $cb($x);
}}
return 0;
'''
    yield 'result', f'''function check_result({name} $x): int {{
    $cb function<{name}()> = fn() => $x;
    $saved = $cb();
    return 0;
}}
return 0;
'''
    yield 'capture', f'''function check_capture({name} $x): {kind} {{
    $cb function<{kind}()> = fn() => $x->{field};
    return $cb();
}}
return 0;
'''


def probe(trial, sdk, records):
    outcomes = {}
    counts = Counter()
    for profile, cwd, layout in [('production', ROOT, ROOT/'build/clang'), ('sdk', trial/'isolated', sdk)]:
        fields = dict(cxx='clang++', cache=str(trial/'cache'), flags=list(FLAGS))
        if profile == 'sdk':
            fields['sdk'] = dict(root=str(sdk.parent), sha256=sdk.name)
        else:
            fields['flags'].extend(['-I', str(ROOT/'runtime/generated/public')])
        config = trial/(profile + '.json')
        config.write_text(json.dumps(fields))
        for target in TARGETS:
            for name, record in records.items():
                for role, body in cases(name, record):
                    label = name + '-' + role
                    row = compile_one(cwd, layout, config, trial/profile/target/label, body, target,
                                      modules=[record['module']])
                    outcomes.setdefault(label, {})[profile + '-' + target] = row
                    counts[tuple(row)] += 1
    (trial/'callbacks.json').write_text(json.dumps(outcomes, indent=2))
    print(len(records), 'records,', sum(counts.values()), 'builds', counts)
    for label, rows in outcomes.items():
        node = 'ast_closure_capture' if label.endswith('-capture') else 'ast_lambda_expression'
        gap = ['source', 'Unsupported scalar lowering: scpp\\compiler\\' + node]
        assert all(row == gap for row in rows.values()) or all(
            row == ['run', 0, '', ''] for row in rows.values()), (label, rows)


def main():
    work = Path(sys.argv[1]).resolve()
    pin = work/'sdk-cpp'
    trial = Path(tempfile.mkdtemp(prefix='module-census-', dir=work))
    print('Trial', trial, flush=True)
    sdk = pin/(pin/'current').read_text().strip()
    records = inventory(trial, sdk)
    assert len(records) >= 8, records
    for folder in ('compiler', 'tools/layout_probe', 'tools/api_generator/php'):
        shutil.copytree(ROOT/folder, trial/'isolated'/folder, ignore=shutil.ignore_patterns('tests', 'examples', 'docs'))
    probe(trial, sdk, records)


if __name__ == '__main__':
    main()
