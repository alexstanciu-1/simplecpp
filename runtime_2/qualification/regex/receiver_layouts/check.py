"""Qualify nullable, polymorphic, and weak regex captures and a detached ordinary wrapper."""

import importlib.util
import json
from pathlib import Path
import shutil
import sys

HERE = Path(__file__).parent
spec = importlib.util.spec_from_file_location('regex_general_table_check', HERE.parent / 'general_callback_table/check.py')
general = importlib.util.module_from_spec(spec)
spec.loader.exec_module(general)
single = general.boxed_match
check = single.check
LIBRARY = 'user-regex-wrapper'


def application(work, name, source):
    directory = work / name
    directory.mkdir()
    (directory / 'module.json').write_bytes((HERE / 'module.json').read_bytes())
    (directory / 'main.phs').write_bytes((HERE / source).read_bytes())
    return directory


def provider(work, name, source):
    directory = application(work, name, source)
    metadata = {'name': LIBRARY, 'kind': 'library', 'general_api': True, 'sources': ['main.phs'],
                'dependencies': {'runtime': {'modules': ['regex']}}}
    (directory / 'module.json').write_text(json.dumps(metadata))
    return directory


def client(work, name, package):
    directory = application(work, name, 'consumer.phs')
    manifest = directory / 'module.json'
    metadata = json.loads(manifest.read_bytes())
    metadata['dependencies'][LIBRARY] = {'path': 'package'}
    manifest.write_text(json.dumps(metadata))
    shutil.copytree(package, directory / 'package')
    return directory


def archive_metadata(package):
    stamp = json.loads((package / 'module.json').read_bytes())
    directory = package / stamp['publication']
    interface = json.loads((directory / 'interface.json').read_bytes())
    assert list(interface['functions']) == ['Demo\\rewrite'] and not interface['records'], interface
    function = interface['functions']['Demo\\rewrite']
    assert function['result'] == 'result_or_false<string>' and function['abi'] == 'ordinary-v2', function
    assert function['parameters'] == [
        {'name': 'subject', 'mode': 'readonly_reference', 'type': 'string'},
        {'name': 'enabled', 'mode': 'value', 'type': 'bool'},
        {'name': 'count', 'mode': 'reference', 'type': 'int64'},
    ], function
    return function['symbol'], interface, check.verified_archives(package, stamp['publication'])


def installed_archive(stage, library, work, profile, expected):
    options = ['--release'] if profile == 'release' else []
    published = check.invoke(stage / 'scpp', 'build', library, *options)
    assert published.returncode == 0 and not published.stderr, published
    project = client(work, 'archive_' + stage.name + '_' + profile, Path(published.stdout.decode().strip()))
    symbol, interface, archives = archive_metadata(project / 'package')
    built = check.invoke(stage / 'scpp', 'build', project, *options)
    assert built.returncode == 0 and not built.stderr, built
    generated = project / '.scpp' / profile / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    links = set(map(Path, manifest['link_inputs']))
    assert archives <= links, links
    _, pin, metadata = single.package(stage)
    assert interface['requires']['runtime-regex'] == pin, interface
    dependencies = links - archives
    check.check_archives(stage, pin, dependencies)
    dependency_digests = {path.stem for path in dependencies}
    published_digests = {path.stem for path in archives}
    assert dependency_digests <= published_digests and len(published_digests - dependency_digests) == 1
    caller_ir = '\n'.join((generated / name).read_text() for name in manifest['sources'].values())
    assert '@' + symbol + '(' in caller_ir and '%Q_lambda_' not in caller_ir
    assert '@' + metadata['functions']['regex\\callback_scalar']['symbol'] + '(' not in caller_ir
    result = check.invoke(Path(built.stdout.decode().strip()))
    assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result


def native_archive(preview, project, generation, package, toolchain):
    return check.invoke('php8.5', preview / 'compiler/main.php', 'build', project,
                        preview / 'build/clang/native-layout/facts.json', generation, package, toolchain, '--ir-cpp')


def verify(preview, stock, boxed, work):
    work.mkdir(parents=True)
    regex = general.preview_regex(preview, work)
    for name in ('nullable', 'polymorphic', 'weak'):
        project = application(work, name, name + '.phs')
        reference = general.native_program(preview, project, work, regex)
        assert reference.returncode == 0 and reference.stdout and not reference.stderr, reference
        if name == 'weak':
            assert reference.stdout == b'live:a|drop|expired:b|drop|expired:ab|prior|drop|', reference
        for stage in (stock, boxed):
            _, pin, metadata = single.package(stage)
            export = metadata['functions']['regex\\callback_scalar']['symbol']
            for profile in ('debug', 'release'):
                single.build_boxed(stage, project, profile, pin, [export], reference.stdout)

    toolchain = work / 'preview_toolchain.json'
    toolchain.write_text(json.dumps({'cxx': 'clang++-18', 'runtime_provider': 'native-reference',
                                    'flags': ['-std=c++23', '-stdlib=libc++', '-O1', '-I',
                                              str(preview / 'runtime/generated/public')]}))
    library = provider(work, 'library', 'archive.phs')
    reference_package = work / 'reference_package'
    published = native_archive(preview, library, work / 'reference_generated', reference_package, toolchain)
    assert published.returncode == 0, published
    project = client(work, 'native_client', reference_package)
    archive_metadata(project / 'package')
    reference = general.native_program(preview, project, work, regex)
    assert (reference.returncode, reference.stdout, reference.stderr) == (
        0, b'drop|1a2b:2\n-a-b:2\ndrop|throw:-a-b:2', b'',
    ), reference
    for stage in (stock, boxed):
        for profile in ('debug', 'release'):
            installed_archive(stage, library, work, profile, reference.stdout)

    forbidden = provider(work, 'forbidden_export', 'disallowed_export.phs')
    denied_native = native_archive(preview, forbidden, work / 'forbidden_generated', work / 'forbidden_package', toolchain)
    denied_installed = check.invoke(stock / 'scpp', 'build', forbidden)
    for denied in (denied_native, denied_installed):
        assert denied.returncode == 1 and b'Unsupported export: sample\\callback' in denied.stderr, denied


if __name__ == '__main__':
    verify(*(Path(argument).resolve() for argument in sys.argv[1:]))
    print('Nullable, polymorphic, and weak regex captures and the detached ordinary wrapper match native')
