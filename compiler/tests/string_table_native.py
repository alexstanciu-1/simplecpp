"""Verify the port's actual ENVIRONMENT declaration against PHP and inspect its native storage."""
import json
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from collection_goal_native import check_static_table, revisions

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
    check_static_table(work / 'php-native-0', 'ENVIRONMENT')


if __name__ == '__main__':
    with TemporaryDirectory() as work:
        prove(Path(work))
