"""Run against installed release and sanitized collection SDKs in WORK."""
from pathlib import Path
import sys
import tempfile

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'standard_collections'))
from fields import clients
from run import execute

SOURCE = '''
function in_collections():int {
    $node ?Simple = new Simple();
    $node->n = 42;
    $watch = weak($node);
    $rows vector<Simple> = [$node];
    $map hash<Simple,string> = ["k" => $node];
    $node = null;
    $rows->clear();
    if (lock($watch)->n !== 42) {return 31;}
    $map->clear();
    if (lock($watch) !== null) {return 32;}
    return 0;
}
if (in_collections() !== 0) {return 33;}
'''


def snapshot(folder):
    return {p.relative_to(folder): p.read_bytes() for p in (folder / 'gen').rglob('*')
            if p.suffix in ('.ll', '.cpp')}


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='ownership-', dir=work))
    original = (HERE / 'main.phs').read_text().replace('return publication();', SOURCE + 'return publication();')
    edited = original.replace('class Simple {', 'class Simple { public int $extra;')
    for client, san in clients(work, trial):
        def check(name, source):
            out, report, paths = client.build(name, source, helpers=[('marker.phs', (HERE / 'marker.phs').read_text())])
            execute(out / 'bin/program', 'B2RXD1B1Y')
            units = snapshot(out)
            assert units and (client.target != 'llvm' or all(p.suffix == '.ll' for p in units))
            return out, report, paths, units

        first = check('warm', original)[3]
        assert check('warm', original)[3] == first
        changed = check('warm', edited)[3]
        assert changed != first and changed == check('clean', edited)[3]
        out, report, paths, restored = check('warm', original)
        assert restored == first
        if san:
            client.sanitize(out, paths, san, 'B2RXD1B1Y')
        print(client.name, 'installed ownership, no-op, layout edit, clean and restored')


if __name__ == '__main__':
    main()
