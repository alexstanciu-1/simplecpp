"""Compare provider cache publications and request counts with an independently supplied compiler checkout."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

from provider_site_reuse import ROOT


# Repeatable process-local handles let the test compare the complete transmitted frames.
PROVIDER = r'''#!/usr/bin/env python3
import json, os, re, sys
sources, handles = {}, {}
with open(os.environ["REQUEST_LOG"], "ab", buffering=0) as log:
    for line in sys.stdin.buffer:
        log.write(line)
        r = json.loads(line)
        reply = dict(version=1, id=r["id"])
        if r["op"] == "source":
            sources[r["source"]] = r["text"].encode()
        elif r["op"] == "parse":
            source = sources[r["source"]]
            start = r["opening"]
            end = source.index(b"}", start) + 1
            block = source[start:end]
            handle = str(r["id"])
            handles[handle] = r["source"]
            reply.update(end=end, captures=[start + m.start() for m in re.finditer(rb"\$\w+", block)],
                         root_type="App", result_property="value" if b"project" in block else None, handle=handle)
        else:
            assert r["op"] == "generate" and handles[r["handle"]] == r["source"]
            reply["body"] = "$v App = ['value' => 1]; return $v;"
        print(json.dumps(reply), flush=True)
'''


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
    queries.write_text('function first(): App { $id = seed(); $other = "abc"; return query { $id $other }; }\n'
                       'function second(): App { $id = 2; return pick(1, query { }); }\n'
                       'function projected(): int { return query { project }; }\n'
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
        frames = log.read_bytes().splitlines(keepends=True)
        counts = Counter(json.loads(frame)['op'] for frame in frames)
        assert counts == Counter(dict(zip(('source', 'parse', 'generate'), expected))), (mode, counts, expected)
        manifest = json.loads((out / 'manifest.json').read_bytes())
        cache, = manifest['build']['provider_sites'].values()
        sites = cache['billing/queries.phs']['sites']
        assert len(sites) == 3
        return sites, cache, json.loads(result.stdout)['rebuilt']

    def compare(expected):
        old = run(baseline, previous, expected)
        new = run(ROOT, current, expected)
        # Compare the full wire schema, keyed site IDs, request digests and exact companion source bytes.
        assert old[:2] == new[:2]
        return new

    initial, old_cache, _ = run(baseline, previous, (1, 3, 3))
    old_wire = log.read_bytes()
    cold_sites, cold_cache, _ = run(ROOT, work / 'cold', (1, 3, 3))
    assert old_wire == log.read_bytes()
    assert cold_sites == initial and cold_cache == old_cache
    requests = [json.loads(frame) for frame in old_wire.splitlines()]
    shapes = [(row['result_property'], [p['capture'] for p in row['parameters']])
              for row in requests if row['op'] == 'generate']
    assert (None, ['id', 'other']) in shapes and (None, []) in shapes and ('value', []) in shapes
    shutil.copytree(previous, current, symlinks=True)
    # Force both compilers past whole-bundle reuse and through the baseline provider cache.
    with main.open('a') as f:
        f.write('\n// revisit unchanged query sites')
    sites, _, rebuilt = compare((0, 0, 0))
    assert rebuilt and sites == initial
    sites, _, rebuilt = compare((0, 0, 0))
    assert not rebuilt and sites == initial
    queries.write_text('// move both opening braces\n' + queries.read_text())
    sites, _, _ = compare((0, 0, 0) if mode == 'block' else (1, 3, 3))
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
