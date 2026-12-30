"""Qualify the packed-history ordinary result_or_false<mixed> carrier."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil

import check
from public_check import app, denies, install_profile, observe, package_at
from removal_check import native_program


FIXTURE = Path(__file__).with_name('false_result')
FROZEN = check.REPO/'compiler/tests/fixtures/lowered_ir/falseable_mixed'
EXPECTED = b'Pprior|P0|PFa long heap-backed value|true|PFcancel:changed in consumer|PFa long heap-backed value'
IR_CARRIER = b' = type { i64, %r2.box.mixed, i64 }'
SERVICE = 'authored-sentinel-mixed'

ARCHIVE = '''
export function archive_choice(int $mode):result_or_false<mixed> {
    if ($mode === 0) return false_sentinel;
    if ($mode === 1) { $empty mixed=[]; return $empty; }
    $data mixed=["value"=>"a long heap-backed archive value"];
    return $data;
}
'''

CONSUMER = '''
$value mixed="prior";
if (take($value)=archive_choice(0)) return 3;
echo (string)$value,"|";
if (!(take($value)=archive_choice(1))) return 4;
echo count($value),"|";
$value=(mixed)archive_choice(2);
echo (string)$value["value"];
'''

ROLLBACK = '''
$prior mixed=37;
$finished=false;
try {
    try {
        if (!(take($prior)=load_table(cli_argc()))) return 61;
        $finished=true;
    } catch (Exception $cancellation) { echo $cancellation->get_message(),"|"; }
} finally { if (!$finished) echo "prior:",(int)$prior; }
if ($finished) echo "new:",count($prior);
'''


def project(work, name, source, provider, depends=None):
    root = app(work, name, source, depends or {}, general=True)
    (root/'provider.phs').write_text(provider)
    manifest = root/'module.json'
    manifest.write_text(json.dumps({**json.loads(manifest.read_text()), 'sources': ['main.phs', 'provider.phs']}))
    return root


def verify(sdk, preview, work, case, expected):
    native = work/(case.name+'-native')
    native.mkdir()
    result = check.run([native_program(preview, case, native)], check=False)
    assert (result.returncode, result.stdout, result.stderr) == expected, result
    for options, mode in (([], 'debug'), (['--release'], 'release')):
        result = check.run([sdk/'scpp', 'run', case, *options], check=False)
        assert (result.returncode, result.stdout, result.stderr) == expected, result
        bundle = case/f'.scpp/{mode}/compiler/generated'
        manifest = json.loads((bundle/'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), manifest
        assert any(IR_CARRIER in unit.read_bytes() for unit in bundle.glob('llvm-*.ll')), bundle


def detached(sdk, work):
    name = 'mixed-sentinel-archive'
    package, archive, interface, _ = check.boxed_string_keys.publish(sdk, work, name, ARCHIVE)
    assert SERVICE in interface['services'] and 'boxed-table-archive-v1' in interface['services'], interface
    assert interface['functions']['archive_choice']['result'] == 'result_or_false<mixed>', interface
    consumer = app(work, 'detached-carrier-consumer', CONSUMER, {name: {'path': str(package)}})
    expected = b'prior|0|a long heap-backed archive value'
    for options, mode in (([], 'debug'), (['--release'], 'release')):
        result = check.run([sdk/'scpp', 'run', consumer, *options])
        assert (result.stdout, result.stderr) == (expected, b''), result
        bundle = json.loads((consumer/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert str(archive) in bundle['link_inputs'], bundle
    manifest = package/'module.json'
    original = manifest.read_bytes()
    interface['services'].remove(SERVICE)
    changed = json.dumps(interface, indent=4).encode()
    stale = hashlib.sha256(changed).hexdigest()
    shutil.copytree(archive.parent, package/stale)
    (package/stale/'interface.json').write_bytes(changed)
    try:
        manifest.write_text(json.dumps({**json.loads(original), 'publication': stale}))
        denies(sdk, consumer, b'Missing boxed Result archive requirement')
    finally:
        manifest.write_bytes(original)
    observe(sdk, consumer, expected)
    return archive.parent.name


def allocation_cases(sdk, work, sanitize):
    provider = (FIXTURE/'provider.phs').read_text().replace('($mode===3)', '($mode===2)').replace('($mode===1)', '($mode===4)')
    case = project(work, 'rollback', ROLLBACK, provider)
    observe(sdk, case, b'PFnew:1')
    generated = case/'.scpp/debug/compiler/generated'
    counts = []
    for name, argument, expected in [('live', None, b'PFnew:1'), ('cancellation', 'cancel', b'PFcancel|prior:37')]:
        audit = work/('audit-'+name)
        audit.mkdir()
        (audit/'gen').symlink_to(generated)
        probe = check.rollback.compile_probe(audit, audit, sanitize, subject_argument=argument)
        count, answer = check.rollback.run(probe, 0)
        assert count > 0 and answer == expected, (count, answer)
        for ordinal in range(1, count+1):
            assert check.rollback.run(probe, ordinal)[1].endswith(b'prior:37')
        counts.append(count)
    return counts


def qualification(preview, work, sanitize):
    work.mkdir()
    stage = ['bash', check.REPO/'runtime_2/stage.sh']
    install = work/'staging'
    check.run([*stage, install, '--boxed-sdk'])
    sdk = work/'relocated sdk'
    install.rename(sdk)
    frozen = project(work, 'frozen-sentinel', (FROZEN/'main.phs').read_text(), (FROZEN/'provider.phs').read_text())
    verify(sdk, preview, work, frozen, (0, b'Vpresent:false:Msentinel:Mfalse:NULL', b''))
    provider = (FIXTURE/'provider.phs').read_text()
    body = (FIXTURE/'main.phs').read_text()
    case = project(work, 'owned-sentinel', body, provider)
    verify(sdk, preview, work, case, (0, EXPECTED, b''))
    checked = project(work, 'checked-sentinel', r'''
$value mixed="prior";
try { $value=(mixed)load_table(0); }
finally { echo (string)$value; }
''', provider)
    verify(sdk, preview, work, checked, (1, b'Pprior', b'carrier_no_value\n'))
    denies(sdk, app(work, 'comparison', '$value result_or_false<mixed>=false; echo $value===false;', {}),
           b'Unsupported boxed binary operands or operator')
    denies(sdk, app(work, 'whole-copy', '$value result_or_false<mixed>=false; $copy=$value;', {}), b'Cannot copy a whole result')
    for family in ('nullable', 'result_or_bool'):
        denies(sdk, app(work, 'unsupported-'+family, f'$value {family}<mixed>=false;', {}), b'Unavailable runtime specialization')

    peer = case/'provider.phs'
    peer.write_text(provider.replace('a long heap-backed value', 'a replacement heap-backed value'))
    observe(sdk, case, EXPECTED.replace(b'a long heap-backed value', b'a replacement heap-backed value'))
    peer.unlink()
    denies(sdk, case, b'provider.phs')
    peer.write_text(provider)
    observe(sdk, case, EXPECTED)
    observe(sdk, project(work, 'fresh-sentinel', body, provider), EXPECTED)
    print(f'Detached ordinary archive {detached(sdk, work)}', flush=True)

    for name, profile in [('v4', 'private-boxed-json-proof-v1'), ('v5', 'private-boxed-materialized-proof-v1')]:
        prior = work/name
        check.run([*stage, prior])
        install_profile(prior, profile)
        denies(prior, frozen, b'Unavailable runtime specialization: result_or_false<mixed>')
        print(f'{name} JSON {package_at(prior/"runtime_2/json")[0]["publication"]}', flush=True)
    live, cancelled = allocation_cases(sdk, work, sanitize)
    print(f'Native Debug/Release and warm recovery pass. {live} ordinary and {cancelled} cancellation denials preserve the prior destination with zero live blocks.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    qualification(args.preview.resolve(), args.work.resolve(), args.sanitize)
