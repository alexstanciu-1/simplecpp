"""Check scoped byte search and subject snapshots through the installed fields package."""

import json
from pathlib import Path
import shutil
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from library import archive_info, run, write_json

SUCCESS = b'2:3:replacement|start|0:replacement|0:1:false'
FAILURE = b'string_byte_find_if offset outside subject\n'


def verify(program):
    success = run(program)
    assert (success.stdout, success.stderr) == (SUCCESS, b''), success
    failed = run(program, 'invalid', code=1)
    assert (failed.stdout, failed.stderr) == (b'17', FAILURE), failed


def qualify(sdk, work, *preview):
    work.mkdir()
    project = work / 'byte_predicate'
    shutil.copytree(HERE, project, ignore=shutil.ignore_patterns('*.py'))
    write_json(project / 'module.json', {'sources': ['main.phs'], 'general_api': True})
    pin, package, interface = archive_info(sdk / 'runtime_2/fields')
    functions = interface['functions']
    for name in ('byte_predicate_first', 'byte_predicate_from'):
        role = functions['fields\\' + name]
        assert role['result'] == 'result_or_false<int64>' and role['abi'] == 'ordinary-v2', role
        assert role['parameters'][1] == {'name': 'predicate', 'mode': 'value', 'type': 'callback<bool_t,int64>'}, role

    archives = {str(package / (digest + '.a')) for digest in interface['archives']}
    for mode, flags in (('debug', ()), ('release', ('--release',))):
        built = run(sdk / 'scpp', 'build', *flags, project)
        program = Path(built.stdout.decode().strip())
        generated = project / '.scpp' / mode / 'compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert archives <= set(manifest['link_inputs']), manifest['link_inputs']
        assert not any(manifest[key] for key in ('bindings', 'helper_calls', 'native_sources', 'support_sources')), manifest
        assert not any(manifest['adapters'].values()), manifest
        verify(program)
    for program in preview:
        verify(program)
    print(f'Byte predicate snapshot and failure matched in both modes on {pin}', flush=True)


if __name__ == '__main__':
    qualify(*(Path(argument).resolve() for argument in sys.argv[1:]))
