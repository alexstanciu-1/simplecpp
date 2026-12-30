"""Qualify the PHP HTML 4.01 slice through the selected fields archive."""

import argparse
import json
from pathlib import Path
import re
import subprocess

from library import archive_info, run, write_json


ROLES = ('html_default', 'html_flags', 'html_encoding', 'html_escaped')
SUCCESS_FLAGS = [
    f'{quote} | {invalid} | ENT_HTML401'
    for quote in ('ENT_NOQUOTES', 'ENT_COMPAT', 'ENT_QUOTES')
    for invalid in ('0', 'ENT_IGNORE', 'ENT_SUBSTITUTE', '(ENT_IGNORE | ENT_SUBSTITUTE)')
]
INVALID_FLAGS = 'unsupported flags for HTML 4.01'
INVALID_ENCODING = 'encoding must be UTF-8'
INVALID_DOUBLE = 'double_encode must be true'
FAILURES = {
    'html5': ('ENT_HTML5', INVALID_FLAGS),
    'xhtml': ('ENT_XHTML, null, true', INVALID_FLAGS),
    'xml': ('ENT_XML1, null, true', INVALID_FLAGS),
    'disallowed': ('ENT_DISALLOWED, null, true', INVALID_FLAGS),
    'mode-one': ('1, null, true', INVALID_FLAGS),
    'negative': ('-1, null, true', INVALID_FLAGS),
    'flags-first': ('16, "ASCII", false', INVALID_FLAGS),
    'empty-encoding': ('ENT_QUOTES, ""', INVALID_ENCODING),
    'non-utf8': ('ENT_QUOTES, "ISO-8859-1", true', INVALID_ENCODING),
    'nul-encoding': ('ENT_QUOTES, "UTF-8\\0", true', INVALID_ENCODING),
    'double-encoding': ('ENT_QUOTES, "UTF-8", false', INVALID_DOUBLE),
    'double-first': ('ENT_QUOTES, "", false', INVALID_DOUBLE),
}
PRIOR = b'1|previous heap destination must survive a failed escape'


def success_cases():
    edges = bytes.fromhex('00 26 7f 80 9f a0 bf c0 c1 c2 df e0 ed ef f0 f4 f5 ff')
    data = [
        b'', b'\x00&<>"\' &amp; &#39; &bogus;', '¢é猫😀'.encode(), bytes(range(256)),
        b'|'.join(bytes((first, second)) for first in edges for second in edges),
        bytes.fromhex('c280 dfbf e0a080 ed9fbf ee8080 f0908080 f48fbfbf'),
        b'unchanged text much longer than small inline representation\0',
    ]
    for invalid in (
        '80', 'ff', 'c0af', 'e282', 'eda080', 'e08080', 'f4908080', 'f09f92',
        'c241', 'c2ff', 'e0ffc2a2', 'f0ffff41', 'e2c3a9', 'f58080',
    ):
        data.append(b'&before' + bytes.fromhex(invalid) + b'<after')

    body = 'function exercise(string $text):void {\n'
    for flags in SUCCESS_FLAGS:
        body += f'    echo bin2hex(htmlspecialchars($text, {flags}, "uTf-8", true)), ";";\n'
    body += '''    echo bin2hex(htmlspecialchars($text)), ";",
        bin2hex(htmlspecialchars($text, ENT_COMPAT)), ";",
        bin2hex(htmlspecialchars($text, ENT_QUOTES, null)), ";";
}
'''
    for value in data:
        body += f'exercise((string)hex2bin("{value.hex()}"));\n'
    return body


def make_project(project, success):
    project.mkdir()
    write_json(project / 'module.json', dict(name='html_cases', general_api=True, sources=['main.phs', 'effects.phs']))
    (project / 'effects.phs').write_text('''function once(int &$calls): string {
    ++$calls;
    return "&before" . chr(255) . "<after";
}
''')
    source = '$args = cli_arguments();\n'
    for name, (arguments, _) in FAILURES.items():
        source += f'''if ($args[1] === "{name}") {{
    $calls = 0;
    $kept = "previous heap destination must survive a failed escape";
    try {{
        $kept = htmlspecialchars(once($calls), {arguments});
        echo "unexpected";
    }} catch (Exception $error) {{
        echo "caught";
    }} finally {{
        echo $calls, "|", $kept;
    }}
    return 2;
}}
'''
    (project / 'main.phs').write_text(source + success)


def check_runtime(executable, expected):
    success = run(executable, 'ok')
    assert (success.stdout, success.stderr) == (expected, b''), (executable, success)
    for name, (_, message) in FAILURES.items():
        failed = run(executable, name, code=1)
        assert (failed.stdout, failed.stderr) == (PRIOR, f'htmlspecialchars(): {message}\n'.encode()), (name, failed)


def qualify(stage, work, preview):
    work.mkdir()
    project = work / 'consumer'
    body = success_cases()
    make_project(project, body)
    expected = subprocess.check_output(['php8.5', '-n', '-d', 'default_charset=UTF-8', '-r', body], timeout=10)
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
        source = (generated / manifest['sources']['html_cases/main.phs']).read_text()
        parameters = [('string', 'readonly_reference'), ('int64', 'value'), ('nullable<string>', 'readonly_reference'), ('bool', 'value')]
        for arity, name in enumerate(ROLES, 1):
            role = interface['functions']['fields\\' + name]
            assert role['result'] == 'string', role
            assert [(param['type'], param['mode']) for param in role['parameters']] == parameters[:arity], role
            assert 'call i64 @' + role['symbol'] + '(ptr ' in source
            assert 'define i64 @' + role['symbol'] + '(' not in source
        dependencies = run('readelf', '-d', executable).stdout
        assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', dependencies) == [b'libc.so.6'], dependencies
        check_runtime(executable, expected)

    for executable in preview:
        check_runtime(executable, expected)
    print(f'PHP htmlspecialchars passed on fields {pin} in Debug and Release.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('preview', nargs='*', type=Path)
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), [path.resolve() for path in args.preview])
