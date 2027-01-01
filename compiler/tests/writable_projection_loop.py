"""Writable loop element fields use ordinary assignment and update semantics."""


def cases():
    model = """
struct Meta { public int $n=1; }
struct Item { public Meta $meta; public string $text="A"; public int $n=1; }
$x Item;
$v vector<Item>=[$x];
$h hash<Item,int>=[];
$h[9]=$x;
"""
    body = """
    $copy=$item;
    $key=77;
    $assigned=($item->meta->n=2);
    $sum=($item->n+=3);
    $prior=$item->n++;
    $next=++$item->meta->n;
    $item->meta->n+=2;
    $item->n--;
    $item->text="replacement string longer than inline storage";
    echo $assigned,$sum,$prior,$next,":",$copy->n,$copy->meta->n,$copy->text,":";
"""
    live = """
foreach ($v as $key => &$item) {
""" + body + """
    break;
}
echo $v[0]->n,$v[0]->meta->n,$v[0]->text,"|";
try {
    foreach ($h as $key => &$item) {
""" + body + """
        throw new Exception("stop");
    }
} catch (Exception $e) { echo $h[9]->n,$h[9]->meta->n,$h[9]->text; }
return 8;
"""
    trace = b"2443:11A:45replacement string longer than inline storage"
    loop = 'foreach ($v as &$item) { $item->meta->n++; } return 8;'
    alias = """
function edit(vector<Item> &$rows, vector<Item> &$alias):void {
    foreach ($rows as &$item) { $item->meta->n++; $alias=[]; }
}
edit($v,$v);
return 8;
"""
    borrow = """
function bump(int &$n):void { $n++; }
foreach ($v as &$item) { bump($item->meta->n); }
echo $v[0]->meta->n;
return 8;
"""
    calls = """
struct Meta { public int $n=1; }
struct Item {
    public Meta $meta;
    public int $n=1;
    public function advance(int $step):int { $this->n+=$step; return $this->n+10; }
    public function indirect():void { helper(); $this->n++; }
}
class Session { public vector<Item> $rows; public hash<Item,int> $map; }
function helper():void { echo "unexpected"; }
function add(int &$n,int $step):int { $n+=$step; return $n+20; }
$x Item;
$v vector<Item>=[$x];
$h hash<Item,int>=[];
$h[9]=$x;
$s=new Session();
$s->rows[]=$x;
$s->map[9]=$x;
$alias=$s;
"""
    edits = ""
    for source, stored in [("$v", "$v[0]"), ("$h", "$h[9]"),
                           ("$s->rows", "$alias->rows[0]"), ("$s->map", "$alias->map[9]")]:
        edits += f"""
foreach ({source} as &$item) {{
    $methodResult=$item->advance(2);
    $fieldResult=add($item->meta->n,4);
    echo $methodResult,":",$fieldResult,":";
}}
echo {stored}->n,":",{stored}->meta->n,"|";
"""
    throwing = """
function setThenThrow(int &$n):void { $n=7; throw new Exception("stop"); }
try {
    foreach ($s->map as &$item) {
        $item->advance(3);
        setThenThrow($item->meta->n);
    }
} catch (Exception $e) { echo $alias->map[9]->n,":",$alias->map[9]->meta->n; }
return 8;
"""
    later = """
function clearRows(Session $owner):int { $owner->rows=[]; return 3; }
foreach ($s->rows as &$item) { add($item->meta->n,clearRows($alias)); }
return 8;
"""
    escape = """
function &expose(int &$n):int { return $n; }
foreach ($v as &$item) { $escaped =& expose($item->meta->n); }
return 8;
"""
    return [
        ("loop-fields", model + live, trace + b"|" + trace),
        ("loop-readonly", model.replace("public int", "public readonly int", 1) + loop, "Cannot modify readonly property"),
        ("loop-setter", model.replace("public Meta", "public private(set) Meta") + loop, "Cannot modify private(set) property"),
        ("loop-alias", model + alias, "during writable foreach"),
        ("loop-field-borrow", model + borrow, b"2"),
        ("loop-calls", calls + edits + "return 8;", b"13:25:3:5|" * 4),
        ("loop-call-throw", calls + throwing, b"4:7"),
        ("loop-call-later-argument", calls + later, "survives the call"),
        ("loop-method-argument", calls + later.replace("add($item->meta->n,", "$item->advance("), "survives the call"),
        ("loop-call-readonly", model.replace("public int", "public readonly int", 1) + borrow, "Cannot modify readonly property"),
        ("loop-call-escape", model + escape, "Reference argument requires stable variable storage"),
        ("loop-call-qualified", calls + """
class Actions { public static function bump(int &$n):void { $n++; } }
function resetRows(Session $owner):Actions { $owner->rows=[]; return new Actions(); }
foreach ($s->rows as &$item) { resetRows($alias)::bump($item->n); }
return 8;""", "Iteration field borrowing requires a direct free function"),
        ("loop-call-indirect", calls + """
foreach ($s->map as &$item) { $item->indirect(); }
return 8;""", "survives the call"),
    ]
