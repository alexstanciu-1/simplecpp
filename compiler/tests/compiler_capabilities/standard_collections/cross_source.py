"""Run cross-source collection programs against production and installed SDKs.

Run cross_source.py WORK --jobs 3 from the repository root with both publications
in WORK as described by compatibility.py.
"""
import json
import subprocess

import compatibility
from run import ENV


CASES = {
    'member-vectors': ('7:one:true|9:two:false|7:one:true', {
        'data.phs': r'''data struct Sample {
    public vector<int> $numbers;
    public vector<string> $words;
    public vector<bool> $flags;
}
data struct Batch {public vector<Sample> $samples;}
function samples():vector<Sample> {
    $value Sample;
    $value->numbers=[7];
    $value->words=["one"];
    $value->flags=[true];
    $rows vector<Sample>=[];
    $rows[]=$value;
    return $rows;
}
function show(vector<Sample> &$rows):void {
    $value=$rows[0];
    $a=$value->numbers;
    $b=$value->words;
    $c=$value->flags;
    echo $a[0],":",$b[0],":",$c[0];
}''',
        'main.phs': r'''$rows=samples();
$batch Batch={samples:$rows};
$rows->reserve(32);
show($rows);
$changed=$rows[0];
$changed->numbers=[9];
$changed->words=["two"];
$changed->flags=[false];
$rows[0]=$changed;
echo "|";
show($rows);
$rows->clear();
$copy=$batch->samples;
echo "|";
show($copy);''',
    }),
    'import-default': ('29:1:0', {
        'library.phs': r'''namespace Data {
    use vector as Words;
    use hash as Directory;
    function build(Directory<Words<int>,string> $entries=[],int $n=9):Directory<Words<int>,string> {
        $entries["saved"]=[$n];
        return $entries;
    }
}''',
        'main.phs': r'''namespace App {
    use function Data\build as fill;
    use vector as Values;
    use hash as Table;
    $original Table<Values<int>,string>=[];
    $copy=fill(n:2, entries:$original);
    echo $copy["saved"][0],fill()["saved"][0],":",count($copy),":",count($original);
}''',
    }),
    'import-generics': ('4117', {
        'access.phs': r'''namespace Access {
    use vector as Sequence;
    use hash as Lookup;
    function first<T>(const Sequence<T> &$items):T { return $items[0]; }
    function find<K,V>(const Lookup<V,K> &$items, K $key):V where K:HashKey {
        return $items[$key];
    }
}''',
        'main.phs': r'''namespace Client {
    use function Access\first as head;
    use function Access\find as row;
    use hash as Table;
    use vector as ListOf;
    $lists Table<ListOf<int>,string>=["k"=>[41,7]];
    $a=row<string,ListOf<int>>($lists,"k");
    $rows ListOf<Table<int,string>>=[["k"=>17]];
    $b=head($rows);
    echo head($a),row<string,int>($b,"k");
}''',
    }),
    'import-relay': ('7:2', {
        'access.phs': r'''namespace Access {
    function lookup<K,V>(const hash<V,K> &$map, K $key):V where K:HashKey {
        return $map[$key];
    }
}''',
        'relay.phs': r'''namespace Relay {
    use function Access\lookup as read;
    function pass<V,K>(const hash<V,K> &$map, K $key):V where K:HashKey {
        return read<K,V>($map,$key);
    }
}''',
        'main.phs': r'''use function Relay\pass;
$source hash<vector<int>,string>=["a"=>[7,9]];
$first=pass<vector<int>,string>($source,"a");
$source["a"]=[];
echo $first[0],":",count($first);''',
    }),
    'import-record': ('8:9', {
        'holder.phs': r'''namespace Containers {
    use vector as Series;
    use hash as Index;
    data struct Holder<T> {
        public T $value;
        public function get():T { return $this->value; }
    }
    function capture<T>(T $input):Holder<T> { return {value:$input}; }
}''',
        'main.phs': r'''use Containers\Holder as Wrapper;
use function Containers\capture as grab;
$data hash<vector<int>,string>=["k"=>[8]];
$held Wrapper<hash<vector<int>,string>>=grab<hash<vector<int>,string>>($data);
$data["k"]=[9];
$copy=$held->get();
echo $copy["k"][0],":",$data["k"][0];''',
    }),
    'paired': ('72:true:72:92:93', {
        'records.phs': r'''namespace Data {
    data struct Pair<A,B> {
        public A $left;
        public B $right;
        public function replaceLeft(A $input):void { $this->left=$input; }
    }
    function make<A,B>(A $first,B $second):Pair<A,B> {
        return {left:$first,right:$second};
    }
}''',
        'main.phs': r'''use Data\Pair as Both;
use function Data\make as joinPair;
function fail():vector<int> { throw new Exception("cancel"); }
$input hash<vector<int>,string>=["k"=>[7]];
$tail vector<int>=[2];
$pair Both<hash<vector<int>,string>,vector<int>>=joinPair<hash<vector<int>,string>,vector<int>>($input,$tail);
$pair=joinPair<hash<vector<int>,string>,vector<int>>($pair->left,$pair->right);
echo $pair->left["k"][0],$pair->right[0],":";
try {
    $pair=joinPair<hash<vector<int>,string>,vector<int>>($pair->left,fail());
    return 1;
} catch (Exception $failure) { echo $failure->get_message()==="cancel",":"; }
echo $pair->left["k"][0],$pair->right[0],":";
$input["k"]=[9];
$pair->replaceLeft($input);
echo $pair->left["k"][0],$pair->right[0],":";
$tail[0]=3;
$pair=joinPair<hash<vector<int>,string>,vector<int>>($pair->left,$tail);
echo $pair->left["k"][0],$pair->right[0];''',
    }),
    'import-effects': ('BA1x2:1', {
        'library.phs': r'''namespace Utils {
    function text(string $label,string $value):string { echo $label; return $value; }
    function edit(hash<string,string> &$target, string $key="x", string $value="1"):void {
        $target[$key]=$value;
    }
}''',
        'main.phs': r'''namespace User {
    use function Utils\text as mark;
    use function Utils\edit;
    $table hash<string,string>=[];
    edit(target:$table);
    $prior=$table;
    edit(value:mark("B","2"),key:mark("A","x"),target:$table);
    echo $prior["x"],"x",$table["x"],":",count($table);
}''',
    }),
    'alias-method': ('1:4:0', {
        'holder.phs': r'''namespace Store {
    use vector as Rows;
    use hash as Entry;
    class Catalog {
        public Rows<Entry<int,string>> $items;
        public function __construct(Rows<Entry<int,string>> $input=[]) { $this->items=$input; }
        public function add(string $name="key",int $n=4):void { $this->items[]=[$name=>$n]; }
    }
}''',
        'main.phs': r'''use Store\Catalog as CatalogType;
$prior vector<hash<int,string>>=[];
$catalog=new CatalogType(input:$prior);
$catalog->add(n:4);
echo count($catalog->items),":",$catalog->items[0]["key"],":",count($prior);''',
    }),
    'cross-flavor': ('11:1:0', {
        'library.cpp': 'namespace Lib { int sizeOfInput(vector<int> xs=[]) {return count(xs);} }',
        'table.js': 'namespace Lib { function total(rows:hash<int,string> =[]):int {return count(rows);} }',
        'read.py': 'def numbers(values: vector<int> =[]) -> int:\n    return count(values)\n',
        'main.phs': r'''use function Lib\sizeOfInput as width;
use function Lib\total;
$input vector<int>=[2];
$table hash<int,string>=["x"=>1];
echo width(xs:$input),total(rows:$table),":",numbers(values:$input),":",width();''',
    }),
}


def prepare(name, folder):
    folder.mkdir()
    sources = CASES[name][1]
    for path, data in sources.items():
        (folder/path).write_text(data + '\n')
    manifest = dict(name='app', general_api=True, entry='main.phs', sources=list(sources))
    (folder/'module.json').write_text(json.dumps(manifest))


def oracle(name, program, folder):
    result = subprocess.run([program], capture_output=True, timeout=10, env=ENV)
    assert (result.returncode, result.stdout, result.stderr) == (0, CASES[name][0].encode(), b''), result
    return result.stdout.hex()


if __name__ == '__main__':
    compatibility.main(CASES, prepare, oracle, __doc__)
