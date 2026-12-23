enum NarrowCode:int {case Low=-123;case High=7;}
function store<T>(T &$out,T $next):void { $out=$next; }
function increment<T>(T &$out):void where T:Integer { $out+=10; }
function relay_write<T>(T $next,T &$out):void { store<T>($out,$next); }
function send_both<A,B>(A &$x,B &$y,A $u,B $v):void { $x=$u;$y=$v; }
function distribute<A,B>(A &$x,B &$y,A $u,B $v):void { send_both<B,A>($y,$x,$v,$u); }
function append_value<T>(vector<T> &$v,T $next):void { $v[]=$next; }
function replace_value<T>(vector<T> &$v,T $next):void { $v[0]=$next; }
data struct Destination<A,B> {
	public A $first;
	public B $last;
	public function write<C>(C &$x,C $v):void { $x=$v; }
}
