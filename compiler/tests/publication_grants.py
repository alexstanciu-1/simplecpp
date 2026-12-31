"""Run after the Clang preset has produced native-layout facts. All publication is isolated."""
import copy
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]
ENV = dict(os.environ, XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified')


def run(*arguments):
    subprocess.run(['php', *arguments], check=True, env=ENV, cwd=ROOT, timeout=15)


def artifacts(folder):
    return {path.relative_to(folder): path.read_bytes() for path in folder.rglob('*') if path.suffix in ('.cpp', '.hpp')}


def verify(work):
    compiler = work / 'compiler'
    shutil.copytree(ROOT / 'compiler', compiler, ignore=shutil.ignore_patterns('tests', 'generated', '__pycache__'))
    (work / 'tools').symlink_to(ROOT / 'tools', target_is_directory=True)
    (work / 'runtime').symlink_to(ROOT / 'runtime', target_is_directory=True)
    build = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else ROOT / 'build/clang'
    layout = build / 'native-layout'
    original = json.loads((ROOT / 'runtime/metadata/runtime.json').read_text())
    metadata = work / 'metadata.json'
    generated = compiler / 'generated'
    for phase in ('full', 'removed', 'restored'):
        profile = copy.deepcopy(original)
        if phase == 'removed':
            profile['vector']['access_contracts'].remove('python_index_read')
            del profile['compiler']['collection_literal_defaults']['php']['list']
        metadata.write_text(json.dumps(profile))
        run(ROOT / 'tools/api_generator/generate.php', 'emit-compiler', metadata,
            build / 'runtime-publication.json', layout / 'facts.json', layout / 'context.json', generated)
        run(Path(__file__).with_suffix('.php'), compiler, phase)
        current = (generated / 'types/vectors.php').read_bytes()
        if phase == 'full':
            baseline = current
            app = work / 'app'
            recovered = artifacts(app / 'out')
            if not recovered or recovered != artifacts(app / 'fresh-3') or recovered != artifacts(app / 'fresh-0'):
                raise RuntimeError('Restored authored grant differs from fresh output')
        elif (current == baseline) != (phase == 'restored'):
            raise RuntimeError(f'Unexpected vector publication during {phase}')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-grants-') as scratch:
        verify(Path(scratch))
