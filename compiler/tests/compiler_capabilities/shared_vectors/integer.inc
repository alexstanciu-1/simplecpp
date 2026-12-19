function inc_at<T>(vector<T> &$a,int $i):void where T: Integer {$a[$i]+=10;}
function read_add<T>(const vector<T> &$a,int $i):T where T: Integer {return $a[$i]+10;}
function sum_at<T>(const vector<T> &$a,int $i,int $j):int where T: Integer {return ($a[$i]+$a[$j])+1;}
function put_add<T>(vector<T> &$a,int $i,T $x):void where T: Integer {$a[$i]=(T)($x+10);}
function push_add<T>(vector<T> &$a,int $i):void where T: Integer {$a[]=$a[$i]+10;}
function store_read<T>(vector<T> &$a,int $i,T $v):T where T: Integer {$a[$i]=$v+(T)10; return $a[$i];}
function assign_at<T>(vector<T> &$a,int $i,int $v):void where T: Integer {$a[$i]=(T)$v;}
function calculate<T>(vector<T> &$a,int $i,T $v):int where T: Integer {
    $a[$i]+=$v;
    $a[$i]-=1;
    $a[$i]*=3;
    $a[$i]/=2;
    $a[$i]%=11;
    return (int)$a[$i];
}
function quotient<T>(vector<T> &$a,int $i,int $v):void where T: Integer {$a[$i]/=$v;}
function modulo_at<T>(vector<T> &$a,int $i,int $v):void where T: Integer {$a[$i]%=$v;}
function ordered<T>(vector<T> &$a,int $i,int $v):void where T: Integer {$a[0]+=1; $a[$i]+=100/$v;}
function nested_at<T>(vector<T> &$a,int $i):void where T: Integer {$a[$i]=$a[0]+$a[$i];}
