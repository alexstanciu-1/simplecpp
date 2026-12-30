"""Qualify the explicit deep Invoice selection using detached LLVM 2 archives."""

import argparse
import copy
import hashlib
import json
from pathlib import Path
import shutil

from check import HERE, EXAMPLE, RUNTIME_JSON, SELECTOR_SKIP, manifest, run
from generate_invoice_deep import EXPORT, ITEM, NOTE, ROOT, generate
from invoice_check import prepare_invoice
import invoice_typed_check as shallow
from manifest_check import archive_state
import projection_check as customer


OLD = b'{"Number":"heap-backed prior invoice number","DeliveryNote":{"Text":"heap-backed prior delivery note"},"Items":[{"Description":"heap-backed prior item description"}]}'
WIRE = r'{"Items":[{"Description":"same heap item with counted \u0000 bytes"},{"Description":"lower in wire order"},{"Description":"same heap item with counted \u0000 bytes"},{"Quantity":2},{"Description":""}],"RecipientIds":[],"DeliveryNote":{"Text":"heap note with counted \u0000 bytes"},"Number":"A"}'
BROKEN = r'{"DeliveryNote":{"Text":"failed candidate heap text"},"Items":[{"Description":"completed heap item"},{"Description":null}]}'
SUCCESS = (
    '{}', '{"Items":[]}', '{"DeliveryNote":null}', '{"DeliveryNote":{}}',
    '{"DeliveryNote":{"Text":""},"Items":[]}', '{"Items":[{},{"Description":""}]}',
    '{"Number":"","CustomerName":"Ada","Items":[],"RecipientIds":[]}',
    r'{"CustomerName":"/É\u001b","DeliveryNote":{"Text":"A\u0000B"}}', WIRE,
)
FAILURE = (
    '{"Items":null}', '{"Items":{}}', '{"Items":[null]}',
    '{"Items":[{"Description":"heap first item before null"},null]}',
    '{"DeliveryNote":{"Text":null}}', '{"DeliveryNote":[]}',
    '{"DeliveryNote":{"Text":"twice","Text":"again"}}',
    '{"Items":[{"Quantity":[false,]}]}', '{"Items":[{"Alien":0}]}',
    '{"Items":[],"Items":[]}', '{"Number":null}', '{} true', BROKEN,
)
SHALLOW_PIN = '0ac32825938fe800d3913edc88683f367763344af569ccdf237e3910ee5f361c'
SHALLOW_ARCHIVE = '6d0a10d3db25997db597eab0f89a1846700f2e6b282c2e4758272857806e5c80'


def verify_layout(meta):
    rows = meta['records']
    assert {name: (row['size'], row['alignment']) for name, row in rows.items()} == {
        ROOT: (136, 8), NOTE: (32, 8), ITEM: (32, 8), 'InvoiceDeepDeliveryNoteCell': (48, 8),
        'InvoiceDeepItemsCell': (24, 8), 'InvoiceDeepTextCell': (32, 8),
    }
    assert [(field['name'], field['offset']) for field in rows[ROOT]['fields']] == [
        ('Number', 0), ('CustomerName', 32), ('DeliveryNote', 64), ('Items', 112),
    ]
    assert rows['InvoiceDeepDeliveryNoteCell']['fields'][1] == {
        'name': 'Value', 'type': {'nullable': {'record': NOTE}}, 'offset': 8, 'lifetime': 'nullable-inline-record',
    }
    assert rows['InvoiceDeepItemsCell']['fields'][1] == {
        'name': 'Value', 'type': {'vector': {'record': ITEM}, 'owner': 'compact32', 'element_size': 32,
                                 'element_alignment': 8, 'element_stride': 32}, 'offset': 8, 'lifetime': 'dense-vector',
    }
    for name, row in rows.items():
        assert row['identity'] == [meta['module'], name] and row['collections'] == meta['requires']['collections']
        assert row['storage'] == (shallow.V2 if name in (ROOT, 'InvoiceDeepDeliveryNoteCell') else 'inline-readonly-projection-v1')
    export = meta['functions'][EXPORT]
    assert export['result'] == f'result<{ROOT}>' and export['abi'] == 'ordinary-inline-record-v1'
    assert export['parameters'] == [{'name': 'input', 'mode': 'readonly_reference', 'type': 'string'}]
    assert all(name not in json.dumps(rows) for name in ('InvoiceData', 'DeliveryNoteData', 'InvoiceItemData'))


