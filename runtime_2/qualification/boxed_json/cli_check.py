"""Check packed-history PHP CLI argument publication and counted rollback."""
import argparse
import json
from pathlib import Path
import shutil
import subprocess
import sys

import check
from public_check import app, denies, install_profile, package_at
from removal_check import native_program


sys.path.insert(0, str(check.REPO/'compiler/tests/compiler_capabilities/standard_collections'))
import cli


MUTATION = r'''
cli_args();
$first=from_other_unit();
$second=cli_argv();
if (!is_array($first) || !is_array($second)) return 61;
$zero string=(string)$second[0];
$first[0]="changed";
$first[]="new";
$third=cli_args();
if ((string)$third[0] !== $zero || (string)$second[0] !== $zero) return 62;
if (count($first) !== cli_argc()+1 || count($second) !== cli_argc() || count($third) !== cli_argc()) return 63;
foreach ($third as $value) {
    $text string=(string)$value;
    echo strlen($text),"|",$text,"\n";
}
echo "isolated";
'''

ROLLBACK = '''
$value mixed=37;
$done=false;
try { $value=FUNCTION(); $done=true; }
finally { if (!$done) echo "prior:",(int)$value; }
echo count($value);
'''


def executable(sdk, project, options):
    report = check.run([sdk/'scpp', 'build', project, *options])
    assert report.stderr == b'', report
    return Path(report.stdout.decode().strip())


def mutated_snapshot(program):
    for args in ([b'executable alias'], [b'executable alias', b'', b'two words', b'\xff-raw']):
        expected = b''.join(str(len(arg)).encode()+b'|'+arg+b'\n' for arg in args) + b'isolated'
        result = subprocess.run(args, executable=program, capture_output=True, timeout=10)
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result


def audit(sdk, work, name, sanitize):
    root = app(work, name, ROLLBACK.replace('FUNCTION', name), {})
    executable(sdk, root, [])
    out = work/(name+'-audit')
    out.mkdir()
    generated = root/'.scpp/debug/compiler/generated'
    (out/'gen').symlink_to(generated)
    bundle = json.loads((generated/'llvm-manifest.json').read_text())
    assert not any(bundle[k] for k in ('bindings', 'native_sources', 'support_sources', 'helper_calls')), bundle
    assert any('@entry.arguments.' in unit.read_text() for unit in generated.glob('llvm-*.ll'))
    exe = check.rollback.compile_probe(out, out, sanitize, subject_argument='long heap-backed argument with spaces')
    total, output = check.rollback.run(exe, 0)
    assert total > 0 and output == b'2', (total, output)
    for denial in range(1, total+1):
        assert check.rollback.run(exe, denial)[1] == b'prior:37'
    return total


def qualification(preview, work, sanitize):
    work.mkdir()
    stage = ['bash', check.REPO/'runtime_2/stage.sh']
    install = work/'staging'
    check.run([*stage, install, '--boxed-sdk'])
    sdk = work/'relocated sdk'
    install.rename(sdk)
    original = app(work, 'frozen-cli', cli.BODY, {}, general=True)
    (original/'read.phs').write_text(cli.HELPER)
    mutation = app(work, 'snapshot-mutation', MUTATION, {})
    peer = mutation/'peer.phs'
    peer.write_text('function from_other_unit():mixed { return cli_args(); }')
    native_cli = work/'native-cli'
    native_mutation = work/'native-mutation'
    native_cli.mkdir()
    native_mutation.mkdir()
    cli.verify(native_program(preview, original, native_cli))
    mutated_snapshot(native_program(preview, mutation, native_mutation))
    for options in ([], ['--release']):
        cli.verify(executable(sdk, original, options))
        mutated_snapshot(executable(sdk, mutation, options))

    saved = peer.read_text()
    peer.write_text(saved.replace('cli_args()', 'cli_argv()'))
    mutated_snapshot(executable(sdk, mutation, []))
    peer.unlink()
    denies(sdk, mutation, b'Unknown function: from_other_unit')
    peer.write_text(saved)
    mutated_snapshot(executable(sdk, mutation, []))
    fresh = work/'fresh-mutation'
    fresh.mkdir()
    for name in ('module.json', 'main.phs', 'peer.phs'):
        shutil.copyfile(mutation/name, fresh/name)
    mutated_snapshot(executable(sdk, fresh, []))

    denies(sdk, app(work, 'extra-operand', 'cli_args(1);', {}), b'Argument count mismatch')
    denies(sdk, app(work, 'named-operand', 'cli_argv(argument:1);', {}), b'Named arguments require')
    for suffix, code in [('cpp', 'cli_args();'), ('js', 'cli_argv();')]:
        bad = work/('no-'+suffix)
        bad.mkdir()
        (bad/'module.json').write_text(json.dumps({'entry': 'main.'+suffix, 'general_api': True}))
        (bad/('main.'+suffix)).write_text(code)
        denies(sdk, bad, b'Unknown function: cli_')
    for name, profile in [('v4', 'private-boxed-json-proof-v1'), ('v5', 'private-boxed-materialized-proof-v1')]:
        prior = work/name
        check.run([*stage, prior])
        install_profile(prior, profile)
        denies(prior, mutation, b'Unknown function: cli_args')
        print(f'{name} JSON {package_at(prior/"runtime_2/json")[0]["publication"]}', flush=True)

    counts = [audit(sdk, work, name, sanitize) for name in ('cli_args', 'cli_argv')]
    assert counts[0] == counts[1], counts
    print('Unchanged CLI fixture and snapshot mutation match the native preview in Debug and Release.', flush=True)
    print(f'{sum(counts)} denied allocations across both PHP aliases preserve the prior destination with zero live blocks.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    qualification(args.preview.resolve(), args.work.resolve(), args.sanitize)
