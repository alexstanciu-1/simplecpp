"""Compare manifest activation, diagnostics and authored provider fingerprints with a baseline checkout."""
from pathlib import Path
import json
import os
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]
LOAD = r"""
require $argv[1].'/compiler/boot.php';
try {
    $s = (new scpp\compiler\Module_Loader($argv[3]))->load($argv[2]);
    $edges = [];
    foreach ($s->modules as $name => $m) $edges[$name] = array_keys($m->dependencies);
    echo json_encode([$edges, $s->cpp_namespace, $s->entry->expressions?->fingerprint,
        file_get_contents($argv[2].'/module.sources.json')], JSON_THROW_ON_ERROR);
} catch (RuntimeException $e) { fwrite(STDERR,$e->getMessage()); exit(1); }
"""


def exercise(old, work):
    app, runtime = work/'billing', work/'runtime'
    app.mkdir()
    runtime.mkdir()
    (runtime/'core').mkdir()
    (runtime/'module.json').write_text('{"name":"runtime","modules":{"core":"core"},"defaults":["core"]}')
    (runtime/'core/module.json').write_text('{"name":"core","type":"c++","dependencies":{"runtime":{}}}')
    (app/'main.phs').write_text('return 0;')
    (app/'extra.js').write_text('function f():int {return 1;}')
    script = ROOT/'compiler/examples/query_provider/invoice_provider.php'
    env = dict(os.environ, SCPP_EXPRESSION_PROVIDERS=json.dumps({'pipe': {'executable': '/bin/true'}, 'php': str(script)}))
    cases = [
        ({}, None), ({'cpp_namespace': None}, None), ({'sources': ['main.phs']}, None),
        ({'sources': {'extra.js': 'js', 'main.phs': 'php'}}, None),
        ({'dependencies': {'runtime': {'modules': ['core', 'core']}}}, None),
        ({'sources': []}, 'Entry requires exactly one root-level main source'),
        ({'sources': {}}, 'Entry requires exactly one root-level main source'),
        ({'sources': None}, 'Expected a string list: sources'),
        ({'sources': ['main.phs', 'main.phs']}, 'Duplicate source: main.phs'),
        ({'sources': {'main.phs': 'bad'}}, 'Invalid source flavor'),
        ({'dependencies': []}, 'dependencies and modules must be objects'),
        ({'dependencies': {'runtime': {'unknown': 1}}}, 'Unsupported field unknown in dependency runtime'),
        ({'dependencies': {'missing': {}, 'runtime': None}}, 'Dependency requires path: missing'),
        ({'reflection': None}, 'reflection must be a boolean'),
        ({'foo': 1}, 'Unsupported field foo'),
        ({'expression_providers': []}, 'expression_providers must be an object'),
        ({'expression_providers': {'query': {'provider': 'php', 'site_cache': 'block'}}}, 'Invalid site_cache'),
        ({'expression_providers': {'query': {'provider': 'pipe', 'extra': 0}}}, 'Expected provider ID'),
    ]
    for provider, cache in [('pipe', 'block'), ('php', 'file')]:
        for registration in [{'provider': provider}, {'provider': provider, 'site_cache': cache},
                             {'site_cache': cache, 'provider': provider}, {'provider': provider, 'site_cache': None}]:
            cases.append(({'expression_providers': {'query': registration}}, None))
    fingerprints = set()
    for doc, error in cases:
        (app/'module.json').write_text(json.dumps(doc))
        results = []
        for root in (old, ROOT):
            p = subprocess.run(['php', '-r', LOAD, root, app, runtime], capture_output=True, env=env, timeout=10)
            assert p.returncode == int(error is not None), (doc, p.stderr)
            if error:
                assert error.encode() in p.stderr, (doc, p.stderr)
            else:
                edges, namespace, fingerprint, inventory = json.loads(p.stdout)
                assert namespace == ('' if 'cpp_namespace' in doc else 'App')
                assert 'core' in edges and 'main.phs' in inventory
                if fingerprint and root == ROOT:
                    assert fingerprint not in fingerprints, doc
                    fingerprints.add(fingerprint)
            results.append((p.returncode, p.stdout, p.stderr))
        assert results[0] == results[1], (doc, results)
    print(f'{len(cases)} manifest comparisons passed, including {len(fingerprints)} authored provider fingerprints.')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp:
        exercise(Path(sys.argv[1]).resolve(), Path(tmp))
