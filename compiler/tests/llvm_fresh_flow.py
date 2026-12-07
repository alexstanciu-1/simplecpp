"""Control transfers, bitwise operations and short-circuiting across native units."""
from pathlib import Path
import tempfile
import os
import sys
from llvm_writable_revisions import revisions

os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
sys.argv[1:1] = ["--llvm", "all"]
provider = """
enum State: int { case Ready = 1; case Done = 2; }
function reset_value(int &$n): int { $n = 100; return 3; }
function observed(int &$calls, int $value): int { $calls++; return $value; }
function ready(int $n): bool { return $n > 0 && 16 / $n > 0; }
function classify(State $s): int {
    switch ($s) {
        case State::Ready: return 7;
        case State::Done: return 8;
        default: return 9;
    }
}
"""
entry = """
$calls int = 0;
$a = observed($calls, -2) ?: observed($calls, 10);
$b = observed($calls, 0) ?: observed($calls, 12);
if ($a !== -2 || $b !== 12 || $calls !== 3) { return 1; }
$n int = 0;
for ($i int = 0; $i < 5; $i++) {
    if ($i === 2) { continue; }
    $n += $i;
}
do { $n--; } while ($n > 6);
if (ready(0) || !ready($n)) { return 1; }
echo classify(State::Ready), ($n ^ 3), ($n % 4);
$n += reset_value($n);
echo $n;
return 8;
"""
with tempfile.TemporaryDirectory() as temp:
    revisions(Path(temp), "php", dict(main=entry, provider=provider), [
        (None, None, b"7529"),
        ("provider", provider.replace("return 7;", "return 4;"), b"4529"),
        (None, None, b"4529"),
    ], restart_before=(2,), rebuilt={1: ["provider"], 2: []})


with tempfile.TemporaryDirectory() as temp:
    models = "enum State: int { case Ready = 1; } const int FEE = 12;"
    provider = "function fee(State $s): int { switch ($s) { case State::Ready: return FEE; default: return 0; } }"
    entry = "echo fee(State::Ready); return 8;"
    changed = models.replace("12", "17")
    revisions(Path(temp), "php", dict(main=entry, provider=provider, models=models), [
        (None, None, b"12"),
        ("models", changed, b"17"),
        ("models", changed.replace("Ready = 1", "Ready = 3"), b"17"),
        (None, None, b"17"),
    ], restart_before=(2,), rebuilt={1: ["provider"], 2: ["main", "provider"], 3: []})
