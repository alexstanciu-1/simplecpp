"""Qualify the optional PHP decrement role through an installed fields archive."""

import json
from pathlib import Path
import re
import shutil
import sys

from library import archive_info, run, write_json


HERE = Path(__file__).resolve().parent
SUCCESS = (
    b'1=0|b=a|B=A|9=8|z=y|Z=Y|10=9|100=99|aa=z|AA=Z|aA=Z|Aa=z|a0=9|A0=9|1a=z|2a=1z|'
    b'9z=9y|Zz=Zy|z9=z8|9Z9=9Z8|10a=9z|aA0=Z9|1b=1a|a1=a0|AA99zz=AA99zy|'
    + b'z' * 40 + b'=' + b'z' * 39 + b'y|' + b'a' * 40 + b'=' + b'z' * 39 + b'|1'
    + b'0' * 40 + b'=' + b'9' * 40 + b'|1|10|AA|aa'
)
PRIOR = b'1|managed previous destination beyond inline storage'
MESSAGE = b'str_decrement(): Argument #1 ($string) '


def check_runtime(executable):
    observed = run(executable, 'ok')
    assert (observed.stdout, observed.stderr) == (SUCCESS, b''), observed

    errors = {'': b'must not be empty'}
    invalid = b'must be composed only of alphanumeric ASCII characters'
    errors.update(dict.fromkeys(('0!', 'NUL', 'HIGH', 'ä', '-no', 'A '), invalid))
    for argument in ('a', 'A', '0', '01', '0' + 'aB7' * 40):
        errors[argument] = b'"' + argument.encode('ascii') + b'" is out of decrement range'
    for argument, expected in errors.items():
        observed = run(executable, argument, code=1)
        assert (observed.stdout, observed.stderr) == (PRIOR, MESSAGE + expected + b'\n'), observed


def qualify(stage, work, *preview):
    work.mkdir()
    project = work / 'consumer'
    shutil.copytree(HERE / 'decrement', project)
    write_json(project / 'module.json', dict(name='ascii_steps', general_api=True, sources=['main.phs', 'effects.phs']))
    pin, package, interface = archive_info(stage / 'runtime_2/fields')
    role = interface['functions']['fields\\decrement_ascii']
    assert role['result'] == 'string' and role['abi'] == 'managed-v1', role
    assert role['parameters'] == [dict(name='string', mode='readonly_reference', type='string')], role
    archives = {package / (archive + '.a') for archive in interface['archives']}
    launcher = stage / 'scpp'

    def build_and_check(profile, *flags):
        result = run(launcher, 'build', project, *flags)
        assert not result.stderr, result
        executable = Path(result.stdout.decode().strip())
        generated = project / f'.scpp/{profile}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert manifest['format'] == 'scpp-llvm-text-v1', manifest
        assert archives <= set(map(Path, manifest['link_inputs'])), manifest
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
        assert not any(manifest['adapters'].values()), manifest
        source = (generated / manifest['sources']['ascii_steps/main.phs']).read_text()
        assert 'call i64 @' + role['symbol'] + '(ptr ' in source
        assert 'define i64 @' + role['symbol'] + '(' not in source
        dependencies = run('readelf', '-d', executable).stdout
        assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', dependencies) == [b'libc.so.6'], dependencies
        check_runtime(executable)

    build_and_check('debug')
    build_and_check('release', '--release')
    archive = min(archives)
    original = archive.read_bytes()
    try:
        archive.write_bytes(original + b'corrupt')
        denial = run(launcher, 'build', project, code=1)
        assert b'Missing or stale archive for runtime-fields' in denial.stderr, denial
    finally:
        archive.write_bytes(original)
    build_and_check('debug')
    private = work / 'private'
    private.mkdir()
    write_json(private / 'module.json', dict(name='private_check', sources=['main.phs']))
    (private / 'main.phs').write_text('throw runtime_fields_decrement_error("private");\n')
    denial = run(launcher, 'build', private, code=1)
    assert b'Unknown function: runtime_fields_decrement_error' in denial.stderr, denial
    for executable in preview:
        check_runtime(executable)
    print(f'PHP str_decrement passed on fields {pin} in Debug and Release.')


if __name__ == '__main__':
    qualify(*(Path(argument).resolve() for argument in sys.argv[1:]))