def append_expected(batch, projection, root):
    # The native checked projection retains wire omission; native live-model
    # visitors cannot represent it once the ordinary defaults have run.
    trace = []
    rows, cells, sequences = batch

    def begin(model, field, index, parent):
        row = len(rows)
        rows.append(f'R:{root}:{parent}:{index}:{field}:{model}:absent\n'.encode())
        trace.append(f'O:{field}:{index}:{model}\n'.encode())
        return row

    def add_cell(row, key, value):
        if value is None:
            cells.append(f'C:{row}:-1:{key}:N:null\n'.encode())
            trace.append(f'N:{key}:-1:\n'.encode())
            return
        data = value.encode()
        counted = str(len(data)).encode() + b':' + data + b'\n'
        cells.append(f'C:{row}:-1:{key}:S:'.encode() + counted)
        trace.append(f'S:{key}:-1:'.encode() + counted)

    row = begin('InvoiceData', '', -1, -1)
    for key, value in projection.items():
        if key == 'Items':
            sequences.append(f'L:{row}:Items:{len(value)}\n'.encode())
            trace.append(f'Q:Items:-1:{len(value)}\n'.encode())
            for index, item in enumerate(value):
                child = begin('InvoiceItemData', key, index, row)
                for leaf, text in item.items():
                    add_cell(child, leaf, text)
                trace.append(b'o\n')
            trace.append(b'q\n')
        elif isinstance(value, dict):
            assert key == 'DeliveryNote'
            child = begin('DeliveryNoteData', key, -1, row)
            for leaf, text in value.items():
                add_cell(child, leaf, text)
            trace.append(b'o\n')
        else:
            add_cell(row, key, value)
    trace.append(b'o\n')
    return b''.join(trace)


def dump_expected(batch):
    return b''.join(line for lines in batch for line in lines)


def compare(binary, native):
    assert run(native, OLD) == b'ok|' + OLD
    before = ([], [], [])
    append_expected(before, json.loads(OLD), 17)
    before[2].append(b'L:0:prior-only:0\n')
    prior = dump_expected(before)
    assert run(binary, 'presence', '{}') == b'omitted:0'
    assert run(binary, 'presence', '{"Items":[]}') == b'seen:0'
    assert run(binary, 'presence', WIRE) == b'seen:5'
    for wire in SUCCESS:
        encoded = run(native, wire)
        assert encoded.startswith(b'ok|') and run(binary, 'decode', wire) == encoded
        batch = copy.deepcopy(before)
        trace = append_expected(batch, json.loads(encoded[3:]), 29)
        assert run(binary, 'trace', wire) == trace
        assert run(binary, 'rows', wire) == dump_expected(batch)
    for wire in FAILURE:
        expected, origin, lineno = run(native, wire).rsplit(b'|', 2)
        got, site, position, previous = run(binary, 'decode', wire).rsplit(b'|', 3)
        assert expected.startswith(b'error|') and (origin, lineno) == (b'', b'0')
        assert (got, previous) == (expected, OLD) and site == b'runtime-json-reader/pull_reader.phs' and int(position) > 0
    selected = run(native, WIRE)[3:]
    batch = copy.deepcopy(before)
    append_expected(batch, json.loads(selected), 29)
    rows = dump_expected(batch)
    assert run(binary, 'fail', WIRE) == b'row rejected\n' + prior
    assert run(binary, 'retry', WIRE) == b'row rejected\n' + prior + rows
    assert run(binary, 'decode_retry', BROKEN, WIRE) == run(binary, 'decode', BROKEN) + b'\n' + selected
    return selected, rows, prior


