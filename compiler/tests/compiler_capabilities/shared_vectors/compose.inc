function twice<T>(vector<T> &$a,int $i,T $v):void {
    $a[$i]=$v;
    $a[0]=$v;
}
function append_set<T>(vector<T> &$a,int $i,T $v):void {
    $a[]=$v;
    $a[$i]=$v;
}
function rebuild<T>(vector<T> &$a,T $x,int $n,T $y):void {
    $a->clear();
    $a->reserve($n);
    $a->resize($n,$x);
    $a[0]=$y;
    $a[]=$x;
    $a[]=$y;
}
function forwarded_set<T>(vector<T> &$a,int $i,T $v):void {
    twice<T>($a,$i,$v);
}
