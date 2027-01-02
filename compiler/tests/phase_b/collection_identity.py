"""BQ05 compare application and SDK owners across a retained method withdrawal."""
import os
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

from support import verified_units


def verify(work, sdk):
    env = dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    subprocess.run(['php', Path(__file__).with_suffix('.php'), work, sdk], env=env, check=True, timeout=60)
    for edit, output in [(0, '0|31'), (1, '77|31'), (3, '77|31'), (4, '0|31')]:
        folder = work / f'fresh-{edit}'
        units = verified_units(folder)
        owner = '5_class_internal_13_RuntimeVector' if edit in (1, 3) else '13_RuntimeVector'
        caller = units['main.phs']
        assert f'call i64 @fn_g.Q_{owner}_member_4_size(' in caller
        assert 'call i64 @fn_g.Q_13_RuntimeVector_member_2_at(' in caller
        exe = work / 'probe'
        subprocess.run(['clang-18', *folder.glob('llvm-*.ll'), '-o', exe], check=True, timeout=30)
        result = subprocess.run([exe], capture_output=True, text=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, output, ''), result
        print(edit, owner, output)


if __name__ == '__main__':
    with TemporaryDirectory(prefix='collection-identity-') as tmp:
        verify(Path(tmp), Path(sys.argv[1]).resolve())
