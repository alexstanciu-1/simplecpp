"""Reproduce the detached typed Invoice result, native cases and rollback."""

import argparse
import copy
import hashlib
import json
from pathlib import Path
import shutil

from check import HERE, RUNTIME_JSON, SELECTOR_SKIP, manifest, run
from generate_invoice_typed import EMPTY_CHILD, EXPORT, ROOT, generate, generate_consumer
from invoice_check import FAILURE, SUCCESS, prepare_invoice
from manifest_check import archive_state
import projection_check as customer


V2 = 'inline-readonly-projection-v2'
WIRE = r'{"Items":[],"RecipientIds":[],"DeliveryNote":{"Text":"ignored"},"TaxRate":"","DueDate":"heap-backed counted NUL \u0000 text","IssueDate":null,"Id":0}'
UNICODE = r'{"IssueDate":"/é➜🙂\u001b","TaxRate":"\u007f","Number":"","CustomerName":"A\u0000B"}'
BROKEN = FAILURE[4]
OLD = b'heap-backed destination longer than inline'
OLD_JSON = b'{"Number":"' + OLD + b'"}'
SENTINEL = b'L:0:prior-only:0\n'
CUSTOMER_PIN = 'fc38b9d21d22c7939ea3c27ffd0a484d2a01e19411c695fa1b977a3d167587cb'
CUSTOMER_ARCHIVE = '111877fe702d3d500167ab86fd077fbccf55fc71dd3f1872832be6101816bcff'


def verify_layout(meta):
    rows = meta['records']
    expected = {
        ROOT: (208, 8), EMPTY_CHILD: (1, 1), 'InvoiceWordCell': (24, 8),
        'InvoiceNullableTextCell': (32, 8), 'InvoiceDeliveryNoteCell': (24, 8),
        'InvoiceTextCell': (32, 8),
    }
    assert {name: (row['size'], row['alignment']) for name, row in rows.items()} == expected
    assert rows[EMPTY_CHILD]['fields'] == []
    assert [(field['name'], field['offset']) for field in rows[ROOT]['fields']] == [
        ('Id', 0), ('Number', 24), ('CustomerName', 56), ('IssueDate', 88), ('DueDate', 120),
        ('TaxRate', 152), ('DeliveryNote', 184),
    ]
    for name, row in rows.items():
        assert row['identity'] == [meta['module'], name] and row['collections'] == meta['requires']['collections']
        assert row['storage'] == ('inline-readonly-projection-v1' if name == 'InvoiceTextCell' else V2)
    for name, payload, lifetime in (
        ('InvoiceWordCell', 'int64', 'nullable-scalar'),
        ('InvoiceNullableTextCell', 'string', 'nullable-owned-text'),
        ('InvoiceDeliveryNoteCell', {'record': EMPTY_CHILD}, 'nullable-inline-record'),
    ):
        assert rows[name]['fields'] == [
            {'name': 'Seen', 'type': 'bool_t', 'offset': 0, 'lifetime': 'scalar'},
            {'name': 'Value', 'type': {'nullable': payload}, 'offset': 8, 'lifetime': lifetime},
        ]
    signature, = meta['functions'].values()
    assert signature['result'] == f'result<{ROOT}>' and signature['abi'] == 'ordinary-inline-record-v1'
    assert signature['parameters'] == [{'name': 'input', 'mode': 'readonly_reference', 'type': 'string'}]
    assert b'InvoiceData' not in json.dumps(rows).encode()


def native_batch_and_trace(encoded):
    # The native decode result retains omission. Native visitation of a defaulted
    # source model cannot reconstruct it. Apply the row contract to the native
    # decoded fields and their preserved order for this detached comparator.
    prior_rows = b'R:17:-1:-1::InvoiceData:absent\n'
    prior_cells = b'C:0:-1:Number:S:42:' + OLD + b'\n'
    rows = prior_rows + b'R:29:-1:-1::InvoiceData:absent\n'
    trace = b'O::-1:InvoiceData\n'
    cells = prior_cells
    for name, value in json.loads(encoded).items():
        name = name.encode()
        if isinstance(value, dict):
            assert name == b'DeliveryNote' and not value
            rows += b'R:29:1:-1:DeliveryNote:DeliveryNoteData:absent\n'
            trace += b'O:DeliveryNote:-1:DeliveryNoteData\no\n'
            continue
        if value is None:
            kind, wire = b'N', b''
        elif isinstance(value, int):
            kind, wire = b'I', str(value).encode()
        else:
            assert isinstance(value, str)
            data = value.encode()
            kind, wire = b'S', str(len(data)).encode() + b':' + data
        trace += kind + b':' + name + b':-1:' + wire + b'\n'
        cells += b'C:1:-1:' + name + b':' + kind + b':' + (b'null' if value is None else wire) + b'\n'
    return rows + cells + SENTINEL, trace + b'o\n', prior_rows + prior_cells + SENTINEL


