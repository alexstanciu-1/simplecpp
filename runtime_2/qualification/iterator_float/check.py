"""Qualify direct and foreach consumers of method-backed iterators on LLVM 2."""

import argparse
import json
from pathlib import Path
import shutil
import subprocess


HERE = Path(__file__).resolve().parent
EXPECTED = (
    b'direct:-0|int:7|text:-3:iterator text stored outside the inline capacity|'
    b'fresh:-0|resume:2.5|exhausted:2.5|repeat:2.5|advance|iterator failure:17.25'
)


def run(*command):
    result = subprocess.run(command, capture_output=True, timeout=30)
    assert (result.returncode, result.stderr) == (0, b''), result
    return result.stdout


def verify(stage, work):
    work.mkdir()
    shutil.copyfile(HERE / 'main.phs', work / 'main.phs')
    (work / 'module.json').write_text(json.dumps({
        'name': 'iterator_float', 'general_api': True, 'sources': ['main.phs'],
    }))
    for mode, flags in (('debug', ()), ('release', ('--release',))):
        executable = Path(run(stage / 'scpp', 'build', work, *flags).decode().strip())
        assert run(executable) == EXPECTED, mode
        manifest = json.loads((work / '.scpp' / mode / 'compiler/generated/llvm-manifest.json').read_bytes())
        assert manifest['format'] == 'scpp-llvm-text-v1', manifest
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
        print(f'{mode}: direct next, signed zero, staged write-back and failure rollback passed.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    options = parser.parse_args()
    verify(options.stage.resolve(), options.work.resolve())
