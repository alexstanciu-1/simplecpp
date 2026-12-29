"""Publish the existing Customer selection and qualify a detached Simple C++ caller."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys

from compare import compare


HERE = Path(__file__).resolve().parent
EXAMPLE = HERE.parents[2] / 'compiler/examples/json_selector'
RUNTIME_JSON = {'modules': ['json']}
SELECTOR_SKIP = HERE.parents[1] / 'selector/skip.phs'


def run(*command):
    result = subprocess.run(command, capture_output=True, timeout=30)
    assert (result.returncode, result.stderr) == (0, b''), (command, result)
    return result.stdout


def manifest(directory, **fields):
    directory.mkdir()
    (directory / 'module.json').write_text(json.dumps(fields))


def qualified_archive(artifact, export_name='project_customer'):
    publication = json.loads((artifact / 'module.json').read_bytes())['publication']
    interface = (artifact / publication / 'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == publication
    declaration = json.loads(interface)
    name, = declaration['functions']
    export = declaration['functions'][name]
    assert name == export_name and export['abi'] == 'ordinary-v2' and export['result'] == 'result<mixed>', export
    assert export['parameters'] == [{'name': 'input', 'mode': 'readonly_reference', 'type': 'string'}], export
    archives = [artifact / publication / (name + '.a') for name in declaration['archives']]
    for archive in archives:
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem, archive
    return publication, archives


def verify(stage, work, oracle, native_plan):
    work.mkdir()
    model = work / 'model'
    manifest(model, name='customer_model', entry='main.phs', general_api=True,
             sources=['main.phs'], dependencies={'runtime': RUNTIME_JSON})
    shutil.copyfile(EXAMPLE / 'model.phs', model / 'main.phs')
    selector = EXAMPLE / 'selection.phs'
    compiler = stage / 'compiler'
    plan = run('php8.5', HERE / 'plan.php', compiler, compiler / 'metadata/linux-x86_64.json',
               model, selector, 'projected')
    assert plan == native_plan.read_bytes()
    plan_file = work / 'selected-plan.json'
    plan_file.write_bytes(plan)

    provider = work / 'provider'
    manifest(provider, kind='library', name='customer_projection', general_api=True,
             sources=['projection.phs'], dependencies={'runtime': RUNTIME_JSON})
    run(sys.executable, HERE / 'generate.py', plan_file, SELECTOR_SKIP, provider / 'projection.phs')
    launcher = stage / 'scpp'
    built = Path(run(launcher, 'build', provider).decode().strip())
    artifact = work / 'detached projection'
    shutil.copytree(built, artifact)
    shutil.rmtree(provider)
    shutil.rmtree(model)
    assert not list(artifact.rglob('*.phs'))
    publication, archives = qualified_archive(artifact)

    client = work / 'app'
    manifest(client, name='customer_app', entry='main.phs', general_api=True, sources=['main.phs'],
             dependencies={'runtime': RUNTIME_JSON, 'customer_projection': {'path': str(artifact)}})
    shutil.copyfile(HERE / 'consumer.phs', client / 'main.phs')
    for mode in ('debug', 'release'):
        flags = ('--release',) if mode == 'release' else ()
        binary = Path(run(launcher, 'build', client, *flags).decode().strip())
        generated = client / '.scpp' / mode / 'compiler/generated'
        receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
        assert receipt['format'] == 'scpp-llvm-text-v1' and set(map(str, archives)) <= set(receipt['link_inputs'])
        assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings'))
        assert not any(receipt['adapters'].values())
        assert all('projection.phs' not in source for source in receipt['sources'])
        dynamic = run('readelf', '-d', binary)
        assert b'[libc.so.6]' in dynamic and b'libc++' not in dynamic and b'libstdc++' not in dynamic
        compare(oracle, binary)
        print(f'{mode} detached publication {publication}, archive members {[archive.stem for archive in archives]}')

    archive = archives[0]
    contents = archive.read_bytes()
    archive.write_bytes(contents + b'altered')
    bad = subprocess.run([launcher, 'check', client], capture_output=True, timeout=30)
    assert bad.returncode and b'archive' in bad.stderr.lower(), bad
    archive.write_bytes(contents)
    run(launcher, 'check', client)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('native_oracle', type=Path)
    parser.add_argument('native_plan', type=Path)
    args = parser.parse_args()
    verify(*(path.resolve() for path in (args.stage, args.work, args.native_oracle, args.native_plan)))
