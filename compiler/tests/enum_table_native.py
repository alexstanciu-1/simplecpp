"""Member enum tables preserve nominal cases and order through edits, and have static read-only storage."""
from pathlib import Path
import re
import subprocess
import sys
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

KIND = 'enum Kind:int {case first=7; case next=11;}'
OWNER = '''final class Owner {
    private const fixed_array<Kind,3> PICKS = [Kind::next, Kind::first, Kind::next];
    public static function pick(int $i):Kind {return self::PICKS[$i];}
}'''
GROUP = '''enum Group:int {
    case x=32; case y=8;
    public const fixed_array<Group,2> ITEMS = [self::y,self::x];
}'''
READ = 'function pick_group(int $i):Group {return Group::ITEMS[$i];}'
MAIN = '''echo enum_name(Owner::pick(0)),enum_value(Owner::pick(1)),enum_name(Owner::pick(2));
foreach (Group::ITEMS as $i => $g) {echo $i,enum_name($g),enum_value($g);}
return 8;'''

with TemporaryDirectory() as work:
    root = Path(work)
    expected = b'next7next0y81x32'
    sources = dict(kind=KIND, owner=OWNER, group=GROUP, reader=READ, main=MAIN)
    edits = [
        (None, None, expected),
        ('kind', KIND.replace('first=7', 'first=127'), b'next127next0y81x32'),
        ('kind', KIND.replace('first', 'missing'), 'Unknown enum case'),
        ('kind', KIND, expected),
        ('owner', OWNER.replace('Kind,3','Kind,2'), 'extent'),
        ('owner', OWNER.replace('Kind::first','Group::x'), 'Expected a case of Kind'),
        ('owner', OWNER, expected),
        ('main', 'foreach (Group::ITEMS as &$g) {} return 8;', 'Writable foreach'),
        ('main', 'Group::ITEMS[0] = Group::x; return 8;', None),
        ('main', 'echo Owner::PICKS[0]; return 8;', 'private constant'),
        ('main', MAIN, expected),
    ]
    # The full set rebuilds five native executables. The default retains cross-file failure/recovery.
    if '--full' in sys.argv:
        edits.extend([
            ('group', GROUP.replace('self::y,self::x', 'self::x,self::y'), b'next7next0x321y8'),
            ('group', GROUP, expected),
        ])
    else:
        edits = [edits[0], edits[2], edits[3], edits[7], edits[8], edits[-1]]
    revisions(root, 'php', sources, edits)
    units = root / 'php-out/units'
    for name in ('PICKS', 'ITEMS'):
        cpp = next(p for p in units.rglob('*.cpp') if name in p.read_text() and
                   ('pick_group_' if name == 'ITEMS' else 'scpp_table_Owner') in p.read_text())
        native = root / 'php-native-0'
        graph = (native / 'build.ninja').read_text()
        obj = native / re.search(r'^build (\S+\.o): compile ' + re.escape(str(cpp)) + r' ', graph, re.M)[1]
        sections = subprocess.check_output(['readelf', '-SW', obj], text=True)
        assert any('.rodata.' in row and 'scpp_table_' in row and name in row
                   for row in sections.splitlines()), sections
        assert '.init_array' not in sections, sections
