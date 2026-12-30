"""Compare computed boxed writes in installed LLVM 2 with native traces."""

import argparse
import ast
import json
from pathlib import Path

from check import HERE, run


PUBLISHED = HERE.parents[2] / 'compiler/tests/dynamic_arrow.py'
PUBLISHED_CASES = ((8, b'KR7K8K9K8K7Kab', b''),)
PATH_CASES = (
    (0, b'GKR4:7|GKG7:17|GKGKG7:2.5:9|KH6:81', b''),
    (1, b'GKR4:7|GKD0', b'boxed_missing_key\n'),
    (1, b'GKR4:7|GK0', b'boxed_missing_key\n'),
)


def published_sources():
    test = next(node for node in ast.parse(PUBLISHED.read_text()).body
                if isinstance(node, ast.FunctionDef) and node.name == 'computed_mutation')
    strings = {node.targets[0].id: node.value.value for node in test.body
               if isinstance(node, ast.Assign) and isinstance(node.value, ast.Constant)}
    return {'main.phs': strings['main'], 'api.phs': strings['api']}


def verify(program, cases):
    for count, expected in enumerate(cases):
        seen = run(program, *(['arg'] * count))
        assert (seen.returncode, seen.stdout, seen.stderr) == expected, (count, seen)


def project(work, name, files):
    path = work / name
    path.mkdir()
    for file, text in files.items():
        (path / file).write_text(text)
    (path / 'module.json').write_text(json.dumps({
        'name': name, 'general_api': True, 'sources': list(files),
    }))
    return path


def qualify(stage, work, native, native_paths, native_readonly):
    work.mkdir()
    launcher = stage / 'scpp'
    published = project(work, 'published_computed_mutation', published_sources())
    paths = project(work, 'paths', {'main.phs': (HERE / 'mutation_paths.phs').read_text()})
    field_source = (HERE / 'readonly_update.phs').read_text()
    readonly = project(work, 'readonly_update', {'main.phs': field_source})
    field_cases = ((0, b'6', b''),)
    for name, contents in (
        ('readonly_replace', field_source.replace('$holder->value->{"leaf"} += 2;', '$holder->value = $alias;')),
        ('readonly_mixed', field_source.replace('dynamic', 'mixed').replace('->{"leaf"}', '["leaf"]')),
    ):
        denied = project(work, name, {'main.phs': contents})
        result = run(launcher, 'check', denied)
        assert result.returncode == 1 and b'Cannot modify readonly property value' in result.stderr, result
    verify(native, PUBLISHED_CASES)
    verify(native_paths, PATH_CASES)
    verify(native_readonly, field_cases)
    for mode, flags in [('debug', ()), ('release', ('--release',))]:
        for app, cases in ((published, PUBLISHED_CASES), (paths, PATH_CASES), (readonly, field_cases)):
            built = run(launcher, 'build', *flags, app)
            assert (built.returncode, built.stderr) == (0, b''), built
            manifest_path = app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
            manifest = json.loads(manifest_path.read_text())
            assert manifest['format'] == 'scpp-llvm-text-v1', manifest
            assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
            verify(Path(built.stdout.decode().strip()), cases)
    print('Five native-matched computed mutation outcomes passed in both installed modes.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('stage', 'work', 'native', 'native_paths', 'native_readonly'):
        parser.add_argument(name, type=Path)
    qualify(*(path.resolve() for path in vars(parser.parse_args()).values()))
