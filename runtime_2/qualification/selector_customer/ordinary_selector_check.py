"""Check ordinary SDK selector publication for Customer and shallow Invoice."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil

from check import EXAMPLE, HERE, RUNTIME_JSON, manifest, run
from compare import compare as compare_customer
from invoice_check import compare as compare_invoice, prepare_invoice
import invoice_typed_check as old_invoice
from manifest_check import archive_state
import projection_check as old_customer


NAMES = {
    'customer': {
        '': {'record': 'CustomerProjection'},
        'Id': {'cell': 'CustomerIdCell'},
        'Address': {'record': 'CustomerAddressProjection', 'cell': 'CustomerAddressCell'},
        'Address.City': {'record': 'CustomerCityProjection', 'cell': 'CustomerCityCell'},
        'Address.City.Name': {'cell': 'CustomerCityNameCell'},
        'Active': {'cell': 'CustomerActiveCell'},
        'Codes': {'cell': 'CustomerCodesCell'},
        'Towns': {'record': 'CustomerTownProjection', 'cell': 'CustomerTownsCell'},
        'Towns.Name': {'cell': 'CustomerTownNameCell'},
    },
    'invoice': {
        '': {'record': 'InvoiceProjection'},
        'Id': {'cell': 'InvoiceIdCell'},
        'Number': {'cell': 'InvoiceNumberCell'},
        'CustomerName': {'cell': 'InvoiceCustomerNameCell'},
        'IssueDate': {'cell': 'InvoiceIssueDateCell'},
        'DueDate': {'cell': 'InvoiceDueDateCell'},
        'TaxRate': {'cell': 'InvoiceTaxRateCell'},
        'DeliveryNote': {'record': 'InvoiceDeliveryNoteProjection', 'cell': 'InvoiceDeliveryNoteCell'},
    },
}
PROBES = {
    'customer': (
        ('{"Id":3}', b'id:3|active:omitted|codes:omitted|towns:omitted'),
        ('{"Id":0,"Active":false,"Codes":[],"Towns":[]}', b'id:0|active:false|codes:0|towns:0'),
        (old_customer.WIRE, b'id:3|active:true|codes:3|towns:5:heap-backed town with counted \0 text'),
    ),
    'invoice': (
        ('{}', b'id:omitted|note:omitted|number:omitted'),
        ('{"Id":null,"DeliveryNote":null,"Number":""}', b'id:null|note:null|number:'),
        ('{"Id":0,"DeliveryNote":{"Text":"ignored"}}', b'id:0|note:object|number:omitted'),
    ),
}


def digest(file):
    return hashlib.sha256(file.read_bytes()).hexdigest()


def fixture(work, kind):
    provider = work / 'provider'
    model = provider / 'model'
    provider.mkdir()
    selection = provider / 'selection.phs'
    if kind == 'invoice':
        prepare_invoice(model, selection)
    else:
        manifest(model, name='customer_model', entry='main.phs', sources=['main.phs'])
        shutil.copyfile(EXAMPLE / 'model.phs', model / 'main.phs')
        shutil.copyfile(EXAMPLE / 'selection.phs', selection)
    model_inputs = json.loads((model / 'module.json').read_text())['sources']
    inputs = ['selector.json', 'selection.phs', 'model/module.json', *('model/' + name for name in model_inputs)]
    config = dict(model='model/module.json', selector='selection.phs', decode=f'decode_{kind}',
                  encode=f'encode_{kind}', names=NAMES[kind])
    (provider / 'selector.json').write_text(json.dumps(config))
    data = dict(name=f'ordinary_{kind}', kind='library', general_api=True, sources=[],
                dependencies={'runtime': RUNTIME_JSON},
                generator=dict(executable='scpp.selector', output_dir='generated',
                               inputs=inputs, outputs=['projection.phs', 'plan.json']))
    (provider / 'module.json').write_text(json.dumps(data))
    return provider, config, inputs


def generation(stage, provider, inputs):
    generated = (provider / 'generated').resolve()
    assert generated.is_relative_to(provider) and generated.is_dir(), generated
    receipt = json.loads((generated.parent / 'state.json').read_bytes())
    assert receipt['outputs'] == {name: digest(generated / name) for name in ('projection.phs', 'plan.json')}, receipt
    identity = receipt['provenance']
    installer_tool = Path(identity['executable']).resolve()
    assert identity['generator'] == 'scpp.selector' and installer_tool.is_relative_to(stage), identity
    assert identity['executable_digest'] == digest(installer_tool), identity
    assert {name: identity['inputs'][name] for name in inputs} == {name: digest(provider / name) for name in inputs}
    return generated, receipt, (generated / 'plan.json').read_bytes()


def denied(launcher, provider, contains):
    result = old_customer.command(launcher, 'build', provider)
    assert result.returncode and not result.stdout and contains in result.stderr, result


def detach(artifact, output):
    selection = json.loads((artifact / 'module.json').read_text())
    pin = selection['publication']
    output.mkdir()
    shutil.copyfile(artifact / 'module.json', output / 'module.json')
    shutil.copytree(artifact / pin, output / pin)
    assert all(file.suffix in ('.a', '.json') for file in output.rglob('*') if file.is_file())
    meta, archives = old_customer.receipt(output)
    return pin, meta, archives


def ordered_fields(fields):
    if fields == []:
        return []
    return list(fields.items())


def verify_plan(generated, native, names):
    observed = json.loads(generated)
    expected = json.loads(native)
    assert len(observed) == len(expected) == len(names)
    for actual, previous in zip(observed, expected, strict=True):
        path = previous['path']
        assert (actual['path'], actual['type'], actual['sequence'], actual['nullable']) == (
            path, previous['type'], previous['sequence'], previous['nullable_owner'] or previous['type'].startswith('nullable<'))
        for field in ('children', 'known'):
            assert ordered_fields(actual[field]) == ordered_fields(previous[field]), (path, field, actual, previous)
        assert {k: actual[k] for k in ('record', 'cell') if k in actual} == names[path]


def publication(stage, work, kind, expected_plan):
    provider, config, inputs = fixture(work, kind)
    launcher = stage / 'scpp'
    archive = old_customer.publish(launcher, provider, None)
    base_dir, base_state, base_plan = generation(stage, provider, inputs)
    verify_plan(base_plan, expected_plan.read_bytes(), config['names'])
    base_archive = archive_state(archive)
    assert old_customer.publish(launcher, provider, None) == archive
    assert generation(stage, provider, inputs) == (base_dir, base_state, base_plan)
    assert archive_state(archive) == base_archive

    selector = provider / 'selection.phs'
    config_file = provider / 'selector.json'
    original_selector, original_config = selector.read_bytes(), config_file.read_bytes()
    model_type = 'Customer' if kind == 'customer' else 'InvoiceData'
    leaf = 'Id' if kind == 'customer' else 'Number'
    reduced = config | {'names': {'': config['names'][''], leaf: config['names'][leaf]}}
    selector.write_text(f'return {model_type}::{{{leaf}}};\n')
    config_file.write_text(json.dumps(reduced))
    assert old_customer.publish(launcher, provider, None) == archive
    updated_dir, updated_state, updated_plan = generation(stage, provider, inputs)
    updated_archive = archive_state(archive)
    assert list(json.loads(updated_plan)[0]['children']) == [leaf]
    assert updated_state != base_state and updated_archive != base_archive

    selector.write_text(f'return {model_type}::{{{leaf},Missing}};\n')
    denied(launcher, provider, f'No selectable public field Missing on {model_type}'.encode())
    assert (provider / 'generated').resolve() == updated_dir and archive_state(archive) == updated_archive
    data = json.loads((provider / 'module.json').read_text())
    original_manifest = (provider / 'module.json').read_bytes()
    data['generator']['executable'] = 'ordinary-selector-unlisted-control'
    (provider / 'module.json').write_text(json.dumps(data))
    denied(launcher, provider, b'Source generator is not installed')
    assert (provider / 'generated').resolve() == updated_dir and archive_state(archive) == updated_archive

    selector.write_bytes(original_selector)
    config_file.write_bytes(original_config)
    data['generator']['executable'] = 'scpp.selector'
    data['generator']['inputs'] = inputs[:-1]
    (provider / 'module.json').write_text(json.dumps(data))
    denied(launcher, provider, b'Undeclared selector input: ' + inputs[-1].encode())
    assert (provider / 'generated').resolve() == updated_dir and archive_state(archive) == updated_archive
    (provider / 'module.json').write_bytes(original_manifest)
    assert old_customer.publish(launcher, provider, None) == archive
    _, restored, plan = generation(stage, provider, inputs)
    assert restored == base_state and plan == base_plan and archive_state(archive) == base_archive
    (work / 'generation.json').write_text(json.dumps(restored, indent=2) + '\n')
    (work / 'plan.json').write_bytes(plan)
    artifact = work / 'detached projection'
    pin, meta, archives = detach(archive, artifact)
    assert set(meta['functions']) == {f'decode_{kind}', f'encode_{kind}'}, meta['functions']
    assert set(meta['records']) == {name for row in config['names'].values() for name in row.values()}, meta['records']
    root = config['names']['']['record']
    assert meta['functions'][f'decode_{kind}']['result'] == f'result<{root}>'
    encoder = meta['functions'][f'encode_{kind}']
    assert encoder['result'] == 'result<string>' and encoder['parameters'] == [
        {'name': 'input', 'mode': 'readonly_reference', 'type': 'string'},
    ]
    shutil.rmtree(provider)
    print(f'{kind}: ordinary generation with SDK identity {restored["provenance"]["sdk"]}. '
          'Unchanged reuse, selector edit, rejected edit, allowlist denial, missing input, and restoration passed.',
          flush=True)
    return artifact, pin, meta, archives


def observe(stage, work, kind, native, expected_plan):
    work.mkdir()
    artifact, pin, meta, archives = publication(stage, work, kind, expected_plan)
    app = work / 'app'
    manifest(app, name=f'ordinary_{kind}_app', general_api=True, entry='main.phs', sources=['main.phs'],
             dependencies={'runtime': RUNTIME_JSON, meta['module']: {'path': str(artifact)}})
    shutil.copyfile(HERE / f'ordinary_{kind}.phs', app / 'main.phs')
    for mode, flags in old_customer.MODES:
        binary, receipt = old_customer.audit_build(stage / 'scpp', app, mode, flags, archives)
        assert all('projection.phs' not in source for source in json.loads(receipt.read_bytes())['sources'])
        compare = compare_customer if kind == 'customer' else compare_invoice
        compare(native, binary)
        broken = old_customer.BROKEN if kind == 'customer' else old_invoice.BROKEN
        reference, _, _, prior = run(native, broken).rsplit(b'|', 3)
        failure, origin, lineno, retained = run(binary, broken, 'encode-only').rsplit(b'|', 3)
        assert (reference, prior) == (failure, retained) and reference.startswith(b'error|')
        assert origin == b'runtime-json-reader/pull_reader.phs' and int(lineno) > 0
        for wire, expected in PROBES[kind]:
            assert run(binary, wire, 'inspect') == expected, (kind, mode, wire)
        print(f'{kind} {mode}: detached archive {pin}, primary {archives[0].stem}, '
              f'original native wire oracle and {len(PROBES[kind])} presence/readonly checks passed.', flush=True)


def old_archives(stage, work, args):
    work.mkdir()
    customer_pkg, invoice_pkg = work / 'prior customer', work / 'prior invoice'
    customer_pin, customer_meta, customer_archives = detach(args.old_customer, customer_pkg)
    assert customer_pin == old_invoice.CUSTOMER_PIN and customer_archives[0].stem == old_invoice.CUSTOMER_ARCHIVE
    old_customer.verify_layout(customer_meta)
    invoice_pin, invoice_meta, invoice_archives = detach(args.old_invoice, invoice_pkg)
    assert invoice_pin == '0ac32825938fe800d3913edc88683f367763344af569ccdf237e3910ee5f361c'
    assert invoice_archives[0].stem == '6d0a10d3db25997db597eab0f89a1846700f2e6b282c2e4758272857806e5c80'
    old_invoice.verify_layout(invoice_meta)
    customer_app = old_customer.consumer(work, customer_pkg)
    invoice_app = work / 'prior invoice app'
    data = json.loads((args.old_invoice_app / 'module.json').read_text())
    data['dependencies'][invoice_meta['module']]['path'] = str(invoice_pkg)
    manifest(invoice_app, **data)
    for name in data['sources']:
        shutil.copyfile(args.old_invoice_app / name, invoice_app / name)
    for mode, flags in old_customer.MODES:
        binary, _ = old_customer.audit_build(stage / 'scpp', customer_app, mode, flags, customer_archives)
        assert run(binary, old_customer.WIRE) == b'ARM|GOT|new|FIN|' + old_customer.PUBLISHED
        binary, _ = old_customer.audit_build(stage / 'scpp', invoice_app, mode, flags, invoice_archives)
        old_invoice.compare(binary, args.invoice_native)
        print(f'{mode}: exact earlier Customer v1 {customer_pin} and shallow Invoice v2 {invoice_pin} passed.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('stage', 'work', 'customer-native', 'customer-plan', 'invoice-native', 'invoice-plan',
                 'old-customer', 'old-invoice', 'old-invoice-app'):
        parser.add_argument(name.replace('-', '_'), type=lambda path: Path(path).resolve())
    args = parser.parse_args()
    assert not args.work.is_relative_to(args.stage)
    assert not (args.stage / 'compiler/05_backend/emit_cpp').exists()
    os.environ.pop('SCPP_SOURCE_GENERATORS', None)
    args.work.mkdir()
    observe(args.stage, args.work / 'customer', 'customer', args.customer_native, args.customer_plan)
    observe(args.stage, args.work / 'invoice', 'invoice', args.invoice_native, args.invoice_plan)
    old_archives(args.stage, args.work / 'prior controls', args)
