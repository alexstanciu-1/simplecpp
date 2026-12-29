"""Replay published boxed ordering in native preview and installed Runtime 2."""
import argparse
import json
import operator
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'boxed_equality'))
from check import Client, run


OPERATORS = {'<': operator.lt, '<=': operator.le, '>': operator.gt, '>=': operator.ge}
LEFT = ('null', 'true', '2', '2.0', '"b"', '[1]')
RIGHT = ('null', 'false', '3', '3.0', '"a"', '[2]')


def observe(out, cases):
    for count, expected in enumerate(cases):
        result = run(out / 'bin/program', *(['x'] * count))
        assert (result.returncode, result.stdout, result.stderr) == expected, (out, count, result)


def matrix(client):
    source = ['$mode = cli_argc() - 1;']
    cases = []
    for family in ('mixed', 'dynamic'):
        a, b = '$a' + family, '$b' + family
        source.append(f'{a} {family} = null; {b} {family} = null;')
        source.append(f'if ($mode < {len(cases) + 144}) {{')
        for side, values, stride in [(a, LEFT, 24), (b, RIGHT, 4)]:
            for index, value in enumerate(values):
                source.append(f'if ((($mode - {len(cases)}) / {stride}) % 6 === {index}) {{ {side} = {value}; }}')
        for index, symbol in enumerate(OPERATORS):
            source.append(f'if ($mode % 4 === {index}) {{ echo {a} {symbol} {b}; return 0; }}')
        source.append('}')
        for left in range(6):
            for right in range(6):
                for apply in OPERATORS.values():
                    if {left, right} <= {2, 3}:
                        expected = apply(2, 3)
                    elif left == right == 4:
                        expected = apply('b', 'a')
                    else:
                        cases.append((1, b'', b'boxed_scalar_kind\n'))
                        continue
                    cases.append((0, b'true' if expected else b'false', b''))
    out, _, _ = client.build('pairs', '\n'.join(source) + '\nreturn 2;')
    observe(out, cases)


def denied(client):
    app = client.work / 'denied'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({
        'name': 'denied', 'sources': ['main.phs'], 'general_api': True,
        'dependencies': {'runtime': {'modules': ['numeric']}},
    }))
    declarations = '$x mixed=2; $y dynamic=3; $b bool=true; '
    sources = [declarations + 'echo ' + expression + ';'
               for expression in ('$x < $y', '$x < $b', '$b <= $x', '$x > null')]
    sources.append('function compare_wide(uint64 $large, mixed $x): bool { return $x >= $large; }')
    for source in sources:
        (app / 'main.phs').write_text(source)
        if client.native:
            result = run('php8.5', client.path / 'compiler/main.php', 'project', app,
                         client.path / 'build/clang/native-layout/facts.json', app / 'native',
                         '--native-reference', '--ir-cpp')
            expected = b'Unsupported boxed binary'
        else:
            result = run(client.path / 'scpp', 'check', app)
            expected = b'Boxed operators are unavailable'
        assert result.returncode == 1 and expected in result.stderr, (source, result)


def replay_incremental(client, label, suffix, source):
    app = client.work / label
    path = app / f'main.{suffix}'
    flags = ('--release',) if client.name == 'release' else ()
    path.write_text(source.replace('<2.5', '<false'))
    failed = run(client.path / 'scpp', 'build', app, *flags)
    assert failed.returncode == 1 and b'Boxed operators are unavailable' in failed.stderr, failed
    edited = source.replace('<2.5', '>2.5')
    path.write_text(edited)
    recovered = run(client.path / 'scpp', 'build', app, *flags)
    assert recovered.returncode == 0, recovered
    fresh, _, _ = client.build(label + '-fresh', edited, suffix)
    for binary in (Path(recovered.stdout.decode().strip()), fresh / 'bin/program'):
        result = run(binary)
        assert (result.returncode, result.stdout, result.stderr) == (5, b'', b''), result


def verify(client):
    matrix(client)
    out, _, _ = client.build('edges', (HERE / 'main.phs').read_text(), modules=('numeric',))
    observe(out, [(0, b'BTtruetrue', b''), *([(1, b'BTIItrue', b'boxed_scalar_kind\n')] * 2)])
    for suffix, declarations, expression in [
        ('phs', '$x mixed=2; $a dynamic="a"; $b string="b";', '$x<2.5 && $b>=$a'),
        ('cpp', 'mixed x=2; dynamic a="a"; string b="b";', 'x<2.5 && b>=a'),
        ('js', 'let x:mixed=2; let a:dynamic="a"; let b:string="b";', 'x<2.5 && b>=a'),
    ]:
        label = 'flavor-' + suffix
        source = declarations + f' if ({expression}) {{ return 0; }} return 5;'
        out, _, _ = client.build(label, source, suffix)
        observe(out, [(0, b'', b'')])
        if not client.native:
            replay_incremental(client, label, suffix, source)
    denied(client)
    print(f'{client.name}: 288 tag pairs, 3 edge cases, 3 source flavors and 5 denied peers.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('preview', type=Path, help='native preview with build/clang and generated runtime headers')
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    args.work.mkdir()
    for path, name in [(args.preview, 'native'), (args.stage, 'debug'), (args.stage, 'release')]:
        verify(Client(path.resolve(), args.work.resolve(), name))
