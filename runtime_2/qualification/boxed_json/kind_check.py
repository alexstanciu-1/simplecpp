"""Qualify native-compatible kind predicates in the opt-in v5 installation."""
import argparse
import json
from pathlib import Path
import shutil
import tempfile

import check
from public_check import app, denies, install_profile, package_at
from removal_check import EARLIER, JSON, PROFILE, fault_program, native_program


ROOT = Path(__file__).resolve().parents[3]
FIXTURE = Path(__file__).with_name('kinds')


def qualify(preview, work, sanitize):
    stage, earlier = work/'stage', work/'prior-v4'
    for sdk, profile in ((stage, PROFILE), (earlier, EARLIER)):
        check.run(['bash', ROOT/'runtime_2/stage.sh', sdk])
        install_profile(sdk, profile)
    for sdk, pin in (
        (stage, 'e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba'),
        (earlier, '6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc'),
    ):
        manifest, _, archive = package_at(sdk/'runtime_2/json')
        assert manifest['publication'] == pin and archive.is_file(), manifest
    sdk = work/'relocated sdk'
    stage.rename(sdk)
    for source in ('json-build', 'json'):
        shutil.rmtree(sdk/source)

    project = app(work, 'boxed-kind-client', (FIXTURE/'main.phs').read_text(), JSON, general=True)
    for name in ('peer.cpp', 'peer.js'):
        shutil.copyfile(FIXTURE/name, project/name)
    manifest = project/'module.json'
    data = json.loads(manifest.read_text())
    data['sources'] = ['main.phs', 'peer.cpp', 'peer.js']
    manifest.write_text(json.dumps(data))
    oracle = native_program(preview, project, work)
    kinds = b'100000|010000|001000|000100|000010|000001|'*2
    expected = [
        (0, kinds + b'replace|true|true|true|true|true|replace|true|true|true|true|true|true|true|'
                    b'scalar|false|scalar|true|result|true|mixed-result|true|dynamic-result|true|'
                    b'true|true|true|text-result|true|true|true|true|true', b''),
        (1, b'prior|true', b'carrier_no_value\n'),
        (1, b'result|prior|true', b'carrier_no_value\n'),
        (1, b'mixed-result|prior|true', b'carrier_no_value\n'),
    ]
    for count, triple in enumerate(expected):
        args = ['x']*count
        native = check.run([oracle,*args], check=False)
        assert (native.returncode,native.stdout,native.stderr) == triple, native
        for options in ([], ['--release']):
            result = check.run([sdk/'scpp','run',project,*options,'--',*args], check=False)
            assert (result.returncode,result.stdout,result.stderr) == triple, (count,options,result)
    archive = package_at(sdk/'runtime_2/json')[2]
    for mode in ('debug', 'release'):
        bundle = json.loads((project/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert bundle['link_inputs'] == [str(archive)], bundle
        assert not any(bundle[key] for key in ('native_sources','helper_calls','support_sources','bindings')), bundle
    print('All six predicates and four status traces match native preview in installed Debug and Release.', flush=True)

    for name, body, diagnostic in (
        ('direct-nullable', '$value ?int=null; echo is_null($value);', b'is_null requires a type with a PHP kind; received nullable<int64>'),
        ('direct-result', 'function payload(): result<int> { return 0; } echo is_int(payload());',
         b'is_int requires a type with a PHP kind; received result<int64>'),
    ):
        denied = app(work, name, body, {}, general=True)
        denies(sdk, denied, diagnostic)
        native = check.run(['php8.5', preview/'compiler/main.php', 'project', denied,
                            preview/'build/clang/native-layout/facts.json', work/(name+'-native'),
                            '--native-reference', '--ir-cpp'], check=False)
        assert native.returncode == 1 and diagnostic in native.stderr, native

    for suffix in ('cpp', 'js'):
        denied = app(work, 'dynamic-general-'+suffix, '', {}, general=True)
        (denied/'main.phs').unlink()
        decl = 'dynamic value=null;' if suffix == 'cpp' else 'let value:dynamic=null;'
        (denied/f'main.{suffix}').write_text(decl+' return (int)is_null(value);')
        manifest = denied/'module.json'
        data = json.loads(manifest.read_text())
        data['entry'] = 'main.'+suffix
        manifest.write_text(json.dumps(data))
        denies(sdk, denied, b'Unsupported first argument type for is_null')

    older = app(work, 'earlier-no-activation', '$value mixed=null; echo is_null($value);', {})
    denies(earlier, older, b'Unknown function: is_null')
    baseline_body = r'''
$value mixed="a heap-backed boxed value to observe";
$row mixed=[];
$row["boxed"]=$value;
'''
    baseline = fault_program(sdk, work, 'kind-baseline', baseline_body+'echo "ok";', {}, b'ok', sanitize)
    observed = fault_program(sdk, work, 'kind-observed', baseline_body
                             +'if (is_string($value) && is_array($row) && is_string($row["boxed"])) echo "ok";',
                             {}, b'ok', sanitize)
    count, output = check.rollback.run(observed, 0)
    assert (count,output) == check.rollback.run(baseline, 0) and count > 0
    for ordinal in range(1, count+1):
        check.rollback.run(observed, ordinal)
    print(f'Observed tags add zero allocations. All {count} injected denials leave zero live blocks. v4 and v5 pins match.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('--work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.preview.resolve(), args.work.resolve(), args.sanitize)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-kind-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)
