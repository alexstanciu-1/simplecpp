"""Qualify the installed boxed JSON roles through the normal runtime::json grant."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import tempfile

import check
import encode_check


GRANT = {'runtime': {'modules': ['json']}}
USE = 'echo is_success(json_decode("null")) ? "ok" : "bad";'
SCALAR = 'echo json_encode("value");'
MIXED = 'echo is_success(json_decode_mixed("null")) ? "ok" : "bad";'
MISSING = r'''
$args=cli_arguments();
$input string=$args[1];
$value FAMILY="prior";
$finished=false;
try {
    take($value,$error,$ok)=DECODE($input);
    $finished=true;
    if ($ok) echo "loaded";
} finally {
    if (!$finished) echo "rollback:",(string)$value;
}
'''


def app(work, name, source, dependencies=GRANT, *, general=False):
    project = work/name
    project.mkdir()
    (project/'module.json').write_text(json.dumps(dict(name=name, entry='main.phs',
        general_api=general, dependencies=dependencies)))
    (project/'main.phs').write_text(source)
    return project


def observe(sdk, project, expected):
    result = check.run([sdk/'scpp', 'run', project])
    assert (result.stdout, result.stderr) == (expected, b''), result


def denies(sdk, project, expected):
    result = check.run([sdk/'scpp', 'build', project], check=False)
    assert result.returncode and expected in result.stderr and b'Fatal error' not in result.stderr, result


def install_profile(sdk, profile=None):
    command = ['php8.5', sdk/'compiler/metadata/publish.php', sdk/'compiler/generated']
    if profile:
        command.append('--profile='+profile)
    check.run(command)
    check.run(['php8.5', sdk/'publish_text.php'])
    check.run(['php8.5', sdk/'publish_json.php'])


def package_at(root):
    manifest = json.loads((root/'module.json').read_text())
    directory = root/manifest['publication']
    interface = json.loads((directory/'interface.json').read_text())
    [digest] = interface['archives']
    return manifest, interface, directory/(digest+'.a')


def replace_interface(root, mutate):
    manifest, interface, archive = package_at(root)
    mutate(interface)
    contents = json.dumps(interface, indent=4).encode()
    manifest['publication'] = hashlib.sha256(contents).hexdigest()
    new_generation = root/manifest['publication']
    shutil.copytree(archive.parent, new_generation)
    (new_generation/'interface.json').write_bytes(contents)
    (root/'module.json').write_text(json.dumps(manifest))


def protections(package, work, sdk):
    mixed_hidden = app(work, 'mixed-requires-general-api', MIXED)
    denies(sdk, mixed_hidden, b'Unknown function: json_decode_mixed')
    denies(sdk, app(work, 'no-runtime-json', USE, {}), b'Unknown function: json_decode')
    denies(sdk, app(work, 'ordinary-import-no-authority', USE, {'runtime-json': {'path': str(package)}}),
          b'Unknown function: json_decode')
    denies(sdk, app(work, 'private-export-hidden', r'echo json_boxed_dynamic\decode("null");', general=True),
          br'Unknown function: json_boxed_dynamic\decode')
    denies(sdk, app(work, 'private-operations-hidden', '$value dynamic=[]; json_boxed_mark_dynamic($value, true);'),
          b'Unknown function: json_boxed_mark_dynamic')
    denies(sdk, app(work, 'structural-decode-without-companion',
                    'data struct Row { public string $value; } json_decode_as<Row>("{}");', general=True),
          b'Missing installed Runtime 2 JSON structural reader')
    denies(sdk, app(work, 'named-argument', 'json_decode(input:"null");'),
          b'Named arguments require a direct source function')
    denies(sdk, app(work, 'extra-argument', 'json_decode("null", true);'),
          b'Argument count mismatch for function: json_decode')

    manifest_file = package/'module.json'
    original = manifest_file.read_bytes()
    warm = app(work, 'warm-pin', USE)
    observe(sdk, warm, b'ok')
    for publication, expected in [('wrong', b'Invalid library generation'), ('0'*64, b'Stale library interface')]:
        try:
            manifest_file.write_text(json.dumps({**json.loads(original), 'publication': publication}))
            denies(sdk, warm, expected)
        finally:
            manifest_file.write_bytes(original)
        observe(sdk, warm, b'ok')

    for corrupt, expected in [
        (lambda data: data['services'].remove('boxed-table-archive-v1'), b'Missing boxed archive requirement'),
        (lambda data: data['services'].remove('boxed-json-proof'), b'Incompatible Runtime 2 JSON boxed exports'),
        (lambda data: data['functions'][r'json_boxed_dynamic\decode'].update(result='result<mixed>'),
         b'Incompatible Runtime 2 JSON boxed exports'),
        (lambda data: data['functions'].pop(r'json_boxed_dynamic\decode'), b'Incompatible Runtime 2 JSON boxed exports'),
    ]:
        try:
            replace_interface(package, corrupt)
            denies(sdk, warm, expected)
        finally:
            manifest_file.write_bytes(original)
        observe(sdk, warm, b'ok')
    print('Module authority, malformed and stale pins, service and signature denials, and warm recovery pass', flush=True)


def qualify(preview, work, sanitize):
    sdk = work/'staging'
    check.run(['bash', check.REPO/'runtime_2/stage.sh', sdk])
    for name, profile in [('scalar-only', None), ('v3', 'private-boxed-text-v3')]:
        prior = Path(shutil.copytree(sdk, work/name, symlinks=True))
        install_profile(prior, profile)
        observe(prior, app(work, name+'-encoder', SCALAR), b'"value"')
        denies(prior, app(work, name+'-decoder', USE), b'Unknown function: json_decode')

    install_profile(sdk, 'private-boxed-json-proof-v1')
    proof = work/'proof'
    check.run(['php8.5', check.ROOT/'publish.php', sdk, proof])
    observations = work/'detached observations'
    shutil.copytree(proof/'archive', observations)
    shutil.rmtree(proof/'source')
    provider = work/'public-ir'
    shutil.copytree(sdk/'json-build/library-llvm', provider)
    installed = work/'detached SDK'
    sdk.rename(installed)
    shutil.rmtree(installed/'json-build')
    shutil.rmtree(installed/'json')

    package = installed/'runtime_2/json'
    _, interface, archive = package_at(package)
    assert len(interface['functions']) == 12 and not interface['records'], interface
    for family in ('mixed', 'dynamic'):
        encoder = interface['functions'][f'json_boxed_{family}\\encode']
        assert encoder['result'] == 'result<string>' and encoder['abi'] == 'ordinary-v2', encoder
        assert encoder['parameters'] == [dict(name='value', mode='value', type=family)], encoder
        entry = interface['functions'][f'json_boxed_{family}\\decode']
        assert entry['result'] == f'result<{family}>' and entry['abi'] == 'ordinary-v2', entry
        assert entry['parameters'] == [dict(name='input', mode='readonly_reference', type='string')], entry
    observe(installed, app(work, 'scalar-encoder-alongside-boxed', SCALAR), b'"value"')
    observe(installed, app(work, 'php-dynamic-without-general', USE), b'ok')
    observe(installed, app(work, 'general-mixed', MIXED, general=True), b'ok')
    cpp = app(work, 'cpp-general-decode', 'echo is_success(cpp_decode("null")) ? "ok" : "bad";')
    (cpp/'reader.cpp').write_text('result<mixed> cpp_decode(string text) { return json_decode_mixed(text); }')
    manifest = json.loads((cpp/'module.json').read_text())
    (cpp/'module.json').write_text(json.dumps({**manifest, 'sources': ['main.phs', 'reader.cpp']}))
    observe(installed, cpp, b'ok')
    protections(package, work, installed)

    # A complete detached v4 package still cannot be selected by a v3 SDK.
    older = work/'v3'
    outdated = older/'runtime_2/json'
    outdated.rename(older/'runtime_2/json-backup')
    shutil.copytree(package, outdated)
    denies(older, app(work, 'v4-package-on-v3', USE), b'canonical value ABI')

    definition = (check.ROOT/'client.phs').read_text()
    for family, namespace, name in [('mixed', 'json_boxed_probe', 'json_decode_mixed'),
                                     ('dynamic', 'json_dynamic_probe', 'json_decode')]:
        raw = MISSING.replace('FAMILY', family).replace('DECODE', name)
        audit = app(work, f'failure-{family}', raw, general=True)
        actual = check.run([installed/'scpp', 'run', audit, '--', check.OWNED])
        assert (actual.stdout, actual.stderr) == (b'loaded', b''), actual
        check.audit(work, audit, archive, provider, sanitize, family, prior=b'rollback:prior')

        client = definition if family == 'mixed' else definition.replace('mixed', 'dynamic').replace('json_boxed_probe', namespace)
        client = client.replace(f'\\{namespace}\\decode', name)
        deps = {**GRANT, 'boxed-json-proof': {'path': str(observations)}}
        project = app(work, f'public-{family}', client, deps, general=True)
        check.compare(preview, installed/'scpp', project, work, family)
        generated = project/'.scpp/debug/compiler/generated'
        manifest = json.loads((generated/'llvm-manifest.json').read_text())
        assert str(archive) in manifest['link_inputs'], manifest['link_inputs']

    encode_check.qualify(preview, work, installed, archive, provider, sanitize, app, denies)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    parser.add_argument('--work', type=Path)
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.preview.resolve(), args.work.resolve(), args.sanitize)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-public-boxed-json-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)
