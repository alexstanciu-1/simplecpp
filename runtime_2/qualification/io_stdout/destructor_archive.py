"""Qualify scalar destructor output through an ordinary detached archive."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess


PROVIDER = '''
namespace ArchiveDrop;

struct Entry {
    public int $id = 0;
    public string $text = "";
    public function __destruct() { echo "D",$this->id,"|"; }
}

export function close_rows(int $first):int {
    $one Entry;
    $one->id = $first;
    $one->text = "first long heap-owned entry value";
    $two Entry;
    $two->id = 42;
    $two->text = "second long heap-owned entry value";
    $rows hash<?Entry,string> = ["one"=>$one,"absent"=>null,"two"=>$two];
    echo "published|";
    $rows->clear();
    echo "cleared|";
    return 42;
}
'''
CLIENT = r'''
echo "call|";
try {
    $id = cli_argc() > 1 ? 123456 : -7;
    echo ArchiveDrop\close_rows($id),"|";
} finally { echo "finally|"; }
'''
SUCCESS = b'call|published|D-7|D42|cleared|D42|D-7|42|finally|'
LITERAL = b'call|published|D|D|cleared|D|D|42|finally|'


def run(*command, code=0, output=None, error=b'', extra_env=None):
    env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C') | (extra_env or {})
    result = subprocess.run(command, env=env, capture_output=True, timeout=15)
    assert (result.returncode, result.stderr) == (code, error), (command, result)
    if output is not None:
        assert result.stdout == output, (command, result)
    return result.stdout


def project(path, name, source, **metadata):
    path.mkdir()
    (path/'module.json').write_text(json.dumps(dict(name=name, sources=['main.phs'], **metadata)))
    (path/'main.phs').write_text(source)
    return path


def publish(sdk, work, name, source):
    authoring = project(work/(name+'-source'), 'archive_drop', source, kind='library')
    artifact = Path(os.fsdecode(run(sdk/'scpp', 'build', authoring).strip()))
    package = work/(name+'-archive')
    shutil.copytree(artifact, package)
    generation = package/json.loads((package/'module.json').read_text())['publication']
    interface = (generation/'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == generation.name
    metadata = json.loads(interface)
    archives = [generation/(digest + '.a') for digest in metadata['archives']]
    assert archives and all(hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem for archive in archives)
    assert {'archive-stdout-v1', 'nullable-hash-range-discard-v1'} <= set(metadata['services'])
    authoring.rename(work/(name+'-parked'))
    return package, archives[0]


def build(sdk, app, mode, archive=None):
    flags = ('--release',) if mode == 'release' else ()
    executable = Path(os.fsdecode(run(sdk/'scpp', 'build', app, *flags).strip()))
    generated = app/'.scpp'/mode/'compiler'/'generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    if archive is not None:
        assert str(archive) in manifest['link_inputs'], manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp')), manifest
    libraries = run('readelf', '-d', executable)
    assert b'[libc.so.6]' in libraries and b'libc++' not in libraries and b'libstdc++' not in libraries
    return executable


def verify(sdk, work, prior, with_io):
    package, archive = publish(sdk, work, 'current', PROVIDER)
    symbols = run('nm', '-u', archive)
    assert b'U r2.stdout.word\n' in symbols and b'U r2.stdout.bytes\n' in symbols
    deps = {'archive_drop': {'path': str(package)}}
    plain = project(work/'plain', 'plain_client', CLIENT, dependencies=deps)
    for mode in ('debug', 'release'):
        run(build(sdk, plain, mode, archive), output=SUCCESS)
    print('detached archive', archive.parent.name, archive.stem, flush=True)

    if prior:
        old_source = PROVIDER.replace('"D",$this->id,"|"', '"D|"')
        old_package, old_archive = publish(prior, work, 'prior', old_source)
        old = project(work/'prior', 'prior_client', CLIENT, dependencies={'archive_drop': {'path': str(old_package)}})
        for mode in ('debug', 'release'):
            run(build(sdk, old, mode, old_archive), output=LITERAL)
        print('prior archive', old_archive.parent.name, old_archive.stem, flush=True)

    if with_io:
        io = {'runtime': {'modules': ['io']}}
        buffered = project(work/'buffered', 'buffered_client', CLIENT, dependencies=deps | io)
        source = PROVIDER.replace('namespace ArchiveDrop;', '').replace('export function ', 'function ')
        direct = project(work/'direct', 'direct_client', source + CLIENT.replace('ArchiveDrop\\', ''), dependencies=io)
        ordinary_source = 'try { echo 123456; } finally { echo "finally|"; }'
        ordinary = project(work/'ordinary', 'ordinary_client', ordinary_source, dependencies=io)
        hook = work/'short-word.so'
        run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
            Path(__file__).with_name('ordering_interpose.c'), '-o', hook)
        fault = {'LD_PRELOAD': str(hook), 'SCPP_SHORT_DESTRUCTOR_WORD': '1'}
        for mode in ('debug', 'release'):
            for app, provider in ((buffered, archive), (direct, None)):
                executable = build(sdk, app, mode, provider)
                run(executable, output=SUCCESS)
                run(executable, 'deny', code=1, output=b'call|published|D12', extra_env=fault)
            executable = build(sdk, ordinary, mode)
            run(executable, code=1, output=b'12finally|', error=b'echo: stdout write failed\n', extra_env=fault)
        print('buffered short writes preserve destructor and ordinary failure boundaries', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--prior', type=Path, help='older SDK using the same value ABI')
    parser.add_argument('--with-io', action='store_true', help='also test an SDK with the io module already published')
    args = parser.parse_args()
    args.work.mkdir()
    verify(args.sdk.resolve(), args.work.resolve(), args.prior.resolve() if args.prior else None, args.with_io)
