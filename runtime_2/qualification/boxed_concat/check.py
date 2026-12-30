"""Qualify direct PHP boxed concatenation with native and installed comparators."""
import argparse
import json
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
sys.path.insert(0, str(HERE.parent / 'boxed_equality'))
from check import Client, run
from rollback import compile_probe, run as run_rollback


SUCCESS = ('Ba\0BCDEFGHIJKLMNOPQRSTUVWXYZb\0éPplain\0dyndyntail|dyn|headb\0é|b\0étail|dyndyn').encode()
JOINED = (b'Left acquisition contains these counted bytes\0'
          b'Right acquisition adds enough counted bytes to outgrow the first buffer')


def observe(out, cases):
    for count, expected in enumerate(cases):
        result = run(out / 'bin/program', *(['x'] * count))
        assert (result.returncode, result.stdout, result.stderr) == expected, (out, count, result)


def denied(client):
    app = client.work / 'denied'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({
        'name': 'denied', 'sources': ['main.phs'], 'general_api': True,
    }))
    declarations = '$x mixed="text"; $y dynamic="other"; $n int=2; $b bool=true; '
    for expression in ('$x . $y', '$x . $n', '$n . $x', '$x . null', '$b . $x'):
        (app / 'main.phs').write_text(declarations + 'echo ' + expression + ';')
        if client.native:
            result = run('php8.5', client.path / 'compiler/main.php', 'project', app,
                         client.path / 'build/clang/native-layout/facts.json', app / 'native',
                         '--native-reference', '--ir-cpp')
            expected = b'Unsupported boxed binary'
        else:
            result = run(client.path / 'scpp', 'check', app)
            expected = b'Boxed operators are unavailable'
        assert result.returncode == 1 and expected in result.stderr, (expression, result)


def replay_incremental(client):
    source = '$x mixed="x"; $out string = $x . "y"; echo $out;'
    client.build('warm', source)
    app = client.work / 'warm'
    flags = ('--release',) if client.name == 'release' else ()
    (app / 'main.phs').write_text(source.replace('"y"', '2'))
    failed = run(client.path / 'scpp', 'build', app, *flags)
    assert failed.returncode == 1 and b'Boxed operators are unavailable' in failed.stderr, failed
    edited = source.replace('"y"', '"z"')
    (app / 'main.phs').write_text(edited)
    recovered = run(client.path / 'scpp', 'build', app, *flags)
    assert recovered.returncode == 0, recovered
    fresh, _, _ = client.build('fresh', edited)
    for binary in (Path(recovered.stdout.decode().strip()), fresh / 'bin/program'):
        result = run(binary)
        assert (result.returncode, result.stdout, result.stderr) == (0, b'xz', b''), result


def verify_rollback(client, out):
    work = client.work / 'allocated'
    work.mkdir()
    bundle = out.parent / '.scpp' / client.name / 'compiler/generated'
    (work / 'gen').symlink_to(bundle)
    probe = compile_probe(work, work, sanitize=True)
    total, output = run_rollback(probe, 0)
    assert total >= 2 and output == JOINED, (total, output)
    for count in range(1, total + 1):
        reached, output = run_rollback(probe, count)
        assert count == reached and output == (b'prior' if count >= total - 1 else b''), (count, output)
    print(f'{client.name}: {total} counted failures with zero live allocations. Both appends preserve the prior text.')


def verify(client, allocation_rollback):
    out, _, _ = client.build('concat', (HERE / 'main.phs').read_text())
    observe(out, [(0, SUCCESS, b''), *([(1, b'DDprior', b'boxed_scalar_kind\n')] * 10)])
    out, _, _ = client.build('rollback', (HERE / 'rollback.phs').read_text())
    observe(out, [(0, JOINED, b'')])
    if allocation_rollback and not client.native:
        verify_rollback(client, out)
    for suffix in ('cpp', 'js'):
        source = (HERE.parent / 'boxed_arithmetic' / f'text.{suffix}').read_text()
        out, _, _ = client.build('neighbor-' + suffix, source, suffix)
        observe(out, [(0, b'a counted text longer than inline storage\0heap-side suffix|changed|prefix\0tail', b'')])
    denied(client)
    if not client.native:
        replay_incremental(client)
    print(f'{client.name}: 12 PHP cases, 2 boxed arithmetic controls and 5 denied peers.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('preview', type=Path, help='native preview with build/clang and generated runtime headers')
    parser.add_argument('work', type=Path)
    parser.add_argument('--allocation-rollback', action='store_true', help='also run instrumented allocation failures')
    args = parser.parse_args()
    args.work.mkdir()
    for path, name in [(args.preview, 'native'), (args.stage, 'debug'), (args.stage, 'release')]:
        verify(Client(path.resolve(), args.work.resolve(), name), args.allocation_rollback)
