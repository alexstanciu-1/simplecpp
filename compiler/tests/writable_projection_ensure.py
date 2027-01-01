"""PHP conditional hash stores and writes through the selected inline record."""


def cases():
    return [
        ("ensure_record", """
struct Item {public int $n=2;}
function make(): Item {echo "M"; $a Item; return $a;}
function key(): string {echo "K"; return "x";}
$h hash<Item,string>=[];
($h[key()] ??= make())->n++;
echo $h["x"]->n;
($h[key()] ??= make())->n=9;
echo $h["x"]->n;
$h[key()] ??= make();
$h["y"] ??= make();
echo $h["y"]->n;
return 8;""", b"KM3K9KM2"),
        ("ensure_managed_record", """
struct Item {public int $n=2; public string $text="A";}
$x Item;
$h hash<Item,int>=[];
$i=0;
($h[$i++] ??= $x)->n+=4;
($h[0] ??= $x)->text="B";
echo $i,":",$x->n,$x->text,":",$h[0]->n,$h[0]->text;
return 8;""", b"1:2A:6B"),
        ("ensure_nested_row", """
function outerKey(): string {echo "K"; return "a";}
function innerKey(): string {echo "J"; return "b";}
function fallback(hash<hash<int,string>,string> &$h): int {
    echo "F";
    $other hash<int,string>=[];
    $other["c"]=3;
    $h["a"]=$other;
    return 7;
}
$h hash<hash<int,string>,string>=[];
$x hash<int,string>=[];
($h[outerKey()] ??= $x)[innerKey()] ??= fallback($h);
$x["b"]=9;
($h[outerKey()] ??= $x)[innerKey()] ??= fallback($h);
echo $h["a"]["b"],":",$h["a"]["c"],":",$x["b"];
return 8;""", b"KJFKJ7:3:9"),
        ("ensure_nested_storage", """
function fallback():string {echo "F"; return "long text value with heap storage";}
function key():string {echo "K"; return "a";}
$text hash<hash<string,string>,string>=[];
$row hash<string,string>=[];
($text["a"] ??= $row)["b"] ??= fallback();
($text["a"] ??= $row)["b"] ??= fallback();
echo $text["a"]["b"],":";
$opt hash<hash<?string,string>,string>=[];
$seed hash<?string,string>=[];
$seed["b"]=null;
($opt["a"] ??= $seed)["b"] ??= "saved";
($opt["a"] ??= $seed)["b"] ??= "wrong";
echo $opt["a"]["b"] ?? "missing",":";
$h hash<hash<hash<int,int>,string>,string>=[];
$m hash<hash<int,int>,string>=[];
$x hash<int,int>=[];
$h["a"]=$m;
($h[key()]["b"] ??= $x)[2] ??= 7;
echo $h["a"]["b"][2];
return 8;""", b"Flong text value with heap storage:saved:K7"),
        ("ensure_direct_rhs", """
struct Item {public int $n=2;}
function replace(): int {return 8;}
$x Item;
$h hash<Item,string>=[];
($h["k"] ??= $x)->n=replace();
echo $h["k"]->n;
return 8;""", b"8"),
        ("ensure_unstable_rhs", """
struct Item {public int $n=2;}
function erase(hash<Item,string> &$items):int { $items->remove("k"); return 8; }
$x Item;
$h hash<Item,string>=[];
($h["k"] ??= $x)->n=erase($h);
return 8;""", "survives the right-hand side"),
    ]
