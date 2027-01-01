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
return 8;
"""
    return [
        ("loop-fields", model + live, trace + b"|" + trace),
        ("loop-readonly", model.replace("public int", "public readonly int", 1) + loop, "Cannot modify readonly property"),
        ("loop-setter", model.replace("public Meta", "public private(set) Meta") + loop, "Cannot modify private(set) property"),
        ("loop-alias", model + alias, "during writable foreach"),
        ("loop-field-borrow", model + borrow, "Reference argument requires stable variable storage"),
    ]
