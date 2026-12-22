"""Owned callable element delivery, using the installed SDK layout in fields.py.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/owned_elements.py WORK --sanitize
"""
from pathlib import Path
import sys
import tempfile

from fields import clients
from run import execute

SOURCE = r'''
function show_mixed(mixed $row): string { return (string)$row; }
function first(vector<string> $row): string { return $row[0]; }
function replace(hash<function<int(int)>,string> &$ops): int {
    $ops["a"] = fn($n) => $n + 10;
    return 2;
}

$callback function<string(mixed)> = show_mixed(...);
$map hash<function<string(mixed)>,string> = ["k" => $callback];
$value mixed = 11;
if ($map["k"]($value) !== "11") { return 1; }

$items vector<function<string(vector<string>)>> = [first(...)];
$rows hash<function<string(vector<string>)>,string> = ["read" => $items[0]];
$row vector<string> = ["value beyond inline string capacity"];
$read = $rows["read"];
$rows->clear();
if ($read($row) !== $row[0] || $items[0]($row) !== $row[0]) { return 2; }

$ops hash<function<int(int)>,string> = ["a" => fn($n) => $n + 1];
$copy = $ops;
if ($ops["a"](replace($ops)) !== 3 || $ops["a"](2) !== 12 || $copy["a"](2) !== 3) { return 3; }
$seed int = 7;
$values vector<function<int(int)>> = [];
$values[] = fn($x) => $x + $seed;
$seed = 19;
$held = $values[0];
$values[0] = fn($x) => $x;
if ($held(1) !== 8 || $values[0](1) !== 1) { return 4; }
function key_once(int &$calls): string { $calls++; return "a"; }
function erase_outer(vector<hash<function<int(int)>,string>> &$rows): string {
    $rows->clear();
    return "a";
}

$missing function<int(int)>;
$copy["missing"] = $missing;
$values[] = $missing;
if (!isset($copy["a"]) || isset($copy["missing"]) || isset($copy["missing key beyond the inline length"])) { return 5; }
if (!isset($values[0]) || isset($values[1]) || isset($values[-1]) || isset($values[2])) { return 6; }
$nested vector<hash<function<int(int)>,string>> = [$copy];
$calls int = 0;
if (isset($nested[2][key_once($calls)]) || !isset($nested[0][key_once($calls)]) || $calls !== 1) { return 7; }
if (isset($nested[0][erase_outer($nested)]) || count($nested) !== 0) { return 8; }

$seen int = 0;
foreach ($ops as $name => $run) {
    $ops[$name] = fn($x) => $x;
    $seen += $run(1);
}
foreach ($items as $item) {
    if ($item($row) !== $row[0]) { return 9; }
}
if ($seen !== 11 || $ops["a"](1) !== 1) { return 10; }
echo "ok";
'''


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='elements-', dir=work))
    for client, sanitized in clients(work, trial):
        client.build('borrowed', '$n int=1; $items vector<function<int(int)>>=[]; $items[]=function(int $v) use (&$n):int { return $v+$n; };',
                     error='Owned callable cannot erase a borrowed environment')
        client.build('wrong', '$f function<int(int)>=fn($v)=>$v; $items hash<function<string(int)>,string>=["x"=>$f];',
                     error='Expected exact callable signature')
        out, _, paths = client.build('owned', SOURCE)
        execute(out / 'bin/program', 'ok')
        if sanitized:
            client.sanitize(out, paths, sanitized, 'ok')
        _, report, _ = client.build('owned', SOURCE)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        print(client.name, 'owned callable elements passed', flush=True)


if __name__ == '__main__':
    main()
