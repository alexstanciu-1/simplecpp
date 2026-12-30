"""Qualify the optional PHP hex decoder through a relocated fields archive."""

import json
from pathlib import Path
import shutil
import sys

from library import archive_info, run, write_json


HERE = Path(__file__).resolve().parent
EXPECTED = (
    b'S:5:\0\xffA\xabm|S:0:|' + b'F:5:prior|' * 8 + b'S:256:' + bytes(range(256)) + b'|A\0B'
)


def qualify(stage, work):
    work.mkdir()
    project = work / 'consumer'
    project.mkdir()
    shutil.copyfile(HERE / 'hex2bin.phs', project / 'main.phs')
    write_json(project / 'module.json', {'name': 'hex_reader', 'sources': ['main.phs']})
    pin, package, interface = archive_info(stage / 'runtime_2/fields')
    role = interface['functions']['fields\\decode_hex']
    assert role['result'] == 'result_or_false<string>' and role['abi'] == 'ordinary-v2', role
    assert role['parameters'] == [{'name': 'input', 'mode': 'readonly_reference', 'type': 'string'}], role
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
        unit = (generated / manifest['sources']['hex_reader/main.phs']).read_text()
        assert 'call i64 @' + role['symbol'] + '(ptr ' in unit
        assert 'define i64 @' + role['symbol'] + '(' not in unit
        dependencies = run('readelf', '-d', executable).stdout
        assert b'[libc.so.6]' in dependencies and b'libc++' not in dependencies and b'libstdc++' not in dependencies, dependencies
        observed = run(executable)
        assert (observed.stdout, observed.stderr) == (EXPECTED, b''), observed
    print(f'PHP hex2bin passed binary, empty and false cases in Debug and Release on {pin}.')


if __name__ == '__main__':
    qualify(*(Path(argument).resolve() for argument in sys.argv[1:]))
