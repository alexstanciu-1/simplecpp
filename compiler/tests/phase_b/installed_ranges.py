"""BQ05 keep a single compiler resident while an installed callee changes its range."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
from tempfile import TemporaryDirectory

from support import verified_units

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'generic_operations'))
from range_exports import BASE, INPUTS


def verify(work, sdk):
    env = dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    config = work / 'config.json'
    config.write_text(json.dumps(dict(runtime_provider='runtime_2', cxx='clang', flags=['-O0'])))
    facts = sdk / 'compiler/metadata/linux-x86_64.json'
    lib = work / 'base'
    lib.mkdir()
    (lib / 'module.json').write_text(json.dumps(dict(name='base', kind='library', sources=['ops.phs'])))
    package = work / 'installed'
    for value in (7, 200):
        (lib / 'ops.phs').write_text(BASE.replace('200', str(value)))
        generated = work / f'producer-{value}'
        subprocess.run(['php', sdk / 'compiler/main.php', 'build', lib, facts, generated, package, config, '--ir-llvm'],
                       env=env, stdout=subprocess.DEVNULL, check=True, timeout=30)
        for file in generated.rglob('*.ll'):
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', file], check=True, timeout=20)
        shutil.copyfile(package / 'module.json', work / f'{value}.json')
    shutil.rmtree(lib)
    subprocess.run(['php', Path(__file__).with_suffix('.php'), work, sdk], env=env,
                   input=INPUTS + r'return (int)Values\first($s);', text=True, check=True, timeout=60)
    original = verified_units(work / 'fresh-0')
    assert original == verified_units(work / 'fresh-2')
    assert original != verified_units(work / 'resident')
    for edit, code in ((0, 7), (2, 7), (3, 0)):
        folder = work / f'fresh-{edit}'
        manifest = json.loads((folder / 'llvm-manifest.json').read_text())
        exe = work / 'consumer'
        subprocess.run(['clang-18', *folder.glob('llvm-*.ll'), *manifest['link_inputs'], '-o', exe],
                       check=True, timeout=30)
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (code, b'', b''), result
    print('Installed 7, rejected 200, restored 7 and retired the final demand')


if __name__ == '__main__':
    with TemporaryDirectory(prefix='installed-ranges-') as tmp:
        verify(Path(tmp), Path(sys.argv[1]).resolve())
