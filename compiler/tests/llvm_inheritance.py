"""Grow a cross-unit base layout and run the original derived and caller objects."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive = sys.argv[1:]
compiler = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work / "app"
    app.mkdir()
    (app / "module.json").write_text("{}")
    base = app / "base.phs"
    base.write_text('interface Caption { public function caption(string $suffix): string; }\n'
                    'function render(Caption $item): string { return $item->caption("!"); }\n'
                    'class Ledger { public function __destruct() { echo "B", $this->tax(); } public int $price = 7; public function __construct(int $amount = 7) { $this->price = $amount; echo $this->tax(); } public virtual function tax(): int { return $this->price + 1; } }\n'
                    'function measure(Ledger $item): int { return $item->tax(); }\n')
    (app / "derived.phs").write_text('class Tag { public int $id; public function __destruct() { echo "T", $this->id; } } struct Stamp { public function __construct() { echo "S"; } } class Inherited extends Ledger { public Stamp $stamp; } class Account extends Inherited implements Caption { public function __destruct() { echo "D", $this->tax(); } public function __construct(int $amount = 7) { parent::__construct($amount); $this->first = new Tag(); $this->first->id = 1; $this->second = new Tag(); $this->second->id = 2; echo "A"; if ($amount === 0) { echo 1 / $amount; } } public string $code = "x"; public Tag $first; public Tag $second; public override function caption(string $suffix): string { return $this->code . $suffix; } public override function tax(): int { return parent::tax() + 2; } public static function seed(): int { return 11; } }\n')
    (app / "main.phs").write_text('''$item = new Account();
$view Ledger = $item;
$typed = object_cast($view, Account::class);
echo $typed === $item ? "I" : "?", $view instanceof Caption ? "C" : "?";
echo measure($item), $item->code;
$item->price = Account::seed();
$item->code = "x2";
echo measure($item), render($item);
return 0;
''')
    ir = work / "modules"
    previous = {}
    objects = {}
    for step, expected in (("cold", {"main", "base", "derived"}), ("layout", {"base"}), ("noop", set()), ("failure", {"main"})):
        if step == "layout":
            base.write_text(base.read_text().replace("= 7;", '= 7; public string $extra = "spare";'))
        if step == "failure":
            caller = app / "main.phs"
            caller.write_text('echo "start";' + caller.read_text().replace("new Account()", "new Account(0)"))
        report = json.loads(subprocess.check_output([php, compiler / "main.php", "llvm", "project", app, facts, ir]))
        rebuilt = set()
        for key, path in report["modules"].items():
            unit = Path(key).stem
            contents = Path(path).read_bytes()
            if contents != previous.get(unit):
                previous[unit] = contents
                obj = work / (unit + ".o")
                objects[unit] = obj
                subprocess.run([clang, "-w", "-c", path, "-o", obj], check=True)
                rebuilt.add(unit)
        assert rebuilt == expected, (step, rebuilt, report)
        exe = work / "run"
        if rebuilt:
            subprocess.run([clang, "-stdlib=libc++", *objects.values(), archive, "-o", exe], check=True)
        run = subprocess.run([exe], capture_output=True)
        expected_run = ((1, b"start1SAT2T1B1", b"division_by_zero\n") if step == "failure"
                        else (0, b"8SAIC10x14x2!D14T2T1B12", b""))
        assert (run.returncode, run.stdout, run.stderr) == expected_run, run
