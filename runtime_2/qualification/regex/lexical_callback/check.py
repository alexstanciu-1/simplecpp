"""Qualify inferred lexical renderers at the installed regex owner boundary."""

import importlib.util
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys


HERE = Path(__file__).parent
spec = importlib.util.spec_from_file_location('regex_boxed_match_check', HERE.parent / 'boxed_match/check.py')
boxed_match = importlib.util.module_from_spec(spec)
spec.loader.exec_module(boxed_match)

SUFFIX = b'a captured heap string\0tail'
OUTPUT = b'direct!|A\0B!|subject|a' + SUFFIX + b'b|' + SUFFIX + b'|a' + SUFFIX + b'b'


def project(work, name, sources):
    root = work / name
    root.mkdir()
    for source in sources:
        shutil.copyfile(HERE / source, root / source)
    (root / 'module.json').write_text(json.dumps({
        'name': name, 'entry': sources[0], 'general_api': True, 'sources': sources,
        'dependencies': {'runtime': {'modules': ['regex']}},
    }))
    return root


def build(stage, project, profile, flags, pin, exports, expected=OUTPUT, timeout=10):
    check = boxed_match.check
    result = subprocess.run([stage / 'scpp', 'build', project, *flags], capture_output=True,
                            timeout=timeout, env={**os.environ, 'XDEBUG_MODE': 'off'})
    assert result.returncode == 0 and not result.stderr, result
    executable = Path(result.stdout.decode().strip())
    generated = project / '.scpp' / profile / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    assert not any(manifest['adapters'].values()), manifest
    catalog_root = stage / 'runtime_2'
    catalog = json.loads((catalog_root / 'module.json').read_bytes())
    regex = check.verified_archives(catalog_root / 'regex', pin)
    ambient = set()
    for module in catalog.get('defaults', []):
        root = catalog_root / catalog['modules'][module]
        selection = json.loads((root / 'module.json').read_bytes())
        ambient.update(check.verified_archives(root, selection['publication']))
    assert regex <= set(map(Path, manifest['link_inputs'])) <= regex | ambient
    ir = '\n'.join((generated / source).read_text() for source in manifest['sources'].values())
    assert all('@' + symbol + '(' in ir for symbol in exports)
    dependencies = check.invoke('readelf', '-d', executable)
    assert dependencies.returncode == 0 and b'[libc.so.6]' in dependencies.stdout, dependencies
    assert b'libc++' not in dependencies.stdout and b'libstdc++' not in dependencies.stdout, dependencies
    run = check.invoke(executable)
    assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), run
    return executable


def qualify(stage, work):
    work.mkdir()
    positive = project(work, 'lexical_regex', ['main.phs', 'subject.phs'])
    negative = project(work, 'borrowed_regex', ['borrowed.phs'])
    _, pin, metadata = boxed_match.package(stage)
    exports = [metadata['functions']['regex\\callback_scalar']['symbol']]
    for profile, flags in [('debug', ()), ('release', ('--release',))]:
        build(stage, positive, profile, flags, pin, exports)
        denied = boxed_match.check.invoke(stage / 'scpp', 'build', negative, *flags)
        assert denied.returncode == 1 and b'regex_replace_callback requires function<string(' in denied.stderr, denied
    print(f'Lexical renderers, prior destination and borrowed-environment denial passed in Debug and Release on {pin}.')


if __name__ == '__main__':
    qualify(*(Path(argument).resolve() for argument in sys.argv[1:]))
