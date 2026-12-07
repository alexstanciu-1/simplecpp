"""Compare provider cache publications and request counts with an independently supplied compiler checkout."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

from provider_site_reuse import PROVIDER, ROOT


def verify(work, mode, baseline, facts):
    app = work / 'billing'
    app.mkdir(parents=True)
    provider = work / 'provider'
    provider.write_text(PROVIDER)
    provider.chmod(0o755)
    (app / 'schema').write_text('1')
    (app / 'module.json').write_text(json.dumps({
        'entry': 'main.phs', 'sources': ['main.phs', 'queries.phs'],
        'expression_providers': {'query': {'provider': 'fixture', 'inputs': ['schema'], 'site_cache': mode}},
    }))
    main = app / 'main.phs'
    main.write_text('data struct App { public int $value; }\nfunction seed(): int { return 7; }\nreturn 0;')
    queries = app / 'queries.phs'
    queries.write_text('function first(): App { $id = seed(); return query { $id }; }\n'
                       'function second(): App { $id = 2; return pick(1, query { $id }); }\n'
                       'function pick(int $n, App $value): App { return $value; }\n'
                       'class query {} function ordinary(query $value): query { return $value; }')
    log = work / 'requests'
    env = dict(os.environ, REQUEST_LOG=str(log), XDEBUG_MODE='off',
               SCPP_EXPRESSION_PROVIDERS=json.dumps({'fixture': {'executable': str(provider)}}))
    previous, current = work / 'previous', work / 'current'

    def run(root, out, expected):
        log.write_text('')
        result = subprocess.run(['php', root / 'compiler/main.php', 'project', app, facts, out],
                                env=env, capture_output=True, text=True, timeout=30)
        assert result.returncode == 0, result.stderr
        counts = Counter(json.loads(line)[1] for line in log.read_text().splitlines())
        assert counts == Counter(dict(zip(('source', 'parse', 'generate'), expected))), (mode, counts, expected)
        manifest = json.loads((out / 'manifest.json').read_bytes())
        cache, = manifest['build']['provider_sites'].values()
        sites = cache['billing/queries.phs']['sites']
        assert len(sites) == 2
        return sites, cache, json.loads(result.stdout)['rebuilt']

    def compare(expected):
        old = run(baseline, previous, expected)
        new = run(ROOT, current, expected)
        # Compare the full wire schema, keyed site IDs, request digests and exact companion source bytes.
        assert old[:2] == new[:2]
        return new

    initial, _, _ = run(baseline, previous, (1, 2, 2))
    shutil.copytree(previous, current, symlinks=True)
    # Force both compilers past whole-bundle reuse and through the baseline provider cache.
    with main.open('a') as f:
        f.write('\n// revisit unchanged query sites')
    sites, _, rebuilt = compare((0, 0, 0))
    assert rebuilt and sites == initial
    sites, _, rebuilt = compare((0, 0, 0))
    assert not rebuilt and sites == initial
    queries.write_text('// move both opening braces\n' + queries.read_text())
    sites, _, _ = compare((0, 0, 0) if mode == 'block' else (1, 2, 2))
    assert sites == initial
    original = main.read_text()
    main.write_text(original.replace('int { return 7;', 'string { return "seven";'))
    sites, _, _ = compare((1, 1, 1))
    assert sites.keys() == initial.keys()
    assert sum(sites[name]['code'] != row['code'] for name, row in initial.items()) == 1
    main.write_text(original)
    sites, _, _ = compare((1, 1, 1))
    assert sites == initial
    print(f'{mode}: baseline import, no-op, moved blocks, cross-file capture edit and recovery passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('baseline', type=Path, help='baseline checkout with matching generated compiler APIs and runtime')
    parser.add_argument('build', type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as tmp:
        for mode in ('file', 'block'):
            verify(Path(tmp) / mode, mode, args.baseline.resolve(), args.build.resolve() / 'native-layout/facts.json')
