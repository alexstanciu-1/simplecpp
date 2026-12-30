"""Qualify detached selector vectors of rows with nullable integer cells."""

import argparse
import copy
import hashlib
import json
import os
from pathlib import Path
import shutil

from check import HERE, RUNTIME_JSON, manifest, run
from manifest_check import archive_state
from ordinary_selector_check import detach, generation
import projection_check as projection


V1 = 'inline-readonly-projection-v1'
V2 = 'inline-readonly-projection-v2'
EXPORT = 'project_grid'
SELECTION = 'return Grid::{Rows.Value, Rows.Label, Rows.Value};\n'
NAMES = {
    '': {'record': 'GridProjection'},
    'Rows': {'record': 'CellProjection', 'cell': 'GridRowsCell'},
    'Rows.Label': {'cell': 'CellLabelCell'},
    'Rows.Value': {'cell': 'CellValueCell'},
}
THREE = '{"Rows":[{"Label":""},{"Value":null,"Label":"a\\u0000b"},{"Value":0,"Label":"c"}]}'
ORDERED = b'{"Rows":[{"Label":""},{"Label":"a\\u0000b","Value":null},{"Label":"c","Value":0}]}'
GROWTH = json.dumps({'Rows': [
    {'Label': f'heap-backed row {i:02} with counted NUL \0 and suffix', 'Value': i - 12}
    for i in range(25)
]}, separators=(',', ':'))
LATE = GROWTH[:-2] + ',{"Label":"late heap-backed label before wrong type","Value":"bad"}]}'
PRIOR = b'rows:1|heap-backed previous value retained through rollback:0'
CASES = (
    '{}', '{"Rows":[]}', THREE, GROWTH, LATE, '{"Rows":null}',
    '{"Rows":[{"Value":0}]}', '{"Rows":[{"Label":"x","Other":3}]}',
    '{"Rows":[{"Label":"x","Value":0,"\\u0056alue"?}]}',
    '{"Rows":[{"Label":"x"}]} trailing',
)


def publish(work, sdk):
    provider = work / 'provider'
    archive_manifest = dict(name='select_grid', kind='library', general_api=True, sources=[],
                            dependencies={'runtime': RUNTIME_JSON})
    inputs = ['selector.json', 'selection.phs', 'model/module.json', 'model/model.phs']
    manifest(provider, **archive_manifest, generator=dict(executable='scpp.selector', output_dir='generated',
             inputs=inputs, outputs=['projection.phs', 'plan.json']))
    model = provider / 'model'
    manifest(model, name='grid_model', entry='model.phs', sources=['model.phs'], cpp_namespace='grid_mask')
    (model / 'model.phs').write_text('''data class Cell {
    public readonly string $Label;
    public ?int $Value;
}
data class Grid {
    public vector<Cell> $Rows;
    public string $Ignored;
}
''')
    selector = provider / 'selection.phs'
    selector.write_text(SELECTION)
    (provider / 'selector.json').write_text(json.dumps(dict(
        model='model/module.json', selector='selection.phs', decode=EXPORT, encode='encode_grid', names=NAMES)))
    launcher = sdk / 'scpp'
    artifact = projection.publish(launcher, provider, None)
    prepared = generation(sdk, provider, inputs)
    plan = json.loads(prepared[2])
    assert [row['path'] for row in plan] == ['', 'Rows', 'Rows.Label', 'Rows.Value'], plan
    state = archive_state(artifact)
    assert projection.publish(launcher, provider, None) == artifact
    assert generation(sdk, provider, inputs) == prepared and archive_state(artifact) == state
    selector.write_text('return Grid::{Rows.Label,Rows.Value,Rows.Missing};\n')
    rejected = projection.command(launcher, 'build', provider)
    assert rejected.returncode and not rejected.stdout and b'No selectable public field Missing on Cell' in rejected.stderr, rejected
    assert (provider / 'generated').resolve() == prepared[0] and archive_state(artifact) == state
    selector.write_text(SELECTION)
    assert projection.publish(launcher, provider, None) == artifact
    assert generation(sdk, provider, inputs) == prepared and archive_state(artifact) == state
    detached = work / 'detached'
    pin, meta, archives = detach(artifact, detached)
    shutil.rmtree(provider)
    return detached, pin, meta, archives


