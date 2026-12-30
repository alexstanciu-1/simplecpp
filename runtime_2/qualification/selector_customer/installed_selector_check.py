"""Run the installed selector generator transaction and its detached Invoice client."""

import argparse
import copy
import hashlib
import json
import os
from pathlib import Path
import shutil

from check import HERE, EXAMPLE, RUNTIME_JSON, manifest, run
from invoice_check import prepare_invoice
from invoice_deep_check import FAILURE, OLD, SUCCESS, WIRE, append_expected, dump_expected
from manifest_check import archive_state
import projection_check as archive


NAMES = {
    '': {'record': 'InvoiceDeepProjection'},
    'Number': {'cell': 'InvoiceDeepNumberCell'},
    'CustomerName': {'cell': 'InvoiceDeepCustomerNameCell'},
    'DeliveryNote': {'record': 'InvoiceDeepDeliveryNoteProjection', 'cell': 'InvoiceDeepDeliveryNoteCell'},
    'DeliveryNote.Text': {'cell': 'InvoiceDeepNoteTextCell'},
    'Items': {'record': 'InvoiceDeepItemProjection', 'cell': 'InvoiceDeepItemsCell'},
    'Items.Description': {'cell': 'InvoiceDeepDescriptionCell'},
}
PROJECT = 'installed_invoice'
DECODE = 'typed_invoice_deep_projection'
ENCODE = 'encode_invoice_selected_wire'


def write_json(path, value):
    path.write_text(json.dumps(value, indent=2) + '\n')


def provider(root):
    manifest(root, name=PROJECT, kind='library', general_api=True, sources=[], dependencies={'runtime': RUNTIME_JSON},
             generator={'executable': 'scpp.selector', 'output_dir': 'generated', 'outputs': ['plan.json', 'projection.phs'],
                        'inputs': ['selector.json', 'selection.phs', 'model/module.json', 'model/model.phs', 'model/schema/children.phs']})
    prepare_invoice(root / 'model', root / 'selection.phs')
    shutil.copyfile(EXAMPLE / 'invoice/selection.phs', root / 'selection.phs')
    schema = root / 'model/schema'
    schema.mkdir()
    (root / 'model/children.phs').rename(schema / 'children.phs')
    model_file = root / 'model/module.json'
    model = json.loads(model_file.read_bytes())
    model['sources'][1] = 'schema/children.phs'
    write_json(model_file, model)
    write_json(root / 'selector.json', {
        'model': 'model/module.json', 'selector': 'selection.phs',
        'decode': DECODE, 'encode': ENCODE, 'names': NAMES,
    })


def generation(sdk, root):
    generated = (root / 'generated').resolve()
    state = json.loads((generated.parent / 'state.json').read_bytes())
    tool = sdk / 'scpp-selector'
    receipt = state['provenance']
    assert receipt['generator'] == 'scpp.selector' and Path(receipt['executable']) == tool
    assert receipt['executable_digest'] == hashlib.sha256(tool.read_bytes()).hexdigest()
    assert len(receipt['sdk']) == 64
    inputs = json.loads((root / 'module.json').read_bytes())['generator']['inputs']
    assert receipt['inputs'] == {name: hashlib.sha256((root / name).read_bytes()).hexdigest() for name in inputs}
    assert sorted(state['outputs']) == ['plan.json', 'projection.phs']
    assert all(hashlib.sha256((generated / name).read_bytes()).hexdigest() == digest for name, digest in state['outputs'].items())
    return generated, state


def check_plan(generated, native_plan):
    expected = json.loads(native_plan.read_bytes())
    actual = json.loads((generated / 'plan.json').read_bytes())
    assert len(actual) == len(expected)
    for got, known in zip(actual, expected):
        for key in ('path', 'type', 'sequence'):
            assert got[key] == known[key]
        for key in ('children', 'known'):
            assert dict(got[key]) == dict(known[key])
        assert all(got[role] == name for role, name in NAMES[got['path']].items())


def exercise_transaction(sdk, root, native_plan):
    launch = sdk / 'scpp'
    artifact = archive.publish(launch, root, os.environ | {'SCPP_SOURCE_GENERATORS': '{"scpp.selector":"/bin/false"}'})
    baseline = archive_state(artifact)
    first, first_state = generation(sdk, root)
    check_plan(first, native_plan)
    original_interface, _ = archive.receipt(artifact)
    assert archive.publish(launch, root, None) == artifact
    assert generation(sdk, root) == (first, first_state) and archive_state(artifact) == baseline
    selection = root / 'selection.phs'
    original = selection.read_bytes()
    selection.write_bytes(original.replace(b', CustomerName', b''))
    assert selection.read_bytes() != original
    assert archive.publish(launch, root, None) == artifact
    edited, _ = generation(sdk, root)
    changed = archive_state(artifact)
    interface, _ = archive.receipt(artifact)
    assert edited != first and changed != baseline
    assert interface['functions'][DECODE]['symbol'] != original_interface['functions'][DECODE]['symbol']
    assert [field['name'] for field in interface['records']['InvoiceDeepProjection']['fields']] == ['Number', 'DeliveryNote', 'Items']

    def denied(reason):
        failure = archive.command(launch, 'build', root)
        assert failure.returncode == 1 and not failure.stdout and reason in failure.stderr, failure
        assert (root / 'generated').resolve() == edited and archive_state(artifact) == changed

    selected = selection.read_bytes()
    selection.write_bytes(selected.replace(b'Number', b'Missing'))
    denied(b'No selectable public field Missing')
    selection.write_bytes(selected)
    manifest_path = root / 'module.json'
    manifest_bytes = manifest_path.read_bytes()
    invalid = json.loads(manifest_bytes)
    invalid['generator']['outputs'] = ['projection.phs']
    write_json(manifest_path, invalid)
    denied(b'outputs: [projection.phs, plan.json]')
    invalid = json.loads(manifest_bytes)
    invalid['generator']['inputs'].remove('model/schema/children.phs')
    write_json(manifest_path, invalid)
    denied(b'Undeclared selector input: model/schema/children.phs')
    invalid = json.loads(manifest_bytes)
    invalid.pop('dependencies')
    write_json(manifest_path, invalid)
    denied(b'requires the installed json module')
    manifest_path.write_bytes(manifest_bytes)

    config_path = root / 'selector.json'
    config_bytes = config_path.read_bytes()
    invalid = json.loads(config_bytes)
    invalid['names']['Items.Quantity'] = {'cell': 'InvoiceDeepQuantityCell'}
    write_json(config_path, invalid)
    selection.write_bytes(selected.replace(b'Items.Description', b'Items.{Description, Quantity}'))
    denied(b'Invalid Runtime 2 readonly projection')
    config_path.write_bytes(config_bytes)
    selection.write_bytes(original)
    assert archive.publish(launch, root, None) == artifact and archive_state(artifact) == baseline
    restored, restored_state = generation(sdk, root)
    assert restored != edited and restored_state == first_state
    return artifact


