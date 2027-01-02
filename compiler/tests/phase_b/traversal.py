"""BQ03 baseline. Publication identity alone cannot measure convention attempts."""
from pathlib import Path
import os
import subprocess
import sys
from tempfile import TemporaryDirectory

from support import run_case, verified_units


def main(sdk: Path) -> None:
    with TemporaryDirectory(prefix='phase-b-edits-') as tmp:
        work = Path(tmp)
        subprocess.run(['php', Path(__file__).with_suffix('.php'), work, sdk],
                       env=dict(os.environ, XDEBUG_MODE='off'), check=True, timeout=60)
        for edit, calls in ((0, 2), (1, 100), (3, 100)):
            units = verified_units(work / f'fresh-{edit}')
            ir = '\n'.join(units.values())
            for name, count in (('twice', 1), ('relay', calls)):
                definition = f'define i64 @fn_g.{name}('
                if (units['app/types.phs'].count(definition) != 1 or ir.count(definition) != 1
                        or ir.count(f'call i64 @fn_g.{name}(') != count
                        or f'_generic_internal_{len(name)}_{name}_' in ir):
                    raise AssertionError((edit, name, count))
        model = (work / 'app/types.phs').read_text()
        many = (work / 'app/main.phs').read_text()
        run_case(sdk, model + many, '4|260' * 50)
        print('2 and 100 calls, failed edit and recovery matched fresh LLVM. 100 calls executed.')


if __name__ == '__main__':
    main(Path(sys.argv[1]))
