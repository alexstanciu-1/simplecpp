"""Qualify null and omission in the detached invoice shallow selection."""

import argparse
import json
from pathlib import Path
import shutil
import sys

from check import EXAMPLE, HERE, RUNTIME_JSON, SELECTOR_SKIP, manifest, qualified_archive, run


SUCCESS = (
    ('{}', b'{}'),
    ('{"Id":null}', b'{"Id":null}'),
    ('{"Id":0}', b'{"Id":0}'),
    ('{"Id":-9223372036854775808,"TaxRate":"0"}', b'{"Id":-9223372036854775808,"TaxRate":"0"}'),
    ('{"TaxRate":null,"DueDate":"","IssueDate":null}', b'{"IssueDate":null,"DueDate":"","TaxRate":null}'),
    ('{"IssueDate":"","DueDate":null,"TaxRate":"A\\u0000B"}', b'{"IssueDate":"","DueDate":null,"TaxRate":"A\\u0000B"}'),
    ('{"DeliveryNote":null,"CustomerName":"Ada","Number":"N2","Items":[]}',
     b'{"Number":"N2","CustomerName":"Ada","DeliveryNote":null}'),
    ('{"DeliveryNote":{}}', b'{"DeliveryNote":{}}'),
    ('{"DeliveryNote":{"Text":{"ignored":[false,null]}},"RecipientIds":[17,42]}', b'{"DeliveryNote":{}}'),
    ('{"Id":null,"IssueDate":"heap-backed date text beyond inline storage","DeliveryNote":null}',
     b'{"Id":null,"IssueDate":"heap-backed date text beyond inline storage","DeliveryNote":null}'),
)
FAILURE = (
    '{"Id":false}',
    '{"Id":1.0}',
    '{"Id":9223372036854775808}',
    '{"IssueDate":17}',
    '{"IssueDate":"previous decoded heap-backed text","TaxRate":false}',
    '{"TaxRate":nul}',
    '{"Id":null,"Id":0}',
    '{"DeliveryNote":{"Unknown":1}}',
    '{"DeliveryNote":{"Text":{"duplicate":null,"duplicate":false}}}',
    '{"DeliveryNote":[]}',
    '{"Items":[null,]}',
    '{"IssueDate":null} false',
)


def compare(native, binary):
    for source, expected in SUCCESS:
        assert run(native, source) == b'ok|' + expected
        assert run(binary, source) == b'ok|' + expected
    for source in FAILURE:
        native_error = run(native, source)
        native_message, origin, line, prior = native_error.rsplit(b'|', 3)
        installed_message, site, position, preserved = run(binary, source).rsplit(b'|', 3)
        assert native_message.startswith(b'error|') and (origin, line) == (b'', b'0'), (source, native_error)
        assert (installed_message, preserved) == (native_message, prior), (source, native_message, installed_message)
        assert site == b'runtime-json-reader/pull_reader.phs' and int(position) > 0, (source, site, position)


def prepare_invoice(model, selection):
    manifest(model, name='invoice_model', entry='model.phs', sources=['model.phs', 'children.phs'], cpp_namespace='sales::orm')
    source = (EXAMPLE / 'invoice/model.phs').read_text()
    # Use the same split and prepared data declarations as the stock native invoice qualifier.
    children, parent = source.replace('class ', 'data class ').split('data class InvoiceData {')
    (model / 'children.phs').write_text(children)
    (model / 'model.phs').write_text('data class InvoiceData {' + parent)
    selection.write_text('return InvoiceData::{*};\n')


def verify(stage, work, native, native_plan):
    work.mkdir()
    model = work / 'model'
    selection = work / 'shallow.phs'
    prepare_invoice(model, selection)
    compiler = stage / 'compiler'
    plan = run('php8.5', HERE / 'plan.php', compiler, compiler / 'metadata/linux-x86_64.json',
               model, selection, 'projected')
    assert plan == native_plan.read_bytes()
    plan_file = work / 'plan.json'
    plan_file.write_bytes(plan)

    provider = work / 'provider'
    manifest(provider, kind='library', name='invoice_nullable_projection', general_api=True,
             sources=['projection.phs'], dependencies={'runtime': RUNTIME_JSON})
    run(sys.executable, HERE / 'generate.py', plan_file, SELECTOR_SKIP, provider / 'projection.phs', 'project_invoice_nullable')
    launcher = stage / 'scpp'
    built = Path(run(launcher, 'build', provider).decode().strip())
    artifact = work / 'detached'
    shutil.copytree(built, artifact)
    shutil.rmtree(provider)
    shutil.rmtree(model)
    assert not list(artifact.rglob('*.phs'))
    pin, archives = qualified_archive(artifact, 'project_invoice_nullable')

    app = work / 'app'
    manifest(app, name='invoice_nullable_app', entry='main.phs', general_api=True, sources=['main.phs'],
             dependencies={'runtime': RUNTIME_JSON, 'invoice_nullable_projection': {'path': str(artifact)}})
    (app / 'main.phs').write_text((HERE / 'consumer.phs').read_text().replace('project_customer(', 'project_invoice_nullable('))
    for mode in ('debug', 'release'):
        flags = ('--release',) if mode == 'release' else ()
        binary = Path(run(launcher, 'build', app, *flags).decode().strip())
        generated = app / '.scpp' / mode / 'compiler/generated'
        receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
        assert receipt['format'] == 'scpp-llvm-text-v1' and set(map(str, archives)) <= set(receipt['link_inputs'])
        assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings'))
        assert not any(receipt['adapters'].values())
        dynamic = run('readelf', '-d', binary)
        assert b'[libc.so.6]' in dynamic and b'libc++' not in dynamic and b'libstdc++' not in dynamic
        compare(native, binary)
        print(f'{mode}: {len(SUCCESS)} selected outputs and {len(FAILURE)} checked failures matched native on {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('native_oracle', type=Path)
    parser.add_argument('native_plan', type=Path)
    args = parser.parse_args()
    verify(*(path.resolve() for path in (args.stage, args.work, args.native_oracle, args.native_plan)))
