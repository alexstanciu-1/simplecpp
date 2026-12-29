"""Replay the published parse_str cases through the installed Runtime 2 path."""
import argparse
import json
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT/'compiler/tests'))
sys.path.insert(0, str(ROOT/'runtime_2/qualification'))
from php_parse_str_cases import body, walk
import rollback


WARNING = b'Warning: parse_str(): Input variables exceeded 1000.\n'
PRIOR = b'[s6f726967696e616c:6f6b;]'
BAD_KEYS = ('ok=new&a[-1]=x', 'ok=new&2147483648=x', 'a[2147483647]=x&a[]=y')
PROVIDER = '''
function decode_form(string $input, mixed &$output): void {
    parse_str(result:$output, string:$input);
}
'''


def run(*args, **options):
    return subprocess.run(args, capture_output=True, timeout=15, **options)


def app(path, main, provider=PROVIDER):
    path.mkdir()
    sources = ['main.phs']
    if provider:
        sources.append('provider.phs')
        (path/'provider.phs').write_text(provider)
    (path/'module.json').write_text(json.dumps(dict(name='app', entry='main.phs', sources=sources)))
    (path/'main.phs').write_text(main)
    return path


def build(sdk, path, mode, archive, *, linked=True):
    flags = ['--release'] if mode == 'release' else []
    result = run(sdk/'scpp', 'build', *flags, path, check=True)
    assert not result.stderr, result
    generated = path/'.scpp'/mode/'compiler/generated'
    receipt = json.loads((generated/'llvm-manifest.json').read_text())
    assert (str(archive) in receipt['link_inputs']) == linked, receipt
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    return Path(result.stdout.decode().strip()), generated


def check(sdk, work, sanitize):
    archive_root = sdk/'runtime_2/form'
    generation = archive_root/json.loads((archive_root/'module.json').read_text())['publication']
    interface = json.loads((generation/'interface.json').read_text())
    archive, = [generation/(digest+'.a') for digest in interface['archives']]
    assert 'form-stderr-warning-v1' in interface['services'], interface
    assert 'ordinary-v2' == interface['functions']['parse_form']['abi'], interface
    oracle = run('php', '-n', '-d', 'display_errors=stderr', '-d', 'max_input_vars=1000',
                 '-d', 'max_input_nesting_level=64', '-r', walk + body, check=True)
    assert oracle.stderr.count(b'Input variables exceeded 1000') == 2, oracle.stderr
    source = body.replace('$out=', '$out mixed=', 1).replace('parse_str(', 'decode_form(')
    for query in BAD_KEYS:
        source += f'$out=["original"=>"ok"]; try {{decode_form("{query}",$out);return 1;}} catch (Exception $e) {{dump_query($out);}}\n'
    matrix = app(work/'matrix', walk + source)
    for mode in ('debug', 'release'):
        executable, _ = build(sdk, matrix, mode, archive)
        result = run(executable, check=True)
        assert result.stdout == oracle.stdout + PRIOR * len(BAD_KEYS), result
        assert result.stderr == WARNING * 2, result.stderr
        print(f'{mode} covered {len(oracle.stdout.splitlines())} PHP comparisons and {len(BAD_KEYS)} prior-value cases.', flush=True)
    plain = app(work/'plain', 'echo "plain";', provider='')
    for mode in ('debug', 'release'):
        executable, _ = build(sdk, plain, mode, archive, linked=False)
        assert run(executable, check=True).stdout == b'plain'
    for name, source in (
        ('dynamic', '$out dynamic=[]; parse_str("a=1",$out);'),
        ('temporary', 'parse_str("a=1",[]);'),
        ('private-warning', 'form_write_warning("unused");'),
    ):
        result = run(sdk/'scpp', 'build', app(work/name, source))
        assert result.returncode == 1 and not result.stdout and b'Fatal error' not in result.stderr, result

    failure = app(work/'rollback', walk + '''
$out mixed=["original"=>"ok"];
$done=false;
try {
    decode_form("a[x]=a+heap+backed+value&b=another+heap+backed+value&a[y]=final+heap+backed+value",$out);
    $done=true;
} finally {
    if (!$done) {dump_query($out);}
}
echo "complete";
''')
    units = sdk/'form-build/library-llvm'
    if not units.is_dir():
        raise AssertionError(f'Cannot inspect form provider IR at {units}')
    provider = sorted(units.glob('*.ll'))
    assert provider, units
    for mode in ('debug', 'release'):
        executable, generated = build(sdk, failure, mode, archive)
        assert run(executable, check=True).stdout == b'complete'
        audit = work/('allocation-'+mode)
        audit.mkdir()
        (audit/'gen').symlink_to(generated)
        instrumented = rollback.compile_probe(audit, audit, sanitize, provider)
        count, answer = rollback.run(instrumented, 0)
        assert answer == b'complete' and count > 0
        preserved = 0
        for nth in range(1, count+1):
            _, output = rollback.run(instrumented, nth)
            assert output in (b'', PRIOR), (mode, nth, output)
            preserved += output == PRIOR
        assert preserved > 0, mode
        print(f'{mode} covered {count} allocation denials with zero live blocks. {preserved} reached the prior-value observation.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    args.work.mkdir()
    check(args.sdk.resolve(), args.work.resolve(), args.sanitize)
