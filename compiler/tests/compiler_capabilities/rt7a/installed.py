"""Supply WORK/sdk-{cpp,llvm} publications. Exercise installed clients without runtime sources."""
from pathlib import Path
import sys
import tempfile

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'standard_collections'))
from fields import clients
from run import execute

work = Path(sys.argv[1]).resolve()
payload = (HERE / 'payload.phs').read_text()
edited = payload.replace('public int $value;', 'public int $extra; public int $value;')
source = (HERE / 'main.phs').read_text().replace('return 0;', '$v vector<int> = [17]; return $v[0] - 17;')
with tempfile.TemporaryDirectory(dir=work) as folder:
    for client, _ in clients(work, Path(folder)):
        def check(name, text, noop=False):
            out, report, _ = client.build(name, source, helpers=[('payload.phs', text)])
            execute(out / 'bin/program', 'D1D2D4')
            if noop:
                assert not report['rebuilt'] and not report['native'].get('linked')
            units = {p.relative_to(out / 'gen'): p.read_bytes() for p in (out / 'gen').rglob('*')
                     if p.suffix in ('.ll', '.cpp')}
            assert units and (client.target != 'llvm' or all(p.suffix == '.ll' for p in units))
            return units

        first = check('warm', payload)
        assert check('warm', payload, noop=True) == first
        changed = check('warm', edited)
        assert changed != first and changed == check('clean', edited)
        assert check('warm', payload) == first
        print(client.name, 'unique layout edit and restoration passed')