def assert_layout(meta):
    rows = meta['records']
    expected = {
        'CellLabelCell': (V1, 32, [('Seen', 0), ('Value', 8)]),
        'CellValueCell': (V2, 24, [('Seen', 0), ('Value', 8)]),
        'CellProjection': (V2, 56, [('Label', 0), ('Value', 32)]),
        'GridRowsCell': (V2, 24, [('Seen', 0), ('Value', 8)]),
        'GridProjection': (V2, 24, [('Rows', 0)]),
    }
    assert {name: (row['storage'], row['size'], [(field['name'], field['offset']) for field in row['fields']])
            for name, row in rows.items()} == expected
    for name, row in rows.items():
        assert row['alignment'] == 8 and row['identity'] == [meta['module'], name]
        assert row['collections'] == meta['requires']['collections']
    nullable = rows['CellValueCell']['fields'][1]
    assert nullable['lifetime'] == 'nullable-scalar' and nullable['type'] == {'nullable': 'int64'}
    assert rows['CellLabelCell']['fields'][1]['lifetime'] == 'owned-text'
    vector = rows['GridRowsCell']['fields'][1]
    assert vector['lifetime'] == 'dense-vector'
    assert vector['type'] == dict(vector={'record': 'CellProjection'}, owner='compact32', element_size=56,
                                  element_alignment=8, element_stride=56)


def client(work, detached):
    manifest(work, name='grid_probe', general_api=True, entry='main.phs', sources=['main.phs'],
             dependencies={'select_grid': {'path': str(detached)}, 'runtime': RUNTIME_JSON})
    shutil.copyfile(HERE / 'vector_presence_consumer.phs', work / 'main.phs')


def allocations(binary, preload, growth, late):
    totals = []
    for wire, wanted in ((GROWTH, b'ARM|GOT|FIN|' + growth), (LATE, b'ARM|GOT|' + late + b'|FIN|' + PRIOR)):
        def measure(ordinal):
            env = {'LD_PRELOAD': str(preload), 'SCPP_PROJECTION_ALLOC_AT': str(ordinal)}
            result = projection.command(binary, 'alloc', wire, env=env)
            count, denied, live = projection.REPORT.unpack(result.stderr[-projection.REPORT.size:])
            assert denied == bool(ordinal) and live == 0, (ordinal, result)
            return count, result.returncode, result.stdout, result.stderr[:-projection.REPORT.size]

        count, status, stdout, stderr = measure(0)
        assert count > 25 and (status, stdout, stderr) == (0, wanted, b''), (count, status, stdout, stderr)
        for ordinal in range(1, count + 1):
            evidence = measure(ordinal)
            assert evidence[1:] == (1, b'ARM|FIN|' + PRIOR, b'allocation_failed\n'), (ordinal, evidence)
        totals.append(count)
    return totals


def products(app, mode):
    compiler = app / '.scpp' / mode / 'compiler'
    paths = (compiler / 'generated/llvm-manifest.json', compiler / 'native/program')
    return [(path.read_bytes(), path.stat().st_mtime_ns) for path in paths]


