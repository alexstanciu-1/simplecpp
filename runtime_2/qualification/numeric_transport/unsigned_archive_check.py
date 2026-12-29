"""Verify the ordinary archive boundary around unsigned Result storage."""

import argparse
import json
from pathlib import Path
import shutil

from check import build, make_project, run


HERE = Path(__file__).parent
PROVIDER = '''
export function observe_unsigned(int $mode): int {
    $error = new Exception("stored error");
    $byte_result = checked_byte(255);
    $word_result = checked_word(4294967295, $error);
    if ($mode > 1) { return (int)checked_word(4294967296, $error); }
    return (int)$byte_result + (int)$word_result;
}
'''
CONSUMER = '''
$previous = 19;
try { $previous = observe_unsigned(cli_argc()); }
finally { echo "|", $previous; }
'''
CASES = (((), (0, b'BW|4294967550', b'')), (('arg',), (1, b'BWW|19', b'integer_cast_out_of_range\n')))
LEGACY_PROVIDER = '''
export function ordinary_number(int $value): result_or_false<int> {
    if ($value < 0) { return false_sentinel; }
    return $value;
}
'''
LEGACY_CONSUMER = '''
$value = 19;
if (take($value) = ordinary_number(-1)) { return 7; }
echo $value;
if (!(take($value) = ordinary_number(0))) { return 8; }
echo "|", $value;
'''


def manifest(project, fields):
    path = project / 'module.json'
    path.write_text(json.dumps(json.loads(path.read_text()) | fields))


def library(work, name, source, modules, producer=None):
    project = make_project(work, name, source, modules)
    sources = ['main.phs']
    if producer is not None:
        (project / producer.name).write_text(producer.read_text())
        sources.append(producer.name)
    manifest(project, {'kind': 'library', 'sources': sources})
    return project


def consumer(work, label, name, package, source):
    project = make_project(work, label, source, [])
    manifest(project, {'dependencies': {name: {'path': str(package)}}})
    return project


def observe(executable):
    for args, expected in CASES:
        result = run(executable, *args)
        assert (result.returncode, result.stdout, result.stderr) == expected, result


def checked(result):
    assert result.returncode == 0 and not result.stderr, result
    return result.stdout.decode().strip()


def qualify(current, prior, preview, work):
    work.mkdir()
    target = Path('compiler/metadata/linux-x86_64.json')
    assert (current / target).read_bytes() == (prior / target).read_bytes()
    launcher, old = current / 'scpp', prior / 'scpp'
    config = work / 'preview.json'
    config.write_text(json.dumps({'cxx': 'clang++-18', 'runtime_provider': 'native-reference',
                                  'flags': ['-std=c++23', '-stdlib=libc++', '-I', str(preview / 'runtime/generated/public')]}))
    facts = preview / 'build/clang/native-layout/facts.json'

    def native_build(project, label):
        scope = work / label
        return run('php8.5', preview / 'compiler/main.php', 'build', project, facts, scope / 'gen', scope / 'bin', config, '--ir-cpp')

    for label, identity in (('checked', 'result'), ('falseable', 'result_or_false')):
        for width, modules in (('byte', []), ('uint32', ['numeric'])):
            name = f'{label}_{width}'
            source = f'export function {name}(int $x): {identity}<{width}> {{ return ({width})$x; }}'
            project = library(work, name, source, modules)
            diagnostic = f'Unsupported export: {name}'.encode()
            for result in (native_build(project, f'preview-{name}'), run(launcher, 'build', project),
                           run(launcher, 'build', '--release', project)):
                assert result.returncode == 1 and diagnostic in result.stderr, result

    name = 'unsigned-library'
    author = library(work, name, PROVIDER, ['numeric'], HERE / 'unsigned_result_producer.phs')
    checked(native_build(author, 'preview-provider'))
    package = Path(checked(run(launcher, 'build', author)))
    detached = Path(shutil.copytree(package, work / 'detached'))
    author.rename(work / 'parked-unsigned-library')
    publication = json.loads((detached / 'module.json').read_text())['publication']
    generation = detached / publication
    interface = json.loads((generation / 'interface.json').read_text())
    assert {'authored-result-uint8', 'authored-result-uint32'} <= set(interface['services']), interface
    assert interface['functions']['observe_unsigned']['result'] == 'int64', interface

    native_client = consumer(work, 'preview-client', name, work / 'preview-provider/bin', CONSUMER)
    checked(native_build(native_client, 'preview-app'))
    observe(work / 'preview-app/bin/program')
    client = consumer(work, 'installed-client', name, detached, CONSUMER)
    for mode in ('debug', 'release'):
        observe(build(launcher, client, mode))
        generated = client / '.scpp' / mode / 'compiler' / 'generated'
        bundle = json.loads((generated / 'llvm-manifest.json').read_text())
        assert all(str(generation / (digest + '.a')) in bundle['link_inputs'] for digest in interface['archives']), bundle
    missing = run(old, 'check', client)
    assert missing.returncode == 1 and b'Unavailable in runtime_2: authored-result-uint32 in library unsigned-library' in missing.stderr, missing

    legacy = library(work, 'legacy-library', LEGACY_PROVIDER, [])
    old_package = Path(checked(run(old, 'build', legacy)))
    old_detached = Path(shutil.copytree(old_package, work / 'legacy-detached'))
    legacy.rename(work / 'parked-legacy-library')
    legacy_client = consumer(work, 'legacy-client', 'legacy-library', old_detached, LEGACY_CONSUMER)
    for mode in ('debug', 'release'):
        result = run(build(launcher, legacy_client, mode))
        assert (result.returncode, result.stdout, result.stderr) == (0, b'19|0', b''), result
    print('Unsigned Result export denials, internal archive services, and prior pin verified', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('current', type=Path)
    parser.add_argument('prior', type=Path, help='Installed SDK before the local unsigned Result support')
    parser.add_argument('preview', type=Path, help='Native checkout with its qualified native layout and runtime archive')
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    qualify(args.current.resolve(), args.prior.resolve(), args.preview.resolve(), args.work.resolve())
