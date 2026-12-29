"""Exercise the installed manifest generator and the detached typed Customer encoder."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess

from check import EXAMPLE, HERE, RUNTIME_JSON, manifest, run


ENCODE_CASES = (
    ('{"Id":0,"Orders":[99],"Codes":[],"Towns":[],"Address":{"City":{"Population":9,"Name":"Paris"}}}',
     b'{"Id":0,"Address":{"City":{"Name":"Paris"}},"Active":false,"Codes":[],"Towns":[]}'),
    ('{"Towns":[{"Population":1,"Name":"Oslo"},{"Name":"Montréal"}],"Codes":[4,0,-9],"Active":true,"Id":-1}',
     b'{"Id":-1,"Address":{"City":{"Name":""}},"Active":true,"Codes":[4,0,-9],"Towns":[{"Name":"Oslo"},{"Name":"Montr\xc3\xa9al"}]}'),
    ('{"Address":{"City":{"Name":"A\\u0000B"}},"Towns":[{}, {"Name":"heap-backed string beyond inline space"}],"Id":7}',
     b'{"Id":7,"Address":{"City":{"Name":"A\\u0000B"}},"Active":false,"Codes":[],"Towns":[{"Name":""},{"Name":"heap-backed string beyond inline space"}]}'),
)


def archive_state(artifact):
    receipt = (artifact / 'module.json').read_bytes()
    selected = artifact / json.loads(receipt)['publication']
    files = {str(path.relative_to(artifact)): hashlib.sha256(path.read_bytes()).hexdigest()
             for path in selected.iterdir() if path.is_file()}
    return receipt, files


def consumer(work, artifact):
    app = work / 'consumer'
    manifest(app, name='customer_manifest_consumer', entry='main.phs', general_api=True,
             sources=['main.phs'], dependencies={'runtime': RUNTIME_JSON, 'customer_manifest': {'path': str(artifact)}})
    (app / 'main.phs').write_text('''$argv = cli_arguments();
$input string = $argv[2];
if ($argv[1] === "encode") {
    $result = fixture_encode_customer($input);
    if (!is_success($result)) { echo $result->error()->get_message(); return 2; }
    $encoded string = $result;
    echo $encoded;
} else {
    $projected mixed = project_customer($input);
    echo json_encode($projected);
}
''')
    return app


def observe(launcher, work, artifact, oracle):
    assert not list(artifact.rglob('*.phs'))
    pin = json.loads((artifact / 'module.json').read_bytes())['publication']
    interface = json.loads((artifact / pin / 'interface.json').read_bytes())
    assert interface['functions']['fixture_encode_customer']['result'] == 'result<string>'
    assert interface['functions']['fixture_encode_customer']['abi'] == 'ordinary-v2'
    paths = {str(artifact / pin / (digest + '.a')) for digest in interface['archives']}

    app = consumer(work, artifact)
    for mode in ('debug', 'release'):
        flags = ('--release',) if mode == 'release' else ()
        binary = Path(run(launcher, 'build', app, *flags).decode().strip())
        generated = app / '.scpp' / mode / 'compiler/generated'
        receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
        assert receipt['format'] == 'scpp-llvm-text-v1' and paths <= set(receipt['link_inputs'])
        assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(receipt['adapters'].values())
        shared = run('readelf', '-d', binary)
        assert b'[libc.so.6]' in shared and b'libc++' not in shared and b'libstdc++' not in shared
        for wire, expected in ENCODE_CASES:
            assert run(oracle, 'encode', wire) == expected
            assert run(binary, 'encode', wire) == expected
        assert run(binary, 'decode', '{"Id":7,"Orders":[],"Codes":[]}') == b'{"Id":7,"Codes":[]}'
        print(f'{mode} matches native encode from detached {pin}, primary archive {interface["archives"][0]}')
    return pin


def stock(stage, work, oracle, native_plan):
    work.mkdir()
    provider = work / 'provider'
    manifest(provider, name='customer_manifest', kind='library', general_api=True,
             sources=['decode.phs', 'encode.phs', 'model.phs'], dependencies={'runtime': RUNTIME_JSON})
    launcher = stage / 'scpp'
    model = work / 'model'
    manifest(model, name='customer_model', entry='main.phs', general_api=True,
             sources=['main.phs'], dependencies={'runtime': RUNTIME_JSON})
    source = (EXAMPLE / 'model.phs').read_bytes()
    (model / 'main.phs').write_bytes(source)
    compiler = stage / 'compiler'
    plan = run('php8.5', HERE / 'plan.php', compiler, compiler / 'metadata/linux-x86_64.json',
               model, EXAMPLE / 'selection.phs', 'projected')
    assert plan == native_plan.read_bytes()
    plan_file = work / 'plan.json'
    plan_file.write_bytes(plan)
    run('python3', HERE / 'generate.py', plan_file, HERE / 'skip.phs', provider / 'decode.phs')
    encoder = provider / 'encode.phs'
    run('python3', HERE / 'generate_encode.py', plan_file, encoder)
    entry = b'return 0;\n'
    assert source.endswith(entry)
    (provider / 'model.phs').write_bytes(source[:-len(entry)])
    archive = Path(run(launcher, 'build', provider).decode().strip())
    artifact = work / 'detached'
    shutil.copytree(archive, artifact)

    encoded_source = encoder.read_text()
    encoder.write_text(encoded_source.replace('function encode_selected_customer_fixture(',
                                              'export function encode_selected_customer_fixture(', 1))
    denied = subprocess.run([launcher, 'check', provider], capture_output=True, timeout=30)
    assert denied.returncode and b'Unsupported export parameter: encode_selected_customer_fixture' in denied.stderr, denied
    shutil.rmtree(provider)
    shutil.rmtree(model)
    observe(launcher, work, artifact, oracle)


def verify(stage, work, oracle, native_plan):
    work.mkdir()
    provider = work / 'provider'
    generator = {
        'executable': 'customer-selector-qualification', 'output_dir': 'generated',
        'inputs': ['sdk.json', 'selection.phs', 'model/*.phs', 'model/module.json', 'tools/*'],
        'outputs': ['decode.phs', 'encode.phs', 'model.phs', 'plan.json'],
    }
    manifest(provider, name='customer_manifest', kind='library', general_api=True, sources=[],
             generator=generator, dependencies={'runtime': RUNTIME_JSON})
    model = provider / 'model'
    manifest(model, name='customer_model', entry='main.phs', general_api=True,
             sources=['main.phs'], dependencies={'runtime': RUNTIME_JSON})
    shutil.copyfile(EXAMPLE / 'model.phs', model / 'main.phs')
    selector = provider / 'selection.phs'
    original = (EXAMPLE / 'selection.phs').read_bytes()
    selector.write_bytes(original)
    tools = provider / 'tools'
    tools.mkdir()
    for name in ('generate.py', 'generate_encode.py', 'plan.php', 'skip.phs'):
        shutil.copyfile(HERE / name, tools / name)
    executable = work / 'generator'
    shutil.copyfile(HERE / 'generate_library.py', executable)
    executable.chmod(0o755)
    compiler = stage / 'compiler'
    inputs = ('metadata/linux-x86_64.json', 'generated/fundamentals.json', '04_analyze/prepare/selector.php')
    sdk = {'compiler': str(compiler), 'files': {path: hashlib.sha256((compiler / path).read_bytes()).hexdigest() for path in inputs}}
    (provider / 'sdk.json').write_text(json.dumps(sdk))
    env = dict(os.environ, SCPP_SOURCE_GENERATORS=json.dumps({generator['executable']: str(executable)}))
    launcher = stage / 'scpp'

    def build():
        return subprocess.run([launcher, 'build', provider], capture_output=True, timeout=30, env=env)

    def publish():
        result = build()
        assert (result.returncode, result.stderr) == (0, b''), result
        return Path(result.stdout.decode().strip())

    archive = publish()
    generated = provider / 'generated'
    initial_generation = generated.resolve()
    initial_plan = (generated / 'plan.json').read_bytes()
    assert initial_plan == native_plan.read_bytes()
    initial = archive_state(archive)
    assert publish() == archive and generated.resolve() == initial_generation and archive_state(archive) == initial

    selector.write_text('return Customer::{Id,Codes};\n')
    assert publish() == archive
    updated_generation = generated.resolve()
    updated_plan = json.loads((generated / 'plan.json').read_bytes())
    updated = archive_state(archive)
    assert list(updated_plan[0]['children']) == ['Id', 'Codes'] and updated != initial
    assert updated_generation != initial_generation
    edited = work / 'edited publication'
    shutil.copytree(archive, edited)

    selector.write_text('return Customer::{Id,Missing};\n')
    denied = build()
    assert denied.returncode and b'No selectable public field Missing on Customer' in denied.stderr, denied
    assert generated.resolve() == updated_generation and archive_state(archive) == updated

    selector.write_bytes(original)
    assert publish() == archive and (generated / 'plan.json').read_bytes() == initial_plan
    assert archive_state(archive) == initial
    artifact = work / 'restored publication'
    shutil.copytree(archive, artifact)
    shutil.rmtree(provider)
    pin = observe(launcher, work, artifact, oracle)
    assert pin != json.loads((edited / 'module.json').read_bytes())['publication']

    edited_work = work / 'edited'
    edited_work.mkdir()
    edited_app = consumer(edited_work, edited)
    binary = Path(run(launcher, 'build', edited_app).decode().strip())
    assert run(binary, 'encode', ENCODE_CASES[0][0]) == b'{"Id":0,"Codes":[]}'
    print('Unchanged reuse, selector edit, rejected edit, and exact artifact restoration passed.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('native_oracle', type=Path)
    parser.add_argument('native_plan', type=Path)
    parser.add_argument('--manifest-generator', action='store_true', help='exercise the library generator admission experiment')
    args = parser.parse_args()
    check = verify if args.manifest_generator else stock
    check(*(path.resolve() for path in (args.stage, args.work, args.native_oracle, args.native_plan)))