def deny_application_generator(sdk, app):
    entry = app / 'module.json'
    original = entry.read_bytes()
    invalid = json.loads(original)
    invalid['generator'] = {'executable': 'scpp.selector', 'output_dir': 'generated',
                            'inputs': [], 'outputs': ['projection.phs', 'plan.json']}
    write_json(entry, invalid)
    try:
        denied = archive.command(sdk / 'scpp', 'check', app)
        assert denied.returncode == 1 and b'Source generator is not installed: scpp.selector' in denied.stderr, denied
        assert not (app / 'generated').exists()
    finally:
        entry.write_bytes(original)


def detached_app(work, artifact):
    app = work / 'application'
    authored = ['installed_selector_consumer.phs', 'invoice_deep_views.phs', 'traversal_sink.phs', 'traversal_dump.phs']
    manifest(app, name='installed_invoice_consumer', general_api=True, entry=authored[0],
             sources=[*authored, 'quote.phs'], dependencies={'runtime': RUNTIME_JSON, PROJECT: {'path': str(artifact)}})
    for name in authored:
        shutil.copyfile(HERE / name, app / name)
    quote, separator, _ = (HERE.parents[1] / 'json/writer.phs').read_text().partition('export function encode_int64')
    assert separator and quote.count('export function ') == 1
    (app / 'quote.phs').write_text(quote.replace('export function ', 'function ', 1))
    return app


def compare(binary, native):
    previous = ([], [], [])
    append_expected(previous, json.loads(OLD), 17)
    previous[2].append(b'L:0:prior-only:0\n')
    for wire in SUCCESS:
        expected = run(native, wire)
        assert expected.startswith(b'ok|')
        assert run(binary, 'encode', wire) == expected
        assert run(binary, 'local', wire) == expected
        batch = copy.deepcopy(previous)
        trace = append_expected(batch, json.loads(expected[3:]), 29)
        assert run(binary, 'trace', wire) == trace
        assert run(binary, 'rows', wire) == dump_expected(batch)
    for wire in FAILURE:
        expected, _, _ = run(native, wire).rsplit(b'|', 2)
        assert expected.startswith(b'error|') and run(binary, 'encode', wire) == expected
    batch = copy.deepcopy(previous)
    append_expected(batch, json.loads(run(native, WIRE)[3:]), 29)
    assert run(binary, 'retry', WIRE) == b'row rejected\n' + dump_expected(previous) + dump_expected(batch)


def qualify(sdk, work, native, native_plan):
    work.mkdir()
    root = work / 'source library'
    provider(root)
    built = exercise_transaction(sdk, root, native_plan)
    artifact = work / 'detached selector'
    shutil.copytree(built, artifact)
    shutil.rmtree(root)
    assert all(path.suffix in ('.a', '.json') for path in artifact.rglob('*') if path.is_file())
    interface, archives = archive.receipt(artifact)
    assert interface['functions'][DECODE]['result'] == 'result<InvoiceDeepProjection>'
    assert interface['functions'][ENCODE]['result'] == 'result<string>'
    assert interface['functions'][ENCODE]['abi'] == 'ordinary-v2'
    assert not {'InvoiceData', 'DeliveryNoteData', 'InvoiceItemData'} & interface['records'].keys()
    app = detached_app(work, artifact)
    deny_application_generator(sdk, app)
    for mode, flags in archive.MODES:
        binary, _ = archive.audit_build(sdk / 'scpp', app, mode, flags, archives)
        compare(binary, native)
        print(f'{mode}: {archives[0].parent.name} / {archives[0].stem}; {len(SUCCESS)} selected outputs and '
              f'{len(FAILURE)} checked messages; detached typed traversal and rollback/retry passed.', flush=True)
    print('Warm generator reuse, selector shape re-pin, five preflight denials, application denial and exact restoration passed.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('sdk', 'work', 'native_oracle', 'native_plan'):
        parser.add_argument(name, type=Path)
    qualify(*(path.resolve() for path in vars(parser.parse_args()).values()))
