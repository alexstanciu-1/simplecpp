"""Qualify standalone and composed boxed Element lifetime in opt-in v5."""
import argparse
import json
from pathlib import Path
import tempfile

import check
from positional_check import attach
from public_check import app, denies, install_profile, observe, package_at
from removal_check import EARLIER, PROFILE


ROOT = Path(__file__).resolve().parents[3]
FIXTURE = Path(__file__).with_name('element')
PUBLISHED = ROOT/'compiler/tests/compiler_capabilities/standard_collections'
PEER = (FIXTURE/'peer.phs').read_text()
MAIN = (FIXTURE/'main.phs').read_text()
EXPECTED = b'begin|committed|429986'
STANDALONE_EXPECTED = b'begin|0:0:7:9:13'


def native_installed(preview, packages, project, oracle, expected):
    oracle.mkdir()
    for target in ('cpp','llvm'):
        catalog = packages/('sdk-'+target)
        pin = (catalog/'current').read_text().strip()
        stage = oracle/target
        stage.mkdir()
        config = stage/'toolchain.json'
        config.write_text(json.dumps(dict(cxx='clang++-18', flags=['-std=c++23','-stdlib=libc++','-O1'],
                                          cache=str(stage/'cache'), sdk=dict(root=str(catalog), sha256=pin))))
        check.run(['php8.5',preview/'compiler/main.php','build',project,catalog/pin/'native-layout/facts.json',
                   stage/'generated',stage/'bin',config,'--ir-'+target])
        native = check.run([stage/'bin/program'])
        assert (native.stdout,native.stderr) == (expected,b''), native


def paired(sdk, preview, packages, project, oracle, expected, *, record_elements=False):
    native_installed(preview, packages, project, oracle, expected)
    for flags in ([], ['--release']):
        result = check.run([sdk/'scpp','run',project,*flags])
        assert (result.stdout,result.stderr) == (expected,b''), result
    for mode in ('debug','release'):
        gen = project/f'.scpp/{mode}/compiler/generated'
        bundle = json.loads((gen/'llvm-manifest.json').read_text())
        assert not any(bundle[key] for key in ('link_inputs','native_sources','helper_calls','support_sources','bindings')), bundle
        ir = ''.join(path.read_text() for path in gen.glob('llvm-*.ll'))
        assert '@element.boxed.acquire' in ir and '@element.boxed.retire' in ir
        if record_elements:
            assert '@compound.acquire' in ir and '@compound.retire' in ir


def audit(project, work, sanitize):
    probe = work/'audit'
    probe.mkdir()
    (probe/'gen').symlink_to(project/'.scpp/debug/compiler/generated')
    test = check.rollback.compile_probe(probe, probe, sanitize)
    count, output = check.rollback.run(test, 0)
    assert output == EXPECTED
    phases = {b'begin|0:1:1:7:7:true':0, b'begin|1:4:1:7:7:true':0, b'begin|2:4:2:7:7:true':0}
    for ordinal in range(1, count+1):
        _, output = check.rollback.run(test, ordinal)
        if output not in (b'', b'begin|committed|'):
            assert output in phases, (ordinal,output)
            phases[output] += 1
    assert phases[b'begin|0:1:1:7:7:true'] >= 4 and all(phases.values()), phases
    print(f'{count} acquisition denials leave zero live blocks. '
          f'Preserved committed state across {list(phases.values())} vector, buffer and hash failures.', flush=True)


def audit_standalone(project, work, sanitize):
    probe = work/'standalone-audit'
    probe.mkdir()
    (probe/'gen').symlink_to(project/'.scpp/debug/compiler/generated')
    test = check.rollback.compile_probe(probe, probe, sanitize)
    count, output = check.rollback.run(test, 0)
    assert output == STANDALONE_EXPECTED
    failed_vector = b'begin|0:1:1:7:11'
    failed_buffer = b'begin|1:19:1:7:11'
    seen = set()
    for ordinal in range(1, count + 1):
        _, output = check.rollback.run(test, ordinal)
        assert output in (b'', b'begin|', failed_vector, failed_buffer), (ordinal, output)
        seen.add(output)
    assert {failed_vector, failed_buffer} <= seen, seen
    print(f'{count} standalone acquisition denials leave zero live blocks. '
          'Preserved vector contents and the buffer initialized range across growth failures.', flush=True)


def qualify(preview, packages, work, sanitize):
    stage, previous = work/'stage', work/'prior-v4'
    for sdk, profile in ((stage, PROFILE), (previous, EARLIER)):
        check.run(['bash', ROOT/'runtime_2/stage.sh', sdk])
        install_profile(sdk, profile)
    for sdk, pin in (
        (stage, 'e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba'),
        (previous, '6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc'),
    ):
        manifest, _, archive = package_at(sdk/'runtime_2/json')
        assert manifest['publication'] == pin and archive.is_file(), manifest
    sdk = work/'relocated sdk'
    stage.rename(sdk)
    published = app(work, 'unchanged-boxed-records', (PUBLISHED/'boxed_elements_records.phs').read_text(), {})
    paired(sdk, preview, packages, published, work/'published-native', b'caughtrecords', record_elements=True)
    project = app(work, 'element-rollback', MAIN, {})
    attach(project, 'peer.phs', PEER)
    paired(sdk, preview, packages, project, work/'rollback-native', EXPECTED, record_elements=True)
    print('Unchanged boxed record fixture and separate cross-unit trace match native in installed Debug and Release.', flush=True)

    for name, output in (('boxed_elements_buffer', b'buffers'), ('boxed_elements_collections', b'collections')):
        standalone = app(work, name, (PUBLISHED/(name + '.phs')).read_text(), {})
        paired(sdk, preview, packages, standalone, work/(name + '-native'), output)
    direct = app(work, 'standalone-box-denial', '$slots buffer<mixed>;', {})
    denies(previous, direct, b'Buffer element must satisfy Element: mixed')
    vector = app(work, 'standalone-vector-denial', '$items vector<dynamic>=[];', {})
    denies(previous, vector, b'must satisfy implicit Element: dynamic')
    key = app(work, 'boxed-hash-key-denial', '$items hash<int,mixed>=[];', {})
    denies(sdk, key, b'must satisfy HashKey: mixed')
    standalone = app(work, 'standalone-rollback', (FIXTURE/'standalone.phs').read_text(), {})
    paired(sdk, preview, packages, standalone, work/'standalone-native', STANDALONE_EXPECTED)
    audit_standalone(standalone, work, sanitize)
    denies(previous, published, b'Unsupported instance field type: mixed')
    edit = project/'peer.phs'
    edit.write_text(PEER.replace('    public mixed $value;', '    public int $unrelated;\n    public mixed $value;')
                    .replace('return {value:', 'return {unrelated:4,value:'))
    observe(sdk, project, EXPECTED)
    edit.unlink()
    denies(sdk, project, b'peer.phs')
    edit.write_text(PEER)
    observe(sdk, project, EXPECTED)
    fresh = app(work, 'fresh-element-rollback', MAIN, {})
    attach(fresh, 'peer.phs', PEER)
    observe(sdk, fresh, EXPECTED)
    print('Field-layout edit, source deletion, fresh recovery, exact prior pins and boxed key denial verified.', flush=True)
    audit(project, work, sanitize)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('preview_packages', type=Path, help='Directory containing the matching sdk-cpp and sdk-llvm publications')
    parser.add_argument('--work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.preview.resolve(), args.preview_packages.resolve(), args.work.resolve(), args.sanitize)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-element-') as name:
            qualify(args.preview.resolve(), args.preview_packages.resolve(), Path(name), args.sanitize)
