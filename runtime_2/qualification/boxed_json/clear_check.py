"""Qualify installed boxed clear through all three preview source flavors."""
import argparse
import json
from pathlib import Path
import shutil
import tempfile

import check
from positional_check import attach
from public_check import app, denies, install_profile, observe, package_at
from removal_check import EARLIER, JSON, PROFILE, native_program


ROOT = Path(__file__).resolve().parents[3]
FIXTURE = Path(__file__).with_name('clear')
STATE = (
    b'|[]|2|late,early,|owned value that remains in the previous mixed table|[8]|z:1|0|true|'
    b'later:12,first:4,|{"later":12,"first":4}|[]|[]|[1,"old array text retained by the copy"]|'
    b'[11]|{}|{"0":4}|true\n'
)


def probe(sdk, work, name, source, expected, sanitize, flavor):
    project = app(work, name, source, {})
    if flavor:
        filename = 'peer.'+flavor
        attach(project, filename, (FIXTURE/filename).read_text())
    observe(sdk, project, expected)
    audit = work/('audit-'+name)
    audit.mkdir()
    (audit/'gen').symlink_to(project/'.scpp/debug/compiler/generated')
    return check.rollback.compile_probe(audit, audit, sanitize)


def audit_allocations(sdk, work, sanitize):
    mixed = r'''
$value mixed=[];
$value["a heap-backed key used in the previous table"]="a heap-backed value to retain in the copy";
$value[1]=7;
$copy=$value;
$ok=false;
echo "begin|";
try { CLEAR $ok=true; }
finally { if (!$ok) echo count($copy),count($value),"|",(int)$copy[1]; }
echo count($copy),count($value);
'''
    dynamic = r'''
$value dynamic=[];
$value["a heap-backed key used in the table"]="a heap-backed value to release through the shared table";
$alias=$value;
'''
    baseline = probe(sdk, work, 'dynamic-baseline', dynamic+'echo count($value);', b'1', sanitize, None)
    baseline_count, _ = check.rollback.run(baseline, 0)
    assert baseline_count > 0
    for flavor in ('cpp', 'js'):
        cleared = mixed.replace('CLEAR', 'clear_mixed_'+flavor+'($copy);')
        detach = probe(sdk, work, 'detach-'+flavor, cleared, b'begin|02', sanitize, flavor)
        count, _ = check.rollback.run(detach, 0)
        for ordinal in range(1, count+1):
            _, output = check.rollback.run(detach, ordinal)
            assert output == (b'begin|22|7' if ordinal == count else b''), (flavor, ordinal, output)
        shared = dynamic+'clear_dynamic_'+flavor+'($alias);echo count($value);'
        reuse = probe(sdk, work, 'shared-'+flavor, shared, b'0', sanitize, flavor)
        assert check.rollback.run(reuse, 0) == (baseline_count, b'0')
        for ordinal in range(1, baseline_count+1):
            check.rollback.run(reuse, ordinal)
        print(f'{flavor}: {count} mixed and {baseline_count} dynamic acquisition denials leave zero live blocks. '
              'The failed mixed detach preserves both values. Dynamic clear adds zero allocations.', flush=True)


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

    project = app(work, 'boxed-clear-client', (FIXTURE/'main.phs').read_text(), JSON, general=True)
    for name in ('peer.cpp','peer.js'):
        attach(project, name, (FIXTURE/name).read_text())
    oracle = native_program(preview, project, work)
    success = (0, b''.join(str(flavor).encode()+STATE for flavor in range(3)), b'')
    failure = (1, b'guard|true|9', b'boxed_expected_container\n')
    for count, expected in enumerate([success]+[failure]*6):
        args = ['x']*count
        native = check.run([oracle,*args], check=False)
        assert (native.returncode,native.stdout,native.stderr) == expected, native
        for options in ([], ['--release']):
            result = check.run([sdk/'scpp','run',project,*options,'--',*args], check=False)
            assert (result.returncode,result.stdout,result.stderr) == expected, (count,options,result)
    archive = package_at(sdk/'runtime_2/json')[2]
    for mode in ('debug', 'release'):
        bundle = json.loads((project/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert bundle['link_inputs'] == [str(archive)], bundle
        assert not any(bundle[key] for key in ('native_sources','helper_calls','support_sources','bindings')), bundle
    print('Seven native traces match detached installed Debug and Release.', flush=True)

    for flavor in ('cpp','js'):
        denied = app(work, 'prior-denial-'+flavor, '$value mixed=[]; clear_mixed_'+flavor+'($value);', {})
        filename = 'peer.'+flavor
        attach(denied, filename, (FIXTURE/filename).read_text())
        denies(earlier, denied, b'unknown method clear on mixed')
    previous = app(work, 'prior-php', '$value dynamic=[]; $value[0]=1; $value->clear(); echo json_encode($value);', JSON)
    observe(earlier, previous, b'[]')
    print('Exact earlier and current publication pins verified. V4 still selects PHP clear only.', flush=True)
    audit_allocations(sdk, work, sanitize)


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
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-clear-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)
