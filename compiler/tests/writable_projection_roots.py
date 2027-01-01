"""Writable traversal of retained collection fields and rejection of unproved alias effects."""


def cases():
    model = """
struct Meta { public int $n=1; }
struct Slot { public int $n=1; public string $text="A"; public Meta $meta; }
class Session { public vector<Slot> $rows; public function __destruct() {echo "D";} }
"""
    setup = """
$s=new Session();
$x Slot;
$s->rows[]=$x;
$alias=$s;
"""
    live = """
function edit(Session $owner):int {
    foreach ($owner->rows as &$item) { $item->n+=3; return 5; }
    return 0;
}
foreach ($s->rows as $key => &$item) {
    $key=77;
    $item->n=2;
    $item->text="retained value";
    echo $item->meta->n++;
    break;
}
echo $alias->rows[0]->n,":",$alias->rows[0]->text,":",$alias->rows[0]->meta->n,"|";
$returned=edit($s);
echo $returned,":",$alias->rows[0]->n,"|";
try {
    foreach ($s->rows as &$item) { $item->n=7; throw new Exception("stop"); }
} catch (Exception $e) { echo $alias->rows[0]->n; }
return 8;"""
    base = model + setup

    def loop(body):
        return "foreach ($s->rows as &$item) { " + body + " } return 8;"

    unstable = "during writable foreach"
    clear = 'function clear_rows(Session $s):void { $s->rows=[]; }'
    capture = '$clear=function() use ($alias):void { clear_rows($alias); };'
    keyed = (base + live).replace('vector<Slot>', 'hash<Slot,int>').replace('rows[]', 'rows[0]')
    readonly = model.replace('public vector', 'public readonly vector').replace('$rows;', '$rows=[];')
    protected = model.replace('public vector', 'public private(set) vector')
    access = '$s=new Session();' + loop('$item->n=9;')
    return [
        ("independent-local", base + """
$z=2;
foreach ($s->rows as &$it) { $z+=$it->n; $it->n++; }
echo $z,":",$alias->rows[0]->n;
return 8;""", b"3:2D"),
        ("nested-local", base + """
$z=0;
foreach ($s->rows as &$it) {
    $old=$it->n;
    if ($old>0) { $z+=$old; $it->n+=$z; continue; }
}
echo $z,":",$s->rows[0]->n;
return 8;""", b"1:2D"),
        ("field_owner", base + live, b"12:retained value:2|5:5|7D"),
        ("field_hash", keyed, b"12:retained value:2|5:5|7D"),
        ("field_readonly", readonly + access, "Cannot modify readonly property"),
        ("field_private", protected + access, "Cannot modify private(set) property"),
        ("field_alias_replace", base + loop('$alias->rows=[];'), unstable),
        ("field_alias_append", base + loop('$alias->rows[]=$x;'), unstable),
        ("field_alias_helper", base + clear + loop('clear_rows($alias);'), unstable),
        ("field_alias_closure", base + clear + capture + loop('$clear();'), unstable),
    ]
