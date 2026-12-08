"""Compile the mirror's compact and nominal collection types and verify omitted arguments own fresh storage."""
import json
from pathlib import Path
import tempfile

from app_namespace_native import artifacts, invoke, service
from application_vectors_native import measure
from extends_native import source_edit


MODEL = """
enum Flavor: int { case red = 1; }
class Row { public int $n = 8; }
class Packet {
    public vector<Flavor> $tags = [];
    public hash<Flavor,string> $labels = [];
    public ?hash<string,string> $changes = null;
    public uint64 $size;
    public ?uint32 $u = null;
    public ?int32 $i = null;
    public ?uint16 $conversion = null;
    public ?uint8 $completion = null;
}
function fill(vector<uint16> $v = [], hash<uint8,string> $h = []): int {
    $v[] = (uint16)9;
    $h["key"] = (uint8)8;
    return count($v) + count($h);
}
"""
MAIN = """
$p = new Packet();
if ($p->conversion !== null || $p->completion !== null) { return 92; }
$p->conversion = (uint16)65535;
$p->completion = (uint8)255;
if ((int)$p->conversion !== 65535 || (int)$p->completion !== 255) { return 93; }
$p->conversion = (uint16)0;
if ($p->conversion === null || (int)$p->conversion !== 0) { return 94; }
var_dump($p->size);
$p->tags[] = Flavor::red;
$p->labels["r"] = Flavor::red;
$rows hash<Row,uint32> = [];
$k = (uint32)4294967295;
$rows[$k] = new Row();
// "abc" has the high bit set in its uint64 fingerprint.
$wide hash<Row,uint64> = [];
$first = stable_hash_string_u64("abc");
$second = stable_hash_string_u64("xyz");
$p->size = $first;
$wide[$p->size] = $rows[$k];
$wide[$second] = new Row();
if (count($wide) !== 2 || $wide[$first] !== $rows[$k] || $wide[$second] === $rows[$k]) { return 91; }
$text hash<?string,string> = [];
$text["x"] = null;
if ($text["x"] !== null || $p->changes !== null || $p->i !== null) { return 90; }
$changes hash<string,string> = [];
$changes["A"] = "value";
$p->changes = $changes;
$changes["A"] = "replacement";
$saved hash<string,string> = $p->changes;
$p->i = (int32)0;
$p->u = $k;
echo enum_name($p->tags[0]), enum_name($p->labels["r"]), $rows[$k]->n, count($text);
echo $saved["A"], (int)$p->i, (int)$p->u, fill(), fill();
return 8;
"""


def check(work):
    app = work / 'app'
    app.mkdir()
    source_edit(app / 'module.json', json.dumps({'entry': 'main.phs', 'general_api': True, 'dependencies': {'runtime': {'modules': ['numeric']}}}))
    source_edit(app / 'main.phs', MAIN)
    model = app / 'model.phs'
    source_edit(model, MODEL)
    output = work / 'resident'
    process = service(app, output)
    try:
        initial = invoke(process)
        assert 'error' not in initial, initial
        before = artifacts(output)
        source_edit(model, MODEL.replace('$v = []', '$v = [1]'))
        failed = invoke(process)
        assert 'Parameter defaults require literals' in failed.get('error', ''), failed
        assert artifacts(output) == before
        source_edit(model, MODEL)
        repaired = invoke(process)
        assert 'error' not in repaired, repaired
        fresh = service(app, work / 'fresh')
        try:
            rebuilt = invoke(fresh)
            assert 'error' not in rebuilt, rebuilt
        finally:
            fresh.stdin.close()
            fresh.wait()
        assert artifacts(output) == before == artifacts(work / 'fresh')
        measure(output, work / 'native', b'int(0)\nredred81value0429496729522')
    finally:
        process.stdin.close()
        process.wait()


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as directory:
        check(Path(directory))
