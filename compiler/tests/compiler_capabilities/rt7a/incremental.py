"""Cross a unique representation boundary and compare retained IR and executables with clean builds."""
from pathlib import Path
import sys
import tempfile

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parents[1] / 'retention'))
from llvm_native import Build
from llvm_executor import configure

source = (HERE / 'main.phs').read_text().split('function replace_case')[0]
payload = (HERE / 'payload.phs').read_text().split('struct Ticket')[0]
entry = source + 'echo unique_case(19); return 0;'
escaped = entry.replace('new Cell()', 'factory()') + 'function factory():unique<Cell> {return new Cell();}'
with tempfile.TemporaryDirectory() as work:
    for arm in ('clang', 'threaded'):
        b = Build(Path(work) / arm, {'main.phs': entry, 'payload.phs': payload})
        try:
            configure(b, arm)
            for text in (entry, escaped, entry):
                (b.app / 'main.phs').write_text(text)
                b.check(19, fresh=True)
                b.check(19, 0, False)
                ir = ''.join(p.read_text() for p in b.out.rglob('*.ll'))
                assert ('@scpp_owner_direct_value(' in ir) == (text == entry)
        finally:
            b.close()
        print(arm, 'clean, retained, no-op, escaping and restored unique passed')
