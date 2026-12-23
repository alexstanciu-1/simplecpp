"""Compare provider cache publications and request counts with an independently supplied compiler checkout."""
import argparse
from collections import Counter
import json
import os
import re
from pathlib import Path
import shutil
import subprocess
import tempfile

from provider_site_reuse import ROOT


# Repeatable process-local handles let the test compare the complete transmitted frames.
PROVIDER = r'''#!/usr/bin/env python3
import json, os, re, sys
sources, handles = {}, {}
waiting = None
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
            handle = f"{os.getpid()}:{r['id']}" if os.environ.get("TEST_PROCESS_HANDLES") else str(r["id"])
            handles[handle] = r["source"]
            reply.update(end=end, captures=[start + m.start() for m in re.finditer(rb"\$\w+", block)],
                         root_type="App", result_property="value" if b"project" in block else None, handle=handle)
        else:
            assert r["op"] == "generate" and handles[r["handle"]] == r["source"]
            reply["body"] = "$v App = ['value' => 1]; return $v;"
            pair = os.environ.get("TEST_GENERATE_PAIR")
            if pair:
                reply["body"] = "// " + r["function"] + "\n" + reply["body"]
                if waiting is None:
                    waiting = reply
                    continue
                if pair == "missing-body":
                    del reply["body"]
                elif pair == "wrong-id":
                    reply["id"] += 1
                print(json.dumps(waiting), flush=True)
                waiting = None
        print(json.dumps(reply), flush=True)
'''


def record_edges(root):
    # Exercise offsets and insertion orders that a sequential source scan rarely produces.
    script = r"""
    namespace scpp\compiler;
    require $argv[1] . '/compiler/01_prepare_inputs/provider_records.php';
    $file = new provider_file_cache('digest');
    $block = new provider_block_cache('php');
    $export = static fn($row) => method_exists($row, 'fields') ? $row->fields() : provider_field_writer::record($row);
    $rows = [$export($file), $export($block)];
    foreach ([12, 0, 5] as $at) $file->syntax[$at] = new provider_saved_syntax($at + 2, [], 'App', null);
    foreach (['z', 'a'] as $name) {
        $site = new provider_generated_site($name, "return 1;\n");
        $file->sites[$name] = $block->sites[$name] = $site;
        $block->blocks[$name] = new provider_saved_block(12, $name, [7, 9], 'App', 'value');
    }
    $rows[] = $export($file);
    $rows[] = $export($block);
    echo json_encode($rows, JSON_THROW_ON_ERROR);
    """
    wire = subprocess.check_output(['php', '-r', script, str(root)])
    empty_file, empty_block, file, block = json.loads(wire)
    assert empty_file['syntax'] == empty_file['sites'] == []
    assert empty_block['blocks'] == empty_block['sites'] == []
    assert list(file['syntax']) == ['12', '0', '5']
    assert list(block['blocks']) == list(file['sites']) == list(block['sites']) == ['z', 'a']
    return wire


def restore_record_edges(wire):
    script = r"""
    namespace scpp\compiler;
    require $argv[1] . '/compiler/01_prepare_inputs/provider_records.php';
    $rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $reader = new provider_bundle_reader(array_combine(['emptyFile', 'emptyBlock', 'file', 'block'], $rows));
    if ($reader->file('file', 'changed') !== null || $reader->block('block', 'js') !== null
        || $reader->file('missing', 'digest') !== null || $reader->file('block', 'digest') !== null) exit(1);
    $restored = [$reader->file('emptyFile', 'digest'), $reader->block('emptyBlock', 'php'),
                 $reader->file('file', 'digest'), $reader->block('block', 'php')];
    echo json_encode(array_map(provider_field_writer::record(...), $restored), JSON_THROW_ON_ERROR);
    """
    assert subprocess.check_output(['php', '-r', script, str(ROOT)], input=wire) == wire