def compare(binary, native):
    for wire, expected in SUCCESS + ((WIRE, None), (UNICODE, None)):
        result = run(native, wire)
        assert result.startswith(b'ok|')
        assert expected is None or result == b'ok|' + expected
        assert run(binary, 'decode', wire) == result
        rows, trace, _ = native_batch_and_trace(result[3:])
        assert run(binary, 'trace', wire) == trace
        assert run(binary, 'rows', wire) == rows
    for wire in FAILURE:
        expected = run(native, wire)
        err, origin, lineno, old = expected.rsplit(b'|', 3)
        got, site, position, previous = run(binary, 'decode', wire).rsplit(b'|', 3)
        assert (got, previous) == (err, old) and (origin, lineno, old) == (b'', b'0', OLD)
        assert site == b'runtime-json-reader/pull_reader.phs' and int(position) > 0
    selected = run(native, WIRE)[3:]
    rows, _, prior = native_batch_and_trace(selected)
    assert run(binary, 'fail', WIRE) == b'row rejected\n' + prior
    assert run(binary, 'retry', WIRE) == b'row rejected\n' + prior + rows
    return selected, rows, prior


def allocation_denials(binary, preload, selected, rows, prior, *, populated=WIRE, broken=BROKEN, old=OLD_JSON):
    def measure(mode, wire, ordinal):
        env = {'LD_PRELOAD': str(preload), 'SCPP_PROJECTION_ALLOC_AT': str(ordinal)}
        result = customer.command(binary, mode, wire, env=env)
        count, denied, live = customer.REPORT.unpack(result.stderr[-customer.REPORT.size:])
        assert denied == bool(ordinal) and live == 0, (mode, ordinal, result)
        return count, result.returncode, result.stdout, result.stderr[:-customer.REPORT.size]

    counts = []
    for mode, wire, preserved, expected in (
        ('decode_alloc', populated, old, b'ARM|GOT|ok|FIN|' + selected),
        ('decode_alloc', broken, old, None),
        ('alloc', populated, prior, b'ARM|GOT|FIN|' + rows),
        ('alloc_fail', populated, prior, b'ARM|GOT|row rejected\nFIN|' + prior),
    ):
        total, status, stdout, stderr = measure(mode, wire, 0)
        assert total > 0 and status == 0 and not stderr
        if expected is None:
            assert stdout.startswith(b'ARM|GOT|error|') and stdout.endswith(b'|FIN|' + old)
        else:
            assert stdout == expected
        for ordinal in range(1, total + 1):
            _, status, stdout, stderr = measure(mode, wire, ordinal)
            assert (status, stdout, stderr) == (1, b'ARM|FIN|' + preserved, b'allocation_failed\n'), (mode, ordinal, status, stdout, stderr)
        counts.append(total)
    return counts


def rebind(meta):
    row = meta['functions'][EXPORT]
    records = {name: meta['records'][name] for name in sorted(meta['records'])}
    inputs = [V2, meta['module'], EXPORT, row['result'], meta['requires']['collections'], records]
    digest = hashlib.sha256(json.dumps(inputs, separators=(',', ':')).encode()).hexdigest()
    row['symbol'] = f'fn_Q_export_{meta["module"].encode().hex()}_{EXPORT.encode().hex()}_projection_{digest}'


def verify_warm(launch, app, artifact, warm, selected):
    selection = artifact / 'module.json'
    original = selection.read_bytes()
    base, archives = customer.receipt(artifact)
    symbol = base['functions'][EXPORT]['symbol']
    rebind(base)
    assert base['functions'][EXPORT]['symbol'] == symbol
    for case in ('rename', 'order', 'empty-layout', 'lifetime'):
        meta = copy.deepcopy(base)
        fields = meta['records'][ROOT]['fields']
        if case == 'rename':
            fields[4]['name'] = 'BillingDate'
        elif case == 'order':
            fields[4], fields[5] = fields[5], fields[4]
            fields[4]['offset'], fields[5]['offset'] = fields[5]['offset'], fields[4]['offset']
        elif case == 'empty-layout':
            meta['records'][EMPTY_CHILD]['size'] = 0
        else:
            meta['records']['InvoiceNullableTextCell']['fields'][1]['lifetime'] = 'scalar'
        rebind(meta)
        altered = json.dumps(meta, indent=2).encode()
        pin = hashlib.sha256(altered).hexdigest()
        generation = artifact / pin
        generation.mkdir()
        (generation / 'interface.json').write_bytes(altered)
        for archive in archives:
            (generation / archive.name).hardlink_to(archive)
        selection.write_text(json.dumps(dict(json.loads(original), publication=pin)))
        reason = EMPTY_CHILD if case == 'empty-layout' else f'{EXPORT} archive binding'
        try:
            for _, flags in customer.MODES:
                result = customer.command(launch, 'build', app, *flags)
                assert result.returncode == 1 and not result.stdout
                assert f'Invalid Runtime 2 readonly projection: {reason}'.encode() in result.stderr, result
            assert all(hashlib.sha256(path.read_bytes()).digest() == digest for path, digest in warm.items())
        finally:
            selection.write_bytes(original)
        for _, flags in customer.MODES:
            exe = Path(run(launch, 'build', app, *flags).decode().strip())
            assert run(exe, 'decode', WIRE) == b'ok|' + selected
        assert all(hashlib.sha256(path.read_bytes()).digest() == digest for path, digest in warm.items())


