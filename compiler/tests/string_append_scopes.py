"""Ordered string operands, conditional execution and temporary owner cleanup at an append."""
import tempfile
from pathlib import Path
from collection_goal_native import revisions

functions = r'''
class Token {
    public function __destruct() { echo "D"; }
}
function consume(Token $first, string $next): string { echo "C"; return $next; }
function replace_input(string &$input): string { echo "M"; $input = "changed"; return "!"; }
function suffix(): string { echo "R"; return "R"; }
function fail(): string { echo "F"; throw new Exception("failed"); }
function reset_target(vector<string> &$target): string { $target = ["seed"]; return "reset"; }
function flag(): ?bool { echo "B"; return false; }
'''

body = r'''
$cells vector<string> = [];
$text = "original";
$cells[] = $text . replace_input($text);
$cells[] = '"' . str_replace('"', '""', "A\0\"B") . '"';
$cells[] = consume(new Token(), "x") . suffix();
if (false) { $cells[] = "" . fail(); }
try { $cells[] = consume(new Token(), fail()) . suffix(); }
catch (Exception $e) { echo "E"; }
$other vector<string> = ["old"];
$other[] = reset_target($other) . "!";
echo $other[0], $other[1];
echo (int)(flag() === false), count($cells), $cells[0], $text, $cells[1], $cells[2];
return 8;
'''
with tempfile.TemporaryDirectory(prefix='scpp-string-append-scopes-') as tmp:
    revisions(Path(tmp), 'php', {'ops': functions, 'main': body},
              [(None, None, b'MCDRFDEseedreset!B13original!changed"A\0""B"xR')])
    unit = next((Path(tmp) / 'php-out/units').rglob('main.cpp'))
    emitted = unit.read_text()
    assert '.append(' in emitted and 'fn_replace_input(' in emitted
    assert emitted.count('= fn_flag();') == 1, emitted