def verify_warm(launch, app, artifact, warm, selected):
    selection = artifact / 'module.json'
    original = selection.read_bytes()
    base, archives = customer.receipt(artifact)
    for case in ('rename', 'guard', 'stride'):
        meta = copy.deepcopy(base)
        if case == 'rename':
            meta['records'][NOTE]['fields'][0]['name'] = 'Body'
        elif case == 'guard':
            meta['records']['InvoiceDeepDeliveryNoteCell']['fields'][1]['lifetime'] = 'inline-record'
        else:
            meta['records']['InvoiceDeepItemsCell']['fields'][1]['type']['element_stride'] *= 2
        records = {name: meta['records'][name] for name in sorted(meta['records'])}
        row = meta['functions'][EXPORT]
        inputs = [shallow.V2, meta['module'], EXPORT, row['result'], meta['requires']['collections'], records]
        digest = hashlib.sha256(json.dumps(inputs, separators=(',', ':')).encode()).hexdigest()
        row['symbol'] = row['symbol'].rsplit('_', 1)[0] + '_' + digest
        altered = json.dumps(meta, indent=2).encode()
        pin = hashlib.sha256(altered).hexdigest()
        generation = artifact / pin
        generation.mkdir()
        (generation / 'interface.json').write_bytes(altered)
        for archive in archives:
            (generation / archive.name).hardlink_to(archive)
        selection.write_text(json.dumps(dict(json.loads(original), publication=pin)))
        try:
            for _, flags in customer.MODES:
                result = customer.command(launch, 'build', app, *flags)
                assert result.returncode == 1 and not result.stdout
                assert f'Invalid Runtime 2 readonly projection: {EXPORT} archive binding'.encode() in result.stderr, result
            assert all(hashlib.sha256(path.read_bytes()).digest() == digest for path, digest in warm.items())
        finally:
            selection.write_bytes(original)
        for _, flags in customer.MODES:
            exe = Path(run(launch, 'build', app, *flags).decode().strip())
            assert run(exe, 'decode', WIRE) == b'ok|' + selected
        assert all(hashlib.sha256(path.read_bytes()).digest() == digest for path, digest in warm.items())


def reject_unqualified_payload(launch, work):
    source = work / 'unqualified payload'
    manifest(source, name='projection_optional_vector_control', kind='library', general_api=True, sources=['main.phs'])
    (source / 'main.phs').write_text("""export data struct UnqualifiedVectorProjection {
    public readonly vector<int> $Values;
}
export data struct UnqualifiedOptionalCell {
    public readonly bool $Seen;
    public readonly ?UnqualifiedVectorProjection $Value;
}
export function read_unqualified(const string &$input):result<UnqualifiedOptionalCell> {
    $cell UnqualifiedOptionalCell = {Seen:false, Value:null};
    return $cell;
}
""")
    denied = customer.command(launch, 'build', source)
    assert denied.returncode == 1 and not denied.stdout
    assert b'Invalid Runtime 2 readonly projection: UnqualifiedOptionalCell' in denied.stderr, denied


