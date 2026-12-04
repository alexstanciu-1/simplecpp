"""Execute a property-only record and binary filesystem round trip through LLVM."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

root = Path(__file__).resolve().parents[2]
php, clang, facts, filesystem, runtime = sys.argv[1:]
with tempfile.TemporaryDirectory() as folder:
    work = Path(folder)
    app = work / "app"
    app.mkdir()
    (app / "module.json").write_text(json.dumps({"dependencies": {"runtime": {"modules": ["filesystem"]}}}))
    (app / "value.phs").write_text(r'''
struct Label {
    public string $text = "A\0B";
}
function revise(Label $value): Label {
    $value->text = "new";
    return $value;
}
''')
    (app / "shared.phs").write_text(r'''
function relabel(shared<Label> $label): shared<Label> {
    if ($label === null) { return $label; }
    $label->text = "shared\0result";
    return $label;
}
function apply_label(Label $source, shared<Label> $target): void {
    $target->text = $source->text;
}
function replace_label(shared<Label> $label): shared<Label> {
    $label = new Label();
    return $label;
}
function make_label(): shared<Label> {
    $local = new Label();
    return relabel($local);
}
''')
    (app / "main.phs").write_text(r'''
class Ledger {
    public static int $count = 3;
    public int $total = 1;
}
$ledger = new Ledger();
$alias = $ledger;
$alias->total = 8;
$alias->total++;
if ($ledger->total !== 9) { return 16; }
--$ledger->total;
$counter int = 0;
--$counter;
if ($counter !== -1) { return 17; }
$counter++;
if ($counter !== 0) { return 18; }
Ledger::$count = Ledger::$count + 1;
if ($ledger->total !== 8 || Ledger::$count !== 4) { return 1; }
$label Label;
$changed Label = revise($label);
if ($changed->text !== "new" || $label->text !== "A\0B") { return 2; }
$empty shared<Label>;
$absent = relabel($empty);
if ($absent !== null) { return 9; }
if (cli_argc() > 1) { echo $absent->text; return 15; }
$shared = new Label();
$returned = relabel($shared);
if ($shared !== $returned || $shared->text !== "shared\0result") { return 10; }
$replacement = replace_label($shared);
if ($replacement === $shared || $shared->text !== "shared\0result") { return 13; }
$shared = null;
if ($returned->text !== "shared\0result") { return 11; }
apply_label($label, $replacement);
if ($replacement->text !== "A\0B") { return 14; }
$created = make_label();
if ($created === $returned || $created->text !== $returned->text) { return 12; }
if (!mkdir("in") || mkdir("in")) { return 3; }
if (file_put_contents("in/a", "old") !== 3 || file_put_contents("in/a", $label->text) !== 3) { return 4; }
if (!copy("in/a", "in/b") || !rename("in/b", "in/c") || !rename("in", "out")) { return 5; }
$names vector<string> = scandir("out");
if (count($names) !== 2 || $names[0] !== "a" || $names[1] !== "c") { return 6; }
$bytes string = file_get_contents("out/c");
echo $bytes;
if (rmdir("out") || !unlink("out/a") || !unlink("out/c") || !rmdir("out")) { return 7; }
if (isset(file_get_contents("out/c")) || isset(scandir("out"))) { return 8; }
return 0;
''')
    ir = work / "ir"
    subprocess.run([php, root / "compiler/main.php", "llvm", "project", app, facts, ir], check=True, stdout=subprocess.DEVNULL)
    exe = work / "run"
    subprocess.run([clang, "-w", "-stdlib=libc++", *ir.glob("*.ll"), filesystem, runtime, "-o", exe], check=True)
    result = subprocess.run([exe], cwd=work, capture_output=True)
    assert (result.returncode, result.stdout, result.stderr) == (0, b"A\0B", b""), result
    assert not (work / "out").exists() and not (work / "in").exists()
    failed = subprocess.run([exe, "empty-owner"], cwd=work, capture_output=True)
    assert (failed.returncode, failed.stdout, failed.stderr) == (1, b"", b"ownership_empty_access\n"), failed
