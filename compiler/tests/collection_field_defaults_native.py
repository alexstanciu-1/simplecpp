"""Typed field defaults use fresh instance storage and a single static definition."""
import json
from pathlib import Path
import subprocess
import tempfile
import sys

from app_namespace_native import ROOT, artifacts, invoke, service
from extends_native import source_edit

BAG = '''struct Leaf {public int $x;}
class Bag {
    public static hash<Leaf,string> $unused = [];
    public vector<int> $levels = [0, SomeConstant];
    public hash<int,string> $counts = ["key" => SomeConstant];
    public static vector<int> $shared = [SomeConstant];
    public static hash<int,string> $map = [];
    public function publish(): void {
        Bag::$shared = $this->levels;
        Bag::$map = $this->counts;
    }
    public function read(): int {
        $shared = Bag::$shared;
        $map = Bag::$map;
        return $shared[0] + $map["key"];
    }
}'''
OTHER_FIELDS = {
    'cpp': 'class CppBag { public: vector<int> levels = [SomeConstant]; hash<int,string> counts = ["k" => 1]; };',
    'js': 'class JsBag { levels:vector<int> = [SomeConstant]; counts:hash<int,string> = {"k":1}; }',
    'py': 'class PyBag:\n    levels: vector<int> = [SomeConstant]\n    counts: hash<int,string> = {"k": 1}\n',
}
MAIN = '''$cpp = new CppBag(); $js = new JsBag(); $py = new PyBag();
if ($cpp->levels[0] !== SomeConstant || $js->levels[0] !== SomeConstant || $py->levels[0] !== SomeConstant
    || $cpp->counts["k"] + $js->counts["k"] + $py->counts["k"] !== 3) { return 1; }
$a = new Bag(); $b = new Bag();
$initial = Bag::$shared; echo $initial[0], ":";
$a->levels[0] = 9; $a->counts["key"] = 10;
$a->publish();
echo $b->levels[0], ":", $b->levels[1], ":", $b->counts["key"], ":", $b->read();
return 0;'''


def verify(work, compiler, runtime, *, quick):
    app = work / 'app'
    app.mkdir()
    out = work / 'out'
    source_edit(app / 'module.json', '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}')
    source_edit(app / 'main.phs', MAIN)
    source_edit(app / 'bag.phs', BAG)
    for suffix, source in OTHER_FIELDS.items():
        source_edit(app / f'extra.{suffix}', source)
    resident = service(app, out)
    baseline = None
    try:
        for index, (constant, declaration, expected) in enumerate([
            ('const int SomeConstant = 4;', BAG, '4:0:4:4:19'),
            ('const int SomeConstant = 11;', BAG, '11:0:11:11:19'),
            ('const int Renamed = 11;', BAG, 'Unknown field initializer constant'),
            ('const int SomeConstant = 4;', BAG.replace('[0,', '[6,'), '4:6:4:4:19'),
            ('const int SomeConstant = 4;', BAG.replace('[0,', '[clock(),'), 'scalar literals or constants'),
            ('const int SomeConstant = 4;', BAG.replace('[0,', '[$this->counts["key"],'), 'scalar literals or constants'),
            ('const int SomeConstant = 4;', BAG.replace('["key" =>', '[42 =>'), 'key'),
            ('const int SomeConstant = 4;', BAG, '4:0:4:4:19'),
        ]):
            source_edit(app / 'const.phs', constant)
            source_edit(app / 'bag.phs', declaration)
            before = artifacts(out)
            actual = invoke(resident)
            fresh_out = work / f'fresh-{index}'
            fresh = service(app, fresh_out)
            try:
                clean = invoke(fresh)
            finally:
                fresh.stdin.close()
                fresh.wait()
            assert actual.get('error') == clean.get('error'), (index, actual, clean)
            if 'error' in actual:
                assert expected in actual['error'] and artifacts(out) == before, (index, actual)
                continue
            generated = artifacts(out)
            assert generated == artifacts(fresh_out), index
            if index == 0:
                baseline = generated
            elif generated == baseline:
                assert expected == '4:0:4:4:19'
                continue
            # The default check links the baseline and the cross-file constant edit.
            # The full run also executes the local default edit after failed publication.
            if quick and index == 3:
                continue
            units = json.loads((out / 'manifest.json').read_text())['translation_units']
            exe = work / 'native'
            subprocess.run([compiler, '-std=c++23', *(['-stdlib=libc++'] if 'clang' in compiler else []), '-Iruntime/generated/public',
                            *(out / path for path in units), runtime, '-o', exe],
                           cwd=ROOT, check=True)
            assert subprocess.check_output([exe]).decode() == expected, index
    finally:
        resident.stdin.close()
        resident.wait()


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as directory:
        verify(Path(directory), *sys.argv[1:3], quick='--quick' in sys.argv[3:])
    print('Collection field defaults, static sharing and resident/fresh recovery passed')