def qualify(sdk, work, native, native_plan, shallow_v2, customer_v1, prior_sdk):
    work.mkdir()
    model = work / 'model'
    selection = work / 'selection.phs'
    prepare_invoice(model, selection)
    shutil.copyfile(EXAMPLE / 'invoice/selection.phs', selection)
    compiler = sdk / 'compiler'
    plan = run('php8.5', HERE / 'plan.php', compiler, compiler / 'metadata/linux-x86_64.json', model, selection, 'projected')
    assert plan == native_plan.read_bytes()
    launch = sdk / 'scpp'
    provider = work / 'provider'
    manifest(provider, kind='library', name='typed_deep_invoice', general_api=True,
             sources=['projection.phs'], dependencies={'runtime': RUNTIME_JSON})
    (provider / 'projection.phs').write_text(generate(json.loads(plan), SELECTOR_SKIP.read_text()))
    built = customer.publish(launch, provider, None)
    state = archive_state(built)
    assert customer.publish(launch, provider, None) == built and archive_state(built) == state
    artifact = work / 'detached deep invoice'
    shutil.copytree(built, artifact)
    shutil.rmtree(provider)
    shutil.rmtree(model)
    selection.unlink()
    assert all(file.suffix in ('.a', '.json') for file in artifact.rglob('*') if file.is_file())
    meta, archives = customer.receipt(artifact)
    verify_layout(meta)

    old_customer, customer_archives = customer.receipt(customer_v1)
    customer.verify_layout(old_customer)
    assert (customer_archives[0].parent.name, customer_archives[0].stem) == (shallow.CUSTOMER_PIN, shallow.CUSTOMER_ARCHIVE)
    old_shallow, shallow_archives = customer.receipt(shallow_v2)
    shallow.verify_layout(old_shallow)
    assert (shallow_archives[0].parent.name, shallow_archives[0].stem) == (SHALLOW_PIN, SHALLOW_ARCHIVE)
    old_app = customer.consumer(work, customer_v1)
    app = work / 'application'
    authored = ['invoice_deep_consumer.phs', 'invoice_deep_views.phs', 'traversal_sink.phs', 'traversal_dump.phs']
    manifest(app, name='invoice_deep_consumer', general_api=True, entry=authored[0],
             sources=[*authored, 'quote.phs'], dependencies={'runtime': RUNTIME_JSON, meta['module']: {'path': str(artifact)},
               old_shallow['module']: {'path': str(shallow_v2)}, old_customer['module']: {'path': str(customer_v1)}})
    for source in authored:
        shutil.copyfile(HERE / source, app / source)
    writer = (HERE.parents[1] / 'json/writer.phs').read_text()
    quote, separator, _ = writer.partition('export function encode_int64')
    assert separator and quote.count('export function ') == 1
    (app / 'quote.phs').write_text(quote.replace('export function ', 'function ', 1))
    cold_denial = customer.command(prior_sdk / 'scpp', 'check', app)
    assert cold_denial.returncode == 1 and b'Invalid Runtime 2 readonly projection: InvoiceDeepDeliveryNoteCell' in cold_denial.stderr, cold_denial
    assert not (app / 'build').exists()
    preload = work / 'allocation.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror', HERE / 'projection_alloc.c', '-o', preload)
    warm = {}
    for mode, flags in customer.MODES:
        binary, receipt = customer.audit_build(launch, app, mode, flags, [*archives, *shallow_archives, *customer_archives])
        for file in (binary, receipt):
            warm[file] = hashlib.sha256(file.read_bytes()).digest()
        selected, rows, prior = compare(binary, native)
        counts = shallow.allocation_denials(binary, preload, selected, rows, prior, populated=WIRE, broken=BROKEN, old=OLD)
        unchanged, _ = customer.audit_build(launch, old_app, mode, flags, customer_archives)
        assert run(unchanged, customer.WIRE) == b'ARM|GOT|new|FIN|' + customer.PUBLISHED
        assert run(binary, 'old_shallow', '{"DeliveryNote":{},"Id":0}') == b'shallow:0:present'
        print(f'{mode}: {archives[0].parent.name} primary {archives[0].stem}, {len(SUCCESS)} selected outputs/traces, '
              f'{len(FAILURE)} checked failures, rollback/retry and allocation denials {counts}; exact shallow and Customer passed.', flush=True)
    verify_warm(launch, app, artifact, warm, selected)
    reject_unqualified_payload(launch, work)
    print('Three re-pinned metadata mismatches denied and warm artifacts recovered. Prior v2 reader and guarded vector payload deny before linking.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('sdk', 'work', 'native_oracle', 'native_plan', 'shallow_v2', 'customer_v1', 'prior_sdk'):
        parser.add_argument(name, type=Path)
    qualify(*(path.resolve() for path in vars(parser.parse_args()).values()))
