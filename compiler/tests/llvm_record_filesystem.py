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
class Rack { public shared<Label> $item; public weak<Label> $seen; }
function expired_label(): weak<Label> {
    $value = new Label();
    return weak($value);
}
class IndexBook { public hash<Label,string> $entries; }
struct Stamp {
    public int $sequence = 0;
    public function __construct(int $start = 12) { $this->sequence = $start; }
}
class Memo {
    public string $text = "";
    public function __construct(string $text, string $suffix = "!") { $this->text = $text . $suffix; }
}
struct Envelope { public Stamp $stamp; public Label $label; public float $rate = 3.5; public bool $open = true; public byte $code = 17; }
function ledger_copy(hash<Ledger,int> $items): hash<Ledger,int> { return $items; }
function replace_book(IndexBook &$book): string { $book = new IndexBook(); return "ok"; }
function revise(Label $value): Label {
    $value->text = "new";
    return $value;
}
''')
    (app / "shared.phs").write_text(r'''
function append_mark(string &$text):void {$text.="!";}
function append_result(string &$text):string {$text.="R";return $text;}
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
$envelope Envelope;
$envelope->label->text = "nested";
if ($envelope->label->text !== "nested") { return 19; }
$points hash<Label,int> = [-3=>$label];
$points[]=$label;
$second=$points;
$val=$second[0]; $val->text="edited"; $second[0]=$val;
if ($points[0]->text !== "A\0B" || $second[0]->text !== "edited") {return 40;}
$items hash<Ledger,int> = [2=>$ledger];
$other=ledger_copy($items); $item=$other[2]; $item->total=17;
if ($items[2]->total !== 17 || hash_get_or_null($other,4) !== null) {return 41;}
$ledgerNames hash<Ledger,string> = ["L"=>$ledger];
if (isset($ledgerNames["missing"]) || !isset($ledgerNames["L"])) {return 44;}
if (!hash_contains($ledgerNames,"L") || hash_get_or_null($ledgerNames,"L") !== $ledger) {return 42;}
if (!$other->remove(2) || count($other)!==0 || count($items)!==1) {return 43;}
$ledger->total=8;
$book = new IndexBook();
$book->entries["ok"] = $label;
$key string = "ok";
if (!$book->entries->has($key)) { return 20; }
$found = $book->entries[replace_book($book)];
if ($found->text !== "A\0B" || $book->entries->has("ok")) { return 21; }
$changed Label = revise($label);
if ($changed->text !== "new" || $label->text !== "A\0B") { return 2; }
if ($envelope->stamp->sequence !== 12) { return 34; }
$memo = new Memo(suffix:"?", text:str_repeat("A", 40));
if ($memo->text !== str_repeat("A", 40) . "?") { return 35; }
if (!$envelope->open || $envelope->rate !== 3.5 || (int)$envelope->code !== 17) { return 31; }
$envelope->rate = 4.5;
$envelope->open = false;
if ($envelope->open || $envelope->rate < 4.0) { return 32; }
$ownedLabel=new Label();
append_mark($ownedLabel->text);
if (append_result($ownedLabel->text)!=="A\0B!R" || $ownedLabel->text!=="A\0B!R") {return 45;}
$rack = new Rack();
if (!$rack->seen->is_empty()) { return 36; }
$rack->item = new Label();
$rack->seen = weak($rack->item);
if (lock($rack->seen) !== $rack->item) { return 37; }
$rack->item = null;
if (lock($rack->seen) !== null || $rack->seen->is_empty()) { return 38; }
$expired = expired_label();
if (lock($expired) !== null || $expired->is_empty()) { return 39; }
$empty shared<Label>;
$absent = relabel($empty);
if ($absent !== null) { return 9; }
if (cli_argc() > 2) {
    $envelope->label->text = "prefix" . $absent->text;
    return 22;
}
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
    partial = subprocess.run([exe, "partial", "assignment"], cwd=work, capture_output=True)
    assert (partial.returncode, partial.stdout, partial.stderr) == (1, b"", b"ownership_empty_access\n"), partial
