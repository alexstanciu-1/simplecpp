"""K-B checked writes. Run from the checkout with the SDK publications in fields.py.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/boxed_compounds.py WORK --sanitize
"""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients
from run import TARGETS, TESTS


INVALID = """
function change_kind(mixed &$v): float { $v = 99; return 1.5; }
$m mixed = 2;
try { $m += change_kind($m); }
finally { echo (int)$m; }
return 0;
"""
MISSING = """
function forbidden():int { echo "!"; return 2; }
$x mixed = ["entry" => 1];
$x["missing"] += forbidden();
return 0;
"""
EXPECTED = "6:6\n9:11:1\nabc:xyz\n7:7\n13:25\n2:6:5\n"


def main():
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='boxed-compounds-', dir=root))
    direct = (TESTS / 'boxed_compounds.phs').read_text()
    programs = {'direct': direct, 'missing': MISSING, 'mixed': INVALID, 'dynamic': INVALID.replace('mixed', 'dynamic')}
    for target in TARGETS:
        label, rows = census(work, programs, 'production', target, None)
        assert rows['direct'] == ['run', 0, EXPECTED.encode().hex(), ''], rows
        assert rows['missing'] == ['run', 1, '', b'boxed_missing_key\n'.hex()], rows
        for kind in ('mixed', 'dynamic'):
            assert rows[kind] == ['run', 1, b'99'.hex(), b'boxed_scalar_kind\n'.hex()], rows
        print(label, 'checked writes and failure ordering passed', flush=True)
    source = direct.rstrip().removesuffix('return 0;') + (TESTS / 'boxed_compounds_collections.phs').read_text()
    for client, sanitized in clients(root, work):
        expected = EXPECTED + '9:9:3\n'
        out, _, paths = client.check('compounds', source, expected)
        if sanitized:
            client.sanitize(out, paths, sanitized, expected)
        print(client.name, 'checked direct and collection updates passed', flush=True)


if __name__ == '__main__':
    main()
