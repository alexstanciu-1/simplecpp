"""Checked receivers and reference arguments borrow inline elements through invocation."""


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
    selectors = """
function once(int &$calls):int { $calls++; return 0; }
function key(int &$calls):string { $calls++; return "k"; }
$calls=0;
"""
    live = selectors + """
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
    shared = """
class Option { public function __construct() { echo "C"; } }
struct Row {
    public int $n=1;
    public function bump():int { $this->n++; return $this->n; }
    public function add(int $amount):void { $this->n+=$amount; }
    public function extra(int $step=1):void { $this->n+=$step; }
    public function withDefault(Option $option=new Option()):void { $this->n++; }
    public function indirect():void { helper(); $this->n++; }
}
class Session { public vector<Row> $rows; public hash<Row,string> $map; }
function helper():void { echo "H"; }
$s=new Session();
$x Row;
$s->rows[]=$x;
$s->map["k"]=$x;
$alias=$s;
"""
    observe = """
echo $a,":",$alias->rows[0]->n,"|",$b,":",$alias->map["k"]->n,"|",$calls,":",$x->n;
return 8;
"""
    receivers = selectors + """
$a=$s->rows[once($calls)]->bump();
$b=$s->map[key($calls)]->bump();
""" + observe
    references = selectors + """
function bump(Row &$row):int { $row->n++; return $row->n; }
$a=bump($s->rows[once($calls)]);
$b=bump($s->map[key($calls)]);
""" + observe
    return [
        ("composed-helper", shared + """
function two():int {return 2;}
function plus(int &$n,int $by):void {$n+=$by;}
function zero():int {return 0;}
$rows vector<vector<Row>>=[$s->rows];
$rows[0][zero()]->n=two();
$s->rows[0]->add(two());
plus($s->map["k"]->n,two());
foreach ($s->rows as &$item) { $item->add(two()); plus($item->n,two()); }
echo $rows[0][0]->n,":",$alias->rows[0]->n,":",$alias->map["k"]->n;
return 8;""", b"2:7:3"),
        ("named-default-hole", shared + """
function hole(int &$n,Option $option=new Option(),int $by=1):void {$n+=$by;}
hole($s->rows[0]->n,by:2);
return 8;""", "while evaluating a default argument"),
        ("method-receivers", model + live, b"3:3:6:7:2:2"),
        ("method-argument", model + argument, "Cannot prove the indexed method receiver survives the call"),
        ("method-alias", alias, "Cannot prove the indexed method receiver survives the call"),
        ("shared-receivers", shared + receivers, b"2:2|2:2|2:1"),
        ("shared-references", shared + references, b"2:2|2:2|2:1"),
        ("shared-scalar-selection", shared + """
function read(const int &$n):int { return $n; }
function increment(int &$n):void { $n++; }
function choose(bool $flag,Session $s):void {
    increment($flag ? $s->rows[0]->n : $s->map["k"]->n);
}
echo read($s->rows[0]->n);
choose(true,$s);
echo $alias->rows[0]->n,$alias->map["k"]->n;
choose(false,$s);
echo $alias->rows[0]->n,$alias->map["k"]->n;
return 8;""", b"12122"),
        ("scalar-default", shared + """
$s->rows[0]->extra();
echo $s->rows[0]->n;
return 8;""", b"2"),
        ("constructor-default", shared + """
$s->rows[0]->withDefault();
return 8;""", "while evaluating a default argument"),
        ("reference-default", shared + """
function withDefault(Row &$row,Option $option=new Option()):void { $row->n++; }
withDefault($s->map["k"]);
return 8;""", "while evaluating a default argument"),
        ("shared-method-unknown", shared + """
$s->rows[0]->indirect();
return 8;""", "survives the call"),
        ("shared-reference-unknown", shared + """
function indirect(Row &$row):void { helper(); $row->n++; }
indirect($s->map["k"]);
return 8;""", "survives the call"),
        ("shared-method-argument", shared + """
function clearRows(Session $owner):int { $owner->rows=[]; return 1; }
$s->rows[0]->add(clearRows($alias));
return 8;""", "Cannot prove the indexed method receiver survives the call"),
        ("shared-reference-argument", shared + """
function clearMap(Session $owner):int { $owner->map=[]; return 1; }
function add(Row &$row,int $amount):void { $row->n+=$amount; }
add($s->map["k"],clearMap($alias));
return 8;""", "Cannot prove the projected reference survives the call"),
    ]
