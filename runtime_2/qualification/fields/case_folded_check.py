"""Qualify PHP first replacement and folded search through installed fields."""

import json
from pathlib import Path
import re
import shutil
import sys

from library import archive_info, run, write_json


HERE = Path(__file__).resolve().parent
EXPECTED = (
    b'2162|414278797a6162|61ff620063|756e6368616e676564||616263|6161|'
    + b'long old text prefix abcdefghijabcdefghijabcdef suffix xy'.hex().encode() + b'|abcabcabc|PRSAB!ABab|'
    + b'S:41426162584162|S:61|S:62634142|S:|S:616263|S:|S:|F:756e6368616e676564|F:756e6368616e676564|'
    b'S:00620043|S:ff4142|S:c389|F:756e6368616e676564|S:4263|S:61|HNS:61|'
    + b'S:' + b'Ba counted suffix longer than the inline form\0tail'.hex().encode() + b'|'
    + b'F:' + b'heap destination survives a miss'.hex().encode() + b'|'
    b'I:2|I:4|I:2|I:0|I:1|I:3|I:0|F:-100|F:-100|I:3|I:3|I:1|F:-100|I:2|I:0|F:-100|I:3|I:0|'
)
PARAMETERS = {
    'replace_one_php': (['pattern', 'replacement', 'input'], 'string', 'managed-v1'),
    'substring_tail_folded': (['haystack', 'needle'], 'result_or_false<string>', 'ordinary-v2'),
    'substring_part_folded': (['haystack', 'needle', 'before_needle'], 'result_or_false<string>', 'ordinary-v2'),
}


def check_runtime(executable):
    good = run(executable, 'ok')
    assert (good.stdout, good.stderr) == (EXPECTED, b''), (executable, good)
    for mode in ('forward-low', 'forward-high', 'reverse-low', 'reverse-high'):
        denied = run(executable, mode, code=1)
        assert (denied.stdout, denied.stderr) == (b'1|491', b'Search offset outside subject\n'), (executable, mode, denied)


def qualify(stage, work, *preview):
    work.mkdir()
    project = work / 'consumer'
    shutil.copytree(HERE / 'case_folded', project)
    write_json(project / 'module.json', dict(name='case_search', general_api=True, sources=['main.phs', 'effects.phs']))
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
        source = (generated / manifest['sources']['case_search/main.phs']).read_text()
        for name, (labels, result, abi) in PARAMETERS.items():
            role = interface['functions']['fields\\' + name]
            assert role['result'] == result and role['abi'] == abi, role
            assert role['parameters'] == [
                dict(name=label, mode='value', type='bool') if label == 'before_needle'
                else dict(name=label, mode='readonly_reference', type='string')
                for label in labels
            ], role
            assert 'call i64 @' + role['symbol'] + '(ptr ' in source
            assert 'define i64 @' + role['symbol'] + '(' not in source
        dependencies = run('readelf', '-d', executable).stdout
        assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', dependencies) == [b'libc.so.6'], dependencies
        check_runtime(executable)
    for executable in preview:
        check_runtime(executable)
    print(f'PHP str_replace_first and stristr passed on fields {pin} in Debug and Release.')


if __name__ == '__main__':
    qualify(*(Path(argument).resolve() for argument in sys.argv[1:]))
