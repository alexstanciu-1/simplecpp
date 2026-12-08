"""Verify the port's actual ENVIRONMENT declaration against PHP and inspect its native storage."""
import json
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

ROOT = Path(__file__).resolve().parents[2]


def prove(work):
    port = (ROOT / 'compiler-scpp/host/qualification.phs').read_text()
    declaration = re.search(r'private const fixed_array<string,\d+> ENVIRONMENT = \[.*?\];', port, re.S)[0]
    php = r'''require 'compiler/host/qualification.php';
        echo json_encode((new ReflectionClass(scpp\compiler\Qualification_Cache::class))->getConstant('ENVIRONMENT'));'''
    values = json.loads(subprocess.check_output(['php', '-r', php], cwd=ROOT))
    source = ('class Qualification { ' + declaration +
              ' public static function at(int $key):string {return self::ENVIRONMENT[$key];}'
              ' public static function visit():void {foreach (self::ENVIRONMENT as $i => $s) {echo $i,$s;}} }')
    expected = ''.join(str(index) + value for index, value in enumerate(values)).encode()
    main = 'Qualification::visit(); echo Qualification::at(1); return 8;'
    revisions(work, 'php', {'main': main, 'qualification': source}, [
        (None, None, expected + values[1].encode()),
        ('main', 'echo Qualification::ENVIRONMENT[0]; return 8;', 'private'),
        ('main', main, expected + values[1].encode()),
        ('qualification', source.replace("'CPATH'", '42'), 'String table requires string literals'),
        ('qualification', source, expected + values[1].encode()),
    ])
    units = work / 'php-out/units'
    cpp = next(p for p in units.rglob('*.cpp') if 'inline constexpr std::array<std::string_view, 11>' in p.read_text())
    native = work / 'php-native-0'
    graph = (native / 'build.ninja').read_text()
    obj = native / re.search(r'^build (\S+\.o): compile ' + re.escape(str(cpp)) + r' ', graph, re.M)[1]
    sections = subprocess.check_output(['readelf', '-SW', obj], text=True)
    assert any('scpp_table_' in row and 'ENVIRONMENT' in row for row in sections.splitlines()), sections
    assert '.init_array' not in sections, sections


if __name__ == '__main__':
    with TemporaryDirectory() as work:
        prove(Path(work))