def warm_denials(launcher, app, detached, pin, meta, binaries, baseline, sample):
    module = detached / 'module.json'
    selection = module.read_bytes()
    for case in ('stride', 'offset', 'lifetime', 'child', 'version', 'collections', 'archive-binding'):
        wrong = copy.deepcopy(meta)
        vector = wrong['records']['GridRowsCell']['fields'][1]['type']
        if case in ('stride', 'archive-binding'):
            vector['element_stride'] += 8
            if case == 'archive-binding':
                row = wrong['functions'][EXPORT]
                rows = dict(sorted(wrong['records'].items()))
                contract = [V2, wrong['module'], EXPORT, row['result'], wrong['requires']['collections'], rows]
                digest = hashlib.sha256(json.dumps(contract, separators=(',', ':')).encode()).hexdigest()
                row['symbol'] = row['symbol'].rsplit('_', 1)[0] + '_' + digest
        elif case == 'offset':
            wrong['records']['CellProjection']['fields'][1]['offset'] += 8
        elif case == 'lifetime':
            wrong['records']['CellValueCell']['fields'][1]['lifetime'] = 'scalar'
        elif case == 'child':
            vector['vector']['record'] = 'CellLabelCell'
        elif case == 'version':
            wrong['records']['GridRowsCell']['storage'] = V1
        else:
            wrong['requires']['collections'] = '0' * 64
            for row in wrong['records'].values():
                row['collections'] = '0' * 64
        encoded = json.dumps(wrong, separators=(',', ':')).encode()
        changed_pin = hashlib.sha256(encoded).hexdigest()
        shutil.copytree(detached / pin, detached / changed_pin)
        (detached / changed_pin / 'interface.json').write_bytes(encoded)
        module.write_text(json.dumps(json.loads(selection) | {'publication': changed_pin}))
        for mode, flags in variants():
            rejected = projection.command(launcher, 'build', app, *flags)
            assert rejected.returncode and not rejected.stdout and b'Fatal error' not in rejected.stderr, rejected
            assert any(message in rejected.stderr for message in (
                b'Invalid Runtime 2 readonly projection', b'Invalid link symbol for project_grid',
            )) or (case == 'collections' and b'collections' in rejected.stderr), rejected
            if case == 'archive-binding':
                assert b'project_grid archive binding' in rejected.stderr, rejected
            assert products(app, mode) == baseline[mode]
            print(case, mode, rejected.stderr.decode().strip())
        module.write_bytes(selection)
        for mode, flags in variants():
            assert Path(os.fsdecode(run(launcher, 'build', app, *flags).strip())) == binaries[mode]
            assert run(binaries[mode], 'decode', THREE) == sample and products(app, mode) == baseline[mode]


def variants():
    return (('debug', ()), ('release', ('--release',)))


def verify(work, sdk, old_sdk, oracle):
    work.mkdir()
    os.environ.pop('SCPP_SOURCE_GENERATORS', None)
    detached, pin, meta, archives = publish(work, sdk)
    assert_layout(meta)
    preload = work / 'projection_alloc.so'
    run('cc', '-shared', '-fPIC', HERE / 'projection_alloc.c', '-ldl', '-o', preload)
    app = work / 'app'
    client(app, detached)
    old_app = work / 'old-app'
    client(old_app, detached)
    wanted = {wire: run(oracle, 'picked', wire) for wire in CASES}
    binaries, baseline = {}, {}
    for mode, flags in variants():
        old = projection.command(old_sdk / 'scpp', 'build', old_app, *flags)
        assert old.returncode and not old.stdout and b'Invalid Runtime 2 readonly projection' in old.stderr, old
        print('previous reader', mode, old.stderr.decode().strip())
        binary = Path(os.fsdecode(run(sdk / 'scpp', 'build', app, *flags).strip()))
        for wire, expected in wanted.items():
            assert run(binary, 'decode', wire) == expected, (mode, wire, expected)
        assert run(binary, 'encode', THREE) == ORDERED
        assert run(binary, 'alloc', GROWTH) == b'ARM|GOT|FIN|' + wanted[GROWTH]
        assert run(binary, 'alloc', LATE) == b'ARM|GOT|' + wanted[LATE] + b'|FIN|' + PRIOR
        counts = allocations(binary, preload, wanted[GROWTH], wanted[LATE])
        receipt = json.loads(products(app, mode)[0][0])
        assert receipt['format'] == 'scpp-llvm-text-v1' and set(map(str, archives)) <= set(receipt['link_inputs'])
        assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings'))
        assert not any(receipt['adapters'].values())
        needed = run('readelf', '-d', binary)
        assert b'[libc.so.6]' in needed and needed.count(b'(NEEDED)') == 1
        binaries[mode], baseline[mode] = binary, products(app, mode)
        print(mode, 'native matches', len(CASES), 'denied allocations', counts,
              'pin', pin, 'archives', [archive.stem for archive in archives], 'collection', meta['requires']['collections'])
    warm_denials(sdk / 'scpp', app, detached, pin, meta, binaries, baseline, wanted[THREE])


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('work', 'sdk', 'old_sdk', 'oracle'):
        parser.add_argument(name, type=Path)
    args = parser.parse_args()
    verify(args.work.resolve(), args.sdk.resolve(), args.old_sdk.resolve(), args.oracle.resolve())
