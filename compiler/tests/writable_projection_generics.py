"""Shared generic hash projections keep typed key copies and update the selected row."""


def cases():
    cell = 'data struct Cell<T> { public int $tag; public T $value; }\n'
    shared = cell + """
function key_copy<K>(K $key):K where K:HashKey { return $key; }
function returned_key<T,K>(const hash<Cell<T>,K> &$h,K $k):T where K:HashKey {
    return $h[key_copy<K>($k)]->value;
}
function literal<T>(const hash<Cell<T>,string> &$h):T { return $h["key"]->value; }
function parameter<T>(const hash<Cell<T>,string> &$h,string $k):T { return $h[$k]->value; }
function local_key<T>(const hash<Cell<T>,string> &$h,string $k):T {
    $copy=$k;
    return $h[$copy]->value;
}
function change<T>(hash<Cell<T>,string> &$h,T $n):T { return $h["key"]->value=$n; }
$x Cell<int>={tag:7,value:2};
$h hash<Cell<int>,string>=[];
$h["key"]=$x;
echo returned_key<int,string>($h,"key"),":",literal<int>($h),":",parameter<int>($h,"key"),":",local_key<int>($h,"key"),"|";
$saved=change<int>($h,9);
echo $saved,":",$h["key"]->value,":",$h["key"]->tag,":",$x->value;
return 8;"""
    managed = cell + """
function update_cell<T,K>(hash<Cell<T>,K> &$h,K $k,T $n):T where K:HashKey {
    $h[$k]->value=$n;
    return $h[$k]->value;
}
function read_cell<T>(const hash<Cell<T>,int> &$h):T { return $h[3]->value; }
$x Cell<string>={tag:8,value:"old"};
$h hash<Cell<string>,int>=[];
$h[3]=$x;
$saved=update_cell<string,int>($h,3,"updated managed value in a row");
echo $saved,":",read_cell<string>($h),":",$h[3]->tag,":",$x->value;
return 8;"""
    reference = cell + """
function edit<T>(hash<Cell<T>,string> &$h,string &$k,T $n):T {
    $h[$k]->value=$n;
    return $h[$k]->value;
}
$x Cell<int>={tag:7,value:2};
$h hash<Cell<int>,string>=[];
$key="mutable string key beyond inline storage";
$h[$key]=$x;
$saved=edit<int>($h,$key,9);
echo $saved,":",$h[$key]->value,":",$x->value;
return 8;"""
    specialized = reference.replace("function edit", "#[Specialize]\nfunction edit")
    return [
        ("shared_logical_store", """
data struct Slot<T> {public T $n;}
function choose<T>(vector<Slot<T>> &$a,T $z,T $x,T $y):T where T:Integer {
    $a[0]->n=($z>1 && $z<3) ? $x : $y;
    return $a[0]->n;
}
$x Slot<int>={n:1};
$a vector<Slot<int>>=[$x];
echo choose<int>($a,2,5,6),$a[0]->n,choose<int>($a,1,5,6),$a[0]->n;
return 8;""", b"5566"),
        ("shared_reference_key", reference, b"9:9:2"),
        ("specialized_reference_key", specialized, b"9:9:2"),
        ("shared_keys", shared, b"2:2:2:2|9:9:7:2"),
        ("shared_managed", managed, b"updated managed value in a row:updated managed value in a row:8:old"),
    ]
