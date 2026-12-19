function saved<T>(const T &$v):T {$x T=$v; return $x;}
function changed<T>(T $v,T $w):T {$x T=$v; $x=$w; return $x;}
function picked<T>(const vector<T> &$a,int $i):T {$x T=$a[$i]; return $x;}
function exchange<T>(vector<T> &$a,int $i,int $j):void {$tmp T=$a[$i]; $a[$i]=$a[$j]; $a[$j]=$tmp;}
function sibling<T>(vector<T> &$a,int $i,int $j):void {$a[$i]=$a[$j];}
function duplicate<T>(vector<T> &$a,int $i):void {$a[]=$a[$i];}
function keep<T>(vector<T> &$a,int $i):void {$tmp T=$a[$i]; $a->clear(); $a[]=$tmp;}
function pair<T>(const T &$a,const T &$b):T {$x T=$a; $y T=$b; return $x;}
function computed<T>(T $v):T where T: Integer {$x T=$v+10; return $x+(T)1;}
function guarded<T>(vector<T> &$a,int $i):void {$tmp T=$a[$i]; if (count($a)>1) {return;} $a[]=$tmp;}
function reset_one<T>(vector<T> &$a,T $v):void {$a->clear(); $a[]=$v; $a[]=$v;}
function replace_twice<T>(T $a,T $b):T {$x T=$a; $x=$b; $x=$a; return $x;}
