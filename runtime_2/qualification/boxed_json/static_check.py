"""Qualify named default-null dynamic statics in the installed packed-history SDK."""
import argparse
import json
from pathlib import Path
import shutil

import check

ROOT = check.REPO
FIXTURE = Path(__file__).with_name('static_dynamic')
PROFILES = (('debug', []), ('release', ['--release']))
PACKED = 'private-boxed-packed-history-proof-v1'
EARLIER = 'private-boxed-materialized-proof-v1'
SUCCESS = b'true|4|90:4|true:90|17:90'
PRIOR = b'true|4|90:4|true:90|90:90'
SYMBOL = '@r2.g_Q_8_Registry_member_4_data'


def stage(root, profile):
    check.run(['bash', ROOT/'runtime_2/stage.sh', root])
    check.run(['php8.5', root/'compiler/metadata/publish.php', root/'compiler/generated', '--profile='+profile])
    check.run(['php8.5', root/'publish_text.php'])


def app(path, sources):
    path.mkdir()
    (path/'module.json').write_text(json.dumps({
        'name': 'static_dynamic', 'entry': 'main.phs', 'general_api': True, 'sources': list(sources),
    }))
    for name, source in sources.items():
        (path/name).write_text(source)


def native_build(checkout, archive, project, work):
    generated = work/'native'
    sources = json.loads((project/'module.json').read_text())['sources']
    check.run(['php8.5', checkout/'compiler/main.php', 'program', project, 'main.phs',
               archive.parent/'native-layout/facts.json', generated,
               *[part for name in sources for part in ('php', name)]])
    receipt = json.loads((generated/'manifest.json').read_text())
    program = work/'native-program'
    check.run(['clang++', '-O1', '-std=c++23', '-stdlib=libc++', '-pthread', '-I', checkout/'runtime/generated/public',
               *[generated/unit for unit in receipt['translation_units']], archive, '-o', program])
    return program


def transcript(program, arguments=()):
    result = check.run([program, *arguments], check=False)
    return result.returncode, result.stdout, result.stderr


def verify_outcomes(program, native):
    for arguments, expected in (
        ([], (0, SUCCESS, b'')),
        (['fail'], (1, PRIOR, b'static source failed\n')),
    ):
        assert transcript(program, arguments) == transcript(native, arguments) == expected, arguments


def build(sdk, project, flags):
    result = check.run([sdk/'scpp', 'build', project, *flags])
    return Path(result.stdout.decode().strip())


def verify_storage(directory):
    manifest = json.loads((directory/'llvm-manifest.json').read_text())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls', 'link_inputs'))
    unit = {name: (directory/manifest['sources'][name+'.phs']).read_text()
            for name in ('main', 'model', 'peer')}
    definition = f'{SYMBOL} = hidden global %r2.box.dynamic zeroinitializer'
    declaration = f'{SYMBOL} = external hidden global %r2.box.dynamic'
    assert unit['model'].count(definition) == 1
    assert unit['model'].count(f'call void @boxed.reset(ptr {SYMBOL})') == 1
    assert '@llvm.global_dtors' in unit['model']
    for name in ('main', 'peer'):
        assert unit[name].count(declaration) == 1 and definition not in unit[name]
        assert '@llvm.global_dtors' not in unit[name] and '@boxed.assign' in unit[name]
    return manifest['artifacts']


def verify_retirement(directory, work, sanitize):
    work.mkdir()
    (work/'gen').symlink_to(directory)
    executable = check.rollback.compile_probe(work, work, sanitize, after_globals=True)
    total, outcome = check.rollback.run(executable, 0)
    assert total > 0 and outcome == SUCCESS
    rolled_back = 0
    for ordinal in range(1, total+1):
        _, outcome = check.rollback.run(executable, ordinal)
        assert outcome in (b'true|', PRIOR), (ordinal, outcome)
        rolled_back += outcome == PRIOR
    assert 0 < rolled_back < total
    print(f'{total} denials and normal exit left zero live blocks after static retirement. {rolled_back} denials preserved the published value.', flush=True)


def rejects(sdk, project, diagnostic, flags=()):
    result = check.run([sdk/'scpp', 'build', project, *flags], check=False)
    assert result.returncode == 1 and diagnostic in result.stderr, result


def qualify(checkout, archive, work, sanitize):
    work.mkdir(parents=True)
    author = work/'publishing-sdk'
    stage(author, PACKED)
    sdk = work/'relocated SDK'
    author.rename(sdk)
    earlier = work/'prior-sdk'
    stage(earlier, EARLIER)
    project = work/'app'
    sources = {path.name: path.read_text() for path in sorted(FIXTURE.glob('*.phs'))}
    app(project, sources)
    rejects(earlier, project, b'Unsupported static property type')
    native = native_build(checkout, archive, project, work)
    model = project/'model.phs'
    for mode, flags in PROFILES:
        model.write_text(sources['model.phs'])
        program = build(sdk, project, flags)
        verify_outcomes(program, native)
        generated = project/'.scpp'/mode/'compiler/generated'
        artifacts = verify_storage(generated)
        old_manifest = (generated/'llvm-manifest.json').read_bytes()
        verify_retirement(generated, work/('retirement-'+mode), sanitize)
        model.write_text(sources['model.phs'].replace('$data;', '$other;'))
        rejects(sdk, project, b'Unknown static property: Registry::data', flags)
        assert (generated/'llvm-manifest.json').read_bytes() == old_manifest
        verify_outcomes(program, native)
        model.write_text(sources['model.phs'].replace('$data;', '$data=null;'))
        verify_outcomes(build(sdk, project, flags), native)
        assert verify_storage(generated) == artifacts, mode

    for name, source, diagnostic in (
        ('initialized', 'class Registry { public static dynamic $data=7; }', b'Static dynamic property starts as null'),
        ('global', 'global $data dynamic=null;', b'Unsupported namespace-global storage type'),
        ('qualified', sources['model.phs']+'$r=new Registry(); $r::$data=null;', b'require a named qualifier'),
        ('indexed', sources['model.phs']+'Registry::$data["n"]=7;', b'Private boxed table writes require'),
        ('computed', sources['model.phs']+'Registry::$data->{"n"}+=7;', b'Private boxed table compounds require'),
        ('update', sources['model.phs']+'++Registry::$data->{"n"};', b'Private boxed table updates require'),
    ):
        control = work/name
        app(control, {'main.phs': source+'return 0;'})
        rejects(sdk, control, diagnostic)
    print('Named static dynamic storage matches native in Debug and Release.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('native_checkout', type=Path)
    parser.add_argument('native_archive', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    qualify(args.native_checkout.resolve(), args.native_archive.resolve(), args.work.resolve(), args.sanitize)
