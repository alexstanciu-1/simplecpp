"""PHP file signatures, ordered application and invocation-local initialization."""
import argparse
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import guard, revisions
from application_vectors_native import measure
from entry_probe import raw_entry

TOTAL = 'function helper():int {return 10;} include as (int $a, int $b): int; return $a * helper() + $b;'
SETUP = '''include as (int $n): void;
echo "S",$n;
if ($n === 1) {throw new Exception("retry");}
'''
MAIN = '''function failArg():int {echo "F"; throw new Exception("argument");}
function mark(int $n):int {echo "A",$n; return $n;}
$r = require __DIR__ . '/total.phs', mark(3), mark(4);
echo "R",$r;
try {require_once 'setup.phs', failArg();} catch (Exception $e) {echo "X";}
try {require_once 'setup.phs', mark(1);} catch (Exception $e) {echo "C";}
require_once 'setup.phs', mark(2);
require_once './setup.phs', mark(9);
return 8;'''

if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--quick', action='store_true')
    quick = parser.parse_args().quick
    output = b'A3A4R34FXA1S1CA2S2'
    with TemporaryDirectory() as work:
        sources = {'total': TOTAL, 'setup': SETUP, 'main': MAIN, 'empty': '', 'init': 'function init():void {echo "I";}'}
        edits = [
            (None, None, output),
            ('setup', 'include as (int $n): int; return $n;', 'requires a void file body'),
            ('setup', SETUP, output),
            ('setup', SETUP.replace('int $n', 'string $n'), 'conversion'),
            ('setup', SETUP, output),
            ('main', """async function nextArg():int {await async_sleep_ms(1); echo "A"; return 2;}
                      async function run():int {
                          require_once 'setup.phs', await nextArg();
                          require_once 'setup.phs', await nextArg();
                          return 8;
                      }
                      return async_wait(run());""", b'AS2'),
            ('main', MAIN.replace("return 8;", "$i=0; for (require_once 'setup.phs',mark(7); $i<2; require_once 'setup.phs',mark(8)) {$i++;} return 8;"), output),
            ('main', MAIN, output),
            ('total', 'echo 1; ' + TOTAL, 'must precede the first executable statement'),
            ('total', TOTAL, output),
            ('main', 'include as ():void;', 'cannot be the application entry'),
            ('main', MAIN, output),
            ('setup', 'include as (int $n): void; include as ():void;', 'Duplicate include as'),
            ('setup', SETUP, output),
            ('main', MAIN.replace("return 8;", "require_once 'empty.phs'; require 'init.phs'; init(); return 8;"), output + b'I'),
            ('main', MAIN, output),
            ('init', 'echo "I";', 'Top-level executable statements'),
            ('main', MAIN.replace("return 8;", "require 'init.phs'; return 8;"), output + b'I'),
            ('init', '', output),
            ('main', MAIN, output),
            ('total', None, 'Missing selected file body'),
            ('total', TOTAL, output),
        ]
        # The full native edit sequence exceeds three seconds in isolation. Keep
        # invocation lifetime, ordered execution and signature recovery in the fast case.
        revisions(Path(work), 'php', sources, edits[:3] if quick else edits)

        # A persistent worker can enter the same program twice within one OS process.
        out = Path(work) / 'php-out'
        entry = out / 'entry.cpp'
        entry.write_text(raw_entry(entry.read_text()) + '\nint main() { if (tested_entry() != 8) return 1; return tested_entry(); }\n')
        measure(out, Path(work) / 'repeat-entry', output * 2)

        if not quick:
            # The inner call must fail before evaluating its argument. Both
            # attempts refer to the same file despite originating in different units.
            guard(Path(work), 'php', 'recursive', "require_once 'recursive.phs', 1; return 8;",
                  error='Recursive require_once', expected_stdout=b'R',
                  support_sources={'recursive.phs': """include as (int $n):void;
                  function nestedArg():int {echo "bad"; return 2;}
                  echo "R"; require_once 'recursive.phs', nestedArg();"""})
