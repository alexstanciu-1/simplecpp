"""Compare the counted PHP tail-search roles with PHP and the native preview."""

import argparse
import json
from pathlib import Path
import re
import subprocess

from library import archive_info, run, write_json


ROLES = {
    'substring_tail': ['haystack', 'needle'],
    'substring_part': ['haystack', 'needle', 'before_needle'],
    'last_byte_tail': ['haystack', 'needle'],
    'last_byte_part': ['haystack', 'needle', 'before_needle'],
    'byte_set_tail': ['string', 'characters'],
}
FROZEN = b'|keep||abin|ac'
ROLLBACK = b'1|previous heap destination survives'


def literal(data):
    return f'(string)hex2bin("{data.hex()}")'


def stock_cases():
    sequence = bytes(range(256))
    corpus = [
        (b'', b''), (b'abc', b''), (b'', b'a'), (b'abc', b'a'), (b'abc', b'B'),
        (b'AbAb', b'b'), (b'ababa', b'ab'), (b'ab\0a\0b', b'\0b'),
        (b'\0a\0b\0', b''), (b'\0a\0b\0', b'\0\xff'),
        (b'abc', b'abcabc'), ('éÉ'.encode(), 'É'.encode()),
        (b'\xffa\xffb', b'\xffb'), (sequence, b'\xff'),
        (b'a' * 40 + b'\xf1' + b'b' * 50, b'\xf1'), (sequence, sequence),
    ]
    def render_calls(calls, prefix='r'):
        return '\n'.join(f'${prefix}{i} = {call}; if (${prefix}{i} === false) {{ echo "F;"; }}'
                         f' else {{ echo "S", bin2hex((string)${prefix}{i}), ";"; }}'
                         for i, call in enumerate(calls))

    tails = ('strstr', 'strchr', 'strrchr')
    source = 'function exercise_tail(string $s, string $n): void {\n'
    source += render_calls(
        f'{name}($s,$n{flag})' for name in tails for flag in ('', ',true', ',false')
    ) + '\n}\n'
    for haystack, needle in corpus:
        source += f'exercise_tail({literal(haystack)}, {literal(needle)});\n'
    source += render_calls(
        f'{name}({arguments})' for name in tails for arguments in (
            r'needle: "\0B", haystack: "A\0B"', r'before_needle: true, needle: "A", haystack: "A\0B"'
        )
    ) + '\n'

    source += 'function exercise_set(string $s, string $n): void {\n'
    source += render_calls(['strpbrk($s,$n)']) + '\n}\n'
    for text, characters in [
        (b'abc', b'za'), (b'abc', b'z'), (b'', b'X'), (b'a\0Bc', b'B\0'),
        (b'\xff\0\x80', b'\x80\xff'), (sequence, b'\xff\x80\0'), (sequence, sequence),
        (b'A' * 40 + b'\xff' + b'A' * 60, b'\xff\0'),
    ]:
        source += f'exercise_set({literal(text)}, {literal(characters)});\n'
    return source + render_calls(['strpbrk(characters: "ba", string: "cabin")'], prefix='set')


def make_project(project, body):
    project.mkdir()
    write_json(project / 'module.json', dict(name='tails', general_api=True, sources=['main.phs', 'effects.phs']))
    (project / 'effects.phs').write_text('''function empty_set(int &$calls): string {
    ++$calls;
    return "";
}
''')
    source = r'''
$args = cli_arguments();
if ($args[1] !== "ok") {
    $calls = 0;
    $kept = "previous heap destination survives";
    $input = $args[1] === "empty-both" ? "" : "a\0B";
    try {
        take($kept) = strpbrk(characters: empty_set($calls), string: $input);
        echo "unexpected";
    } catch (Exception $error) {
        echo "caught";
    } finally {
        echo $calls, "|", $kept;
    }
    return 2;
}

$piece = "keep";
take($piece, $ok) = strstr(needle: "missing", haystack: "A\0B");
if ($ok) { return 33; }
echo "|", $piece;
take($piece, $ok) = strstr(before_needle: true, needle: "A", haystack: "A\0B");
if (!$ok) { return 34; }
echo "|", $piece;
take($piece, $ok) = strpbrk("cabin", "ba");
if (!$ok) { return 37; }
echo "|", $piece;
take($piece, $ok) = strrchr("abac", "a");
if (!$ok) { return 38; }
echo "|", $piece;
'''
    (project / 'main.phs').write_text(source + body + '\n')


def check_runtime(executable, expected):
    success = run(executable, 'ok')
    assert (success.stdout, success.stderr) == (FROZEN + expected, b''), (executable, success)
    for mode in ('empty-set', 'empty-both'):
        denied = run(executable, mode, code=1)
        assert (denied.stdout, denied.stderr) == (ROLLBACK, b'strpbrk(): characters must be non-empty\n'), (executable, mode, denied)


def qualify(stage, work, preview):
    work.mkdir()
    project = work / 'consumer'
    body = stock_cases()
    make_project(project, body)
    expected = subprocess.check_output(['php8.5', '-n', '-r', body], timeout=10)
    pin, package, interface = archive_info(stage / 'runtime_2/fields')
    archives = {package / (archive + '.a') for archive in interface['archives']}
    for profile, flags in [('debug', ()), ('release', ('--release',))]:
        result = run(stage / 'scpp', 'build', project, *flags)
        assert not result.stderr, result
        executable = Path(result.stdout.decode().strip())
        generated = project / f'.scpp/{profile}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert manifest['format'] == 'scpp-llvm-text-v1', manifest
        assert archives <= set(map(Path, manifest['link_inputs'])), manifest
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
        assert not any(manifest['adapters'].values()), manifest
        source = (generated / manifest['sources']['tails/main.phs']).read_text()
        for name, labels in ROLES.items():
            role = interface['functions']['fields\\' + name]
            assert role['result'] == 'result_or_false<string>' and role['abi'] == 'ordinary-v2', role
            assert role['parameters'] == [
                dict(name=label, mode='value', type='bool') if label == 'before_needle'
                else dict(name=label, mode='readonly_reference', type='string')
                for label in labels
            ], role
            assert 'call i64 @' + role['symbol'] + '(ptr ' in source
            assert 'define i64 @' + role['symbol'] + '(' not in source
        dependencies = run('readelf', '-d', executable).stdout
        assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', dependencies) == [b'libc.so.6'], dependencies
        check_runtime(executable, expected)
    for executable in preview:
        check_runtime(executable, expected)
    print(f'PHP counted tail search passed on fields {pin} in Debug and Release.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('preview', nargs='*', type=Path)
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), [path.resolve() for path in args.preview])
