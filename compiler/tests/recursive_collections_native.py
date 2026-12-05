"""Recursive vector and hash storage across files, keys, copies and edits."""
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

if '--llvm' in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

# Each layer is a distinct source type. The final two layers share the generic
# native vector representation and must still copy their own children correctly.
types = ['Point']
for depth in range(6):
    types.append('vector<' + types[-1] + '>')
setup = '$p Point;$p->value=7;'
previous = '$p'
for depth, shape in enumerate(types[1:], 1):
    variable = '$row' + str(depth)
    setup += f'{variable} {shape}=[{previous}];'
    previous = variable
api = f'function makeRows():{types[-1]} {{' + setup + f'return {previous};}}'
path = '[0]' * 6
main = f'$bag Bag;$bag->rows=makeRows();$copy=$bag->rows;$p Point;$p->value=9;$copy{path}=$p;'
main += f'echo $bag->rows{path}->value,$copy{path}->value;'
main += f'$copy[0]= $bag->rows[0];foreach ($copy as $row) {{echo $row' + '[0]' * 5 + '->value;}'
model = 'struct Point {public int $value;}struct Bag {public ' + types[-1] + ' $rows;}'
# An unlisted outer vector can also contain a published native string vector.
main += """
    $texts vector<string>=["A\\0B"];$groups vector<vector<string>>=[$texts];
    $groups[0][0]="new";echo $texts[0],$groups[0][0];
"""
model += 'struct Key {public int $id;}class Tracked {public function __destruct(){echo "D";}}'
api += 'function trackedRows():vector<vector<Tracked>> {$row vector<Tracked>=[new Tracked()];return [$row];}'
main += """
    $byName hash<vector<vector<string>>,string>=["R"=>$groups];
    $byId hash<hash<vector<vector<string>>,string>,uint32>=[];
    $id uint32=2;$byId[$id]=$byName;
    $byIndex hash<hash<hash<vector<vector<string>>,string>,uint32>,int>=[];
    $byIndex[]=$byId;$key=new Key();
    $byKey hash<hash<hash<hash<vector<vector<string>>,string>,uint32>,int>,shared<Key>>=[];
    $byKey[$key]=$byIndex;$snapshot=$byKey;
    $byKey[$key][0][$id]["R"][0][0]="changed";
    foreach ($byKey as $k=>$row) {echo $row[0][$id]["R"][0][0];}
    echo $snapshot[$key][0][$id]["R"][0][0];
    $grown=vector_filled(2,$texts);$grown->reserve(9);$grown->resize(3,$texts);
    $replacement vector<string>=["v"];foreach ($grown as &$part) {$part=$replacement;}
    echo $grown->remove(1),count($grown),$grown[1][0],$texts[0];
    $byIndex->clear();echo count($byIndex),count($snapshot);
    $held=trackedRows();$backup=$held;$held->clear();echo "A";
    try {$temporary=$backup;throw new Exception("stop");} catch (Exception $e) {echo "C";}
    $backup->clear();echo "E";return 8;
"""
manifest = {'module.json': '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}'}
checks = {'rebuilt': {1: ['api']}} if '--llvm' in sys.argv else {}
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', dict(api=api, main=main, model=model),
              [(None, None, b'797A\0Bnewchangednew12vA\0B01ACDE'), ('api', api.replace('=7;', '=3;'), b'393A\0Bnewchangednew12vA\0B01ACDE')],
              support_sources=manifest, **checks)