def persisted_records(manifest):
    # Compare the bytes emitted by the bundle writer, including object order and [] versus {}.
    start = re.search(r'"provider_sites"\s*:\s*', manifest).end()
    records, end = json.JSONDecoder().raw_decode(manifest, start)
    assert records == json.loads(manifest)['build']['provider_sites']
    return manifest[start:end]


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
        result = subprocess.run(['php', root / 'compiler/main.php', 'project', app, facts, out, '--ir-cpp'],
                                env=env, capture_output=True, text=True, timeout=30)
        assert result.returncode == 0, result.stderr
        frames = log.read_bytes().splitlines(keepends=True)
        counts = Counter(json.loads(frame)['op'] for frame in frames)
        assert counts == Counter(dict(zip(('source', 'parse', 'generate'), expected))), (mode, counts, expected)
        text = (out / 'manifest.json').read_text()
        manifest = json.loads(text)
        cache, = manifest['build']['provider_sites'].values()
        sites = cache['billing/queries.phs']['sites']
        assert len(sites) == 3
        return sites, persisted_records(text), json.loads(result.stdout)['rebuilt']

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
    # Force regeneration to use the restoring process's handle even if request IDs repeat.
    env['TEST_PROCESS_HANDLES'] = '1'
    original = main.read_text()
    main.write_text(original.replace('int { return 7;', 'string { return "seven";'))
    sites, _, _ = compare((1, 1, 1))
    assert sites.keys() == initial.keys()
    assert sum(sites[name]['code'] != row['code'] for name, row in initial.items()) == 1
    main.write_text(original)
    sites, _, _ = compare((1, 1, 1))
    assert sites == initial
    # Withhold the first generate reply until the second request arrives.
    # The old bundle must remain usable even after one valid body was received.
    pair_source = original + '\nfunction a():App { return query { alpha }; }\nfunction b():App { return query { beta }; }'
    main.write_text(pair_source)
    manifest = current / 'manifest.json'
    published = manifest.read_bytes()
    for failure, message in [('missing-body', 'Expected generated function body'), ('wrong-id', 'Invalid provider response')]:
        env['TEST_GENERATE_PAIR'] = failure
        log.write_text('')
        result = subprocess.run(['php', ROOT / 'compiler/main.php', 'project', app, facts, current, '--ir-cpp', '--diagnostics=json'],
                                env=env, capture_output=True, text=True, timeout=30)
        assert result.returncode != 0, result.stdout
        diag, = json.loads(result.stderr)['diagnostics']
        assert diag['path'] == 'billing/main.phs' and message in diag['message'], diag
        frames = [json.loads(frame) for frame in log.read_bytes().splitlines()]
        generated = [r for r in frames if r['op'] == 'generate']
        assert len(generated) == 2 and generated[0]['function'] != generated[1]['function'], generated
        assert diag['start'] == pair_source.index('query { beta }'), diag
        assert manifest.read_bytes() == published
    env['TEST_GENERATE_PAIR'] = 'success'
    compare((1, 2, 2))
    recovered = json.loads(manifest.read_bytes())['build']['provider_sites']
    sites = next(iter(recovered.values()))['billing/main.phs']['sites']
    assert len(sites) == 2 and all('\n// ' + name + '\n' in row['code'] for name, row in sites.items())
    run(ROOT, current, (0, 0, 0))
    # Keep the provider registered while removing every site from the previously populated bundle.
    main.write_text(original)
    queries.write_text('function ordinary(): int { return 1; }')
    for root, out in ((baseline, previous), (ROOT, current)):
        log.write_text('')
        subprocess.run(['php', root / 'compiler/main.php', 'project', app, facts, out, '--ir-cpp'],
                       env=env, check=True, capture_output=True, timeout=30)
        assert not log.read_bytes()
        assert 'provider_sites' not in json.loads((out / 'manifest.json').read_bytes())['build']
    print(f'{mode}: frame parity, baseline reuse, capture recovery and ordered two-site failure/recovery passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('baseline', type=Path, help='baseline checkout with matching generated compiler APIs and runtime')
    parser.add_argument('build', type=Path)
    args = parser.parse_args()
    prior_wire = record_edges(args.baseline.resolve())
    assert prior_wire == record_edges(ROOT)
    restore_record_edges(prior_wire)
    with tempfile.TemporaryDirectory() as tmp:
        for mode in ('file', 'block'):
            verify(Path(tmp) / mode, mode, args.baseline.resolve(), args.build.resolve() / 'native-layout/facts.json')
