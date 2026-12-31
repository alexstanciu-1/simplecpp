"""Run the same writable projection matrix through the reference and installed LLVM 2 compilers."""
from pathlib import Path
import argparse
import os
import subprocess
from tempfile import TemporaryDirectory

from collection_goal_native import guard, revisions


def matrix():
    model = """
struct Counters { public int $length = 2; }
struct Token { public int $generation; public Counters $details; }
struct NodeSlot {
    public int $generation;
    public string $name = "old heap-backed node name retained by the copy";
    public Counters $details;
}
struct Group { public vector<NodeSlot> $nodes; }
class SyntaxTree {
    public vector<NodeSlot> $nodes;
    public vector<Token> $tokens;
    public function bump(int $id):void { $this->nodes[$id]->generation++; }
}
function swapTree(SyntaxTree &$tree,SyntaxTree $next):int { $tree=$next; return 0; }
class Parser { public SyntaxTree $tree; public function __construct() { $this->tree=new SyntaxTree(); } }
function once(int &$calls):int { $calls++; return 0; }

// The index releases the last external reference. The destructor must observe the store.
class Tracked {
    public vector<NodeSlot> $nodes;
    public function __construct() { $r NodeSlot; $this->nodes=[$r]; }
    public function __destruct() { echo "D",$this->nodes[0]->generation,":",$this->nodes[0]->name; }
}
function changeOwner(Tracked &$owner):int { $owner=new Tracked(); echo "I"; return 0; }
function lifetime():void {
    $owner=new Tracked();
    $owner->nodes[changeOwner($owner)]->generation++;
    echo "A";
    $owner->nodes[changeOwner($owner)]->name="new";
    echo "B";
}
"""
    main = """
$tree=new SyntaxTree();
$parser=new Parser();
$row NodeSlot;
$token Token;
$nodes vector<NodeSlot>=[$row];
$tokens vector<Token>=[$token];
$mask=16;
$name="replacement heap-backed node name survives the assignment";
"""
    for owner, prefix in enumerate(('$', '$tree->', '$parser->tree->')):
        for field, initial in [('tokens', '$token'), ('nodes', '$row')]:
            path = prefix + field
            if prefix:
                main += f'{path}=[{initial}];\n'
            suffix = f'{field}{owner}'
            copy = '$saved' + suffix
            calls = '$calls' + suffix
            main += f'{copy}={path};\n'
            slot = f'{path}[once({calls})]'
            main += f"""
{calls}=0;
{slot}->generation=5;
$compound{suffix}=({slot}->generation+=3);
$prior{suffix}={slot}->generation++;
$next{suffix}=++{slot}->generation;
{slot}->generation--;
--{slot}->generation;
{slot}->generation |= $mask;
{slot}->details->length++;
echo $compound{suffix},":",$prior{suffix},":",$next{suffix},":",{calls},":",{path}[0]->generation,":",{path}[0]->details->length,":",{copy}[0]->generation,":",{copy}[0]->details->length,"|";
"""
            if field == 'nodes':
                main += f"""
if ({path}[0]->name !== {copy}[0]->name) {{return 2;}}
{slot}->name="intermediate heap-backed node name for replacement";
{slot}->name=$name;
if ({path}[0]->name !== $name || {copy}[0]->name !== $row->name || {calls} !== 10) {{return 3;}}
"""
    main += """
$tree->bump(0);
$trees vector<SyntaxTree>=[$tree];
$trees[0]->nodes[0]->generation++;
$original=$tree;
$tree->nodes[swapTree($tree,$parser->tree)]->generation++;
echo $original->nodes[0]->generation,":",$tree->nodes[0]->generation,"|";
$group Group;
$group->nodes=[$row];
$groups vector<Group>=[$group];
$groups[0]->nodes[0]->generation++;
$groups[0]->nodes[0]->name=$name;
if ($groups[0]->nodes[0]->name !== $name || $group->nodes[0]->name !== $row->name) {return 4;}
$matrix vector<vector<NodeSlot>>=[$nodes];
$matrix[0][0]->details->length++;
echo $groups[0]->nodes[0]->generation,":",$matrix[0][0]->details->length,":",$nodes[0]->details->length;
lifetime();
return 8;
"""
    old = b'old heap-backed node name retained by the copy'
    lifetime = b'ID1:' + old + b'AID0:newBD0:' + old
    return model, main, b'8:8:10:8:24:3:0:2|' * 6 + b'27:24|1:4:3' + lifetime


def llvm(work, sdk, source, expected):
    (work / 'module.json').write_text('{"name":"app","general_api":true}')
    (work / 'main.phs').write_text(source)
    result = subprocess.run([sdk / 'scpp', 'run', work], capture_output=True)
    assert (result.returncode, result.stdout, result.stderr) == expected, result


def verify(work, case, sdk):
    if case == 'edits':
        command = [os.getenv('PHP_EXECUTABLE', 'php'), Path(__file__).with_name('writable_inline_edits.php'), work]
        subprocess.run(command + ([sdk] if sdk else []), check=True)
        return
    if case == 'bounds':
        source = """
struct Row { public string $name; }
class Tree { public vector<Row> $nodes; }
function missing():int {echo "I";return 1;}
$t=new Tree();
$r Row;
$t->nodes=[$r];
$t->nodes[missing()]->name="replacement";
echo "unexpected";
return 8;
"""
        if sdk:
            llvm(work, sdk, source, (1, b'I', b'sequence_index_out_of_range\n'))
        else:
            guard(work, 'php', 'bounds', source, 'sequence_index_out_of_range',
                  expected_stdout=b'I', exception_type='std::out_of_range')
        return
    if case == 'smoke':
        model = """
struct Row { public int $n; public string $name = "old"; }
class Tree { public vector<Row> $nodes; }
function once(int &$calls):int { $calls++; return 0; }
"""
        main = """
$t=new Tree();
$r Row;
$t->nodes=[$r];
$copy=$t->nodes;
$calls=0;
$prior=$t->nodes[once($calls)]->n++;
$next=++$t->nodes[once($calls)]->n;
$t->nodes[once($calls)]->name="new";
echo $prior,":",$next,":",$calls,":",$t->nodes[0]->name,":",$copy[0]->n,":",$copy[0]->name;
return 8;
"""
        expected = b'0:2:3:new:0:old'
    else:
        model, main, expected = matrix()
    if sdk:
        llvm(work, sdk, model + main, (8, expected, b''))
    else:
        revisions(work, 'php', {'main': model + main}, [(None, None, expected)])


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('case', choices=('smoke', 'matrix', 'bounds', 'edits'))
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='inline-paths-') as tmp:
        verify(Path(tmp), args.case, args.sdk.resolve() if args.sdk else None)