def qualify(sdk, work, native, native_plan, customer_v1):
    work.mkdir()
    model = work / 'model'
    selection = work / 'shallow.phs'
    prepare_invoice(model, selection)
    compiler = sdk / 'compiler'
    plan = run('php8.5', HERE / 'plan.php', compiler, compiler / 'metadata/linux-x86_64.json', model, selection, 'projected')
    assert plan == native_plan.read_bytes()
    plan = json.loads(plan)
    launch = sdk / 'scpp'
    provider = work / 'provider'
    manifest(provider, kind='library', name='typed_invoice', general_api=True,
             sources=['projection.phs'], dependencies={'runtime': RUNTIME_JSON})
    (provider / 'projection.phs').write_text(generate(plan, SELECTOR_SKIP.read_text()))
    built = customer.publish(launch, provider, None)
    state = archive_state(built)
    assert customer.publish(launch, provider, None) == built and archive_state(built) == state
    artifact = work / 'detached invoice'
    shutil.copytree(built, artifact)
    shutil.rmtree(provider)
    shutil.rmtree(model)
    selection.unlink()
    assert all(file.suffix in ('.a', '.json') for file in artifact.rglob('*') if file.is_file())
    meta, archives = customer.receipt(artifact)
    verify_layout(meta)

    app = work / 'application'
    authored = ['invoice_typed_consumer.phs', 'traversal_sink.phs', 'traversal_dump.phs']
    manifest(app, name='invoice_typed_consumer', general_api=True, entry=authored[0],
             sources=[*authored, 'walk.phs', 'quote.phs'],
             dependencies={'runtime': RUNTIME_JSON, meta['module']: {'path': str(artifact)}})
    for source in authored:
        shutil.copyfile(HERE / source, app / source)
    (app / 'walk.phs').write_text(generate_consumer(plan))
    # Reuse the native-compatible authored counted JSON writer's string primitive.
    writer = (HERE.parents[1] / 'json/writer.phs').read_text()
    quote, separator, _ = writer.partition('export function encode_int64')
    assert separator and quote.count('export function ') == 1
    (app / 'quote.phs').write_text(quote.replace('export function ', 'function ', 1))
    preload = work / 'allocation.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror', HERE / 'projection_alloc.c', '-o', preload)
    warm = {}
    pin = json.loads((artifact / 'module.json').read_bytes())['publication']

    old_meta, old_archives = customer.receipt(customer_v1)
    customer.verify_layout(old_meta)
    assert old_archives[0].stem == CUSTOMER_ARCHIVE and old_archives[0].parent.name == CUSTOMER_PIN
    old_app = customer.consumer(work, customer_v1)
    for mode, flags in customer.MODES:
        binary, receipt = customer.audit_build(launch, app, mode, flags, archives)
        for file in (binary, receipt):
            warm[file] = hashlib.sha256(file.read_bytes()).digest()
        selected, rows, prior = compare(binary, native)
        counts = allocation_denials(binary, preload, selected, rows, prior)
        unchanged, _ = customer.audit_build(launch, old_app, mode, flags, old_archives)
        assert run(unchanged, customer.WIRE) == b'ARM|GOT|new|FIN|' + customer.PUBLISHED
        print(f'{mode}: {pin}, primary {archives[0].stem}; {len(SUCCESS)+2} decode/encode/walk/bind outcomes, '
              f'{len(FAILURE)} checked failures, rollback/retry and allocation denials {counts}; exact Customer v1 passed.', flush=True)
    verify_warm(launch, app, artifact, warm, selected)
    print('Four correctly re-pinned metadata mismatches denied; warm executables and LLVM manifests restored byte-for-byte.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('sdk', 'work', 'native_oracle', 'native_plan', 'customer_v1'):
        parser.add_argument(name, type=Path)
    qualify(*(path.resolve() for path in vars(parser.parse_args()).values()))
