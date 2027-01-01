"""Checked method receivers borrow the selected inline element through invocation."""


def cases():
    model = """
struct Item {
    public int $n=2;
    public function bump():int { $this->n++; return $this->n; }
    public function add(int $amount):void { $this->n+=$amount; }
}
$x Item;
$v vector<Item>=[$x];
$h hash<Item,string>=[];
$h["k"]=$x;
"""
    live = """
function once(int &$calls):int { $calls++; return 0; }
function key(int &$calls):string { $calls++; return "k"; }
$calls=0;
$a=$v[once($calls)]->bump();
$b=$h[key($calls)]->bump();
$v[0]->add($calls+1);
$h["k"]->add(4);
echo $a,":",$b,":",$v[0]->n,":",$h["k"]->n,":",$calls,":",$x->n;
return 8;
"""
    argument = """
function clearItems(vector<Item> &$items):int { $items=[]; return 1; }
$v[0]->add(clearItems($v));
return 8;
"""
    alias = """
struct Node {
    public int $n=2;
    public function clearNodes(vector<Node> &$nodes):void { $nodes=[]; $this->n++; }
}
$x Node;
$v vector<Node>=[$x];
$v[0]->clearNodes($v);
return 8;
"""
    return [
        ("method-receivers", model + live, b"3:3:6:7:2:2"),
        ("method-argument", model + argument, "Cannot prove the indexed method receiver survives the call"),
        ("method-alias", alias, "Cannot prove the indexed method receiver survives the call"),
    ]
