"""Compare disk reuse and partition publication with a supplied baseline compiler checkout."""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

from provider_site_reuse import ROOT


def verify(work, baseline, facts):
    app = work / 'billing'
    app.mkdir()
    (app / 'module.json').write_text('{}')
    main = app / 'main.phs'
    main.write_text('return 0;')
    prices = app / 'prices.phs'
    original = '\n'.join(f'function price{i}():int {{echo "{chr(65+i)*35000}";return 5;}}' for i in range(4))
    prices.write_text(original)
    helper = app / 'extra.phs'
    helper.write_text('function extra():int {return 1;}')
    # Drive the existing PHP clock seam so the digest enters and leaves the ambiguous window deterministically.
    clock = work / 'clock.php'
    clock.write_text("<?php namespace scpp\\compiler; function time(): int { return (int)getenv('PROOF_TIME'); }")
    now = 1800000000
    for p in (main, prices, helper):
        os.utime(p, (now, now))
    old, new = work / 'old', work / 'new'

    def run(root, out, fail=False):
        result = subprocess.run(['php', '-d', f'auto_prepend_file={clock}', root / 'compiler/main.php',
                                 'project', app, facts, out, '--ir-cpp'], capture_output=True, text=True, timeout=30,
                                env=dict(os.environ, XDEBUG_MODE='off', PROOF_TIME=str(now)))
        if fail:
            assert result.returncode and 'missing' in result.stderr, result
            return
        assert result.returncode == 0, result.stderr
        report = json.loads(result.stdout)
        del report['manifest']
        manifest = json.loads((out / 'manifest.json').read_bytes())
        assert manifest['build']['inputs']['version'] == 5
        assert manifest['build']['metadata'] == {k: v for k, v in manifest.items() if k != 'build'}
        inputs = manifest['build']['inputs'].copy()
        # The compiler checkouts themselves are tracked inputs with different absolute paths and stamps.
        inputs['other_inputs'] = {k: v for k, v in inputs['other_inputs'].items()
                                 if not k.startswith(str(root / 'compiler') + '/')}
        artifacts = {p: (out / p).read_bytes() for p in manifest['translation_units'] + manifest['headers']}
        for p, stamp in manifest['build']['artifacts'].items():
            stat = (out / p).stat()
            assert stamp == dict(mtime=int(stat.st_mtime), size=stat.st_size)
        assert list(artifacts) == list(manifest['build']['artifacts'])
        return report, manifest['build']['metadata'], inputs, artifacts

    def compare():
        expected = run(baseline, old)
        actual = run(ROOT, new)
        assert actual == expected
        # Field order and missing optional keys are observable in the published JSON.
        assert json.dumps(actual[1:3]) == json.dumps(expected[1:3])
        return actual

    def disk_state(out):
        raw = (out / 'manifest.json').read_bytes()
        manifest = json.loads(raw)
        paths = manifest['translation_units'] + manifest['headers'] + ['manifest.json']
        return raw, {p: (out / p).stat().st_mtime_ns for p in paths}

    script = Path(__file__).with_name('bundle_reuse_in_place.php')
    def edge_shapes(root):
        return subprocess.check_output(['php', script, root / 'compiler/boot.php', 'shapes', app, facts, old])

    edge_bytes = edge_shapes(baseline)
    assert edge_shapes(ROOT) == edge_bytes
    inputs, inventory = json.loads(edge_bytes)
    assert list(inputs) == ['optimize_functions', 'version', 'php', 'entry', 'reflection', 'general_api',
                            'group_async_methods', 'cpp_namespace', 'modules', 'other_inputs']
    assert inputs['version'] == 5 and inputs['modules']['app']['sources'] == []
    assert inputs['modules']['app']['manifest'] is None and inventory['sources'] == {}

    def reuse_baseline_in_place():
        # The candidate opens the producer's actual manifest and stats its original artifacts.
        before = disk_state(old)
        def check(root, operation, data=None):
            return subprocess.run(['php', '-d', f'auto_prepend_file={clock}', script, root / 'compiler/boot.php',
                                   operation, app, facts, old], input=data, capture_output=True, check=True,
                                  env=dict(os.environ, XDEBUG_MODE='off', PROOF_TIME=str(now))).stdout
        result = check(ROOT, 'reuse', check(baseline, 'capture'))
        metadata = json.loads(before[0])['build']['metadata']
        assert json.dumps(json.loads(result)) == json.dumps(metadata)
        assert disk_state(old) == before

    _, inventory, _, _ = run(baseline, old)
    assert list(inventory['partitions']['billing/prices.phs']) == ['digest']
    reuse_baseline_in_place()
    shutil.copytree(old, new)
    # Force both through baseline input reconstruction and digest-only partition promotion.
    prices.write_text(original.replace('return 5;', 'return 6;', 1))
    os.utime(prices, (now, now))
    report, inventory, inputs, emitted = compare()
    assert report['changes'] == {str(prices): 'changed'}
    split = inventory['partitions']['billing/prices.phs']
    assert split['files'] and split['groups']
    reuse_baseline_in_place()
    stamp = inputs['modules']['billing']['sources']['prices.phs']
    assert 'sha256' in stamp
    report, _, _, _ = compare()
    assert not report['rebuilt']
    now += 5
    report, _, inputs, _ = compare()
    assert not report['rebuilt'] and 'sha256' not in inputs['modules']['billing']['sources']['prices.phs']
    before = [(out / 'manifest.json').read_bytes() for out in (old, new)]
    helper.unlink()
    main.write_text('return missing();')
    for root, out, manifest in zip((baseline, ROOT), (old, new), before):
        run(root, out, fail=True)
        assert (out / 'manifest.json').read_bytes() == manifest
        assert all((out / p).read_bytes() == data for p, data in emitted.items())
    main.write_text('return 0;')
    os.utime(main, (now - 5, now - 5))
    report, inventory, _, _ = compare()
    assert report['changes'][str(helper)] == 'removed' and inventory['partitions']['billing/prices.phs'] == split
    helper.write_text('function extra():int {return 1;}')
    os.utime(helper, (now - 5, now - 5))
    report, _, _, restored = compare()
    assert report['changes'][str(helper)] == 'added' and restored == emitted
    # The CLI tracks the compiler as an input. An installation change is acknowledged once.
    assert run(ROOT, old)[0]['rebuilt']
    before = disk_state(old)
    assert not run(ROOT, old)[0]['rebuilt']
    assert disk_state(old) == before
    print('In-place reuse of both producer partition forms and byte/mtime-stable CLI no-op')
    print('Identical reuse, timestamp confirmation and retirement, split membership, failed publication and removal/recovery')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('baseline', type=Path)
    parser.add_argument('build', type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as tmp:
        verify(Path(tmp), args.baseline.resolve(), args.build.resolve() / 'native-layout/facts.json')
