data struct Probe<A,B> {
	public A $first;
	public B $second;

	public function rewrite<C>(C $x, C $y):C {
		$x=$y;
		$y=$x;
		return $x;
	}
}

function publish_pair<T>(T &$first,T &$second,T $v):T {
	$old T=$first;
	$first=$v;
	$second=$old;
	return $second;
}

function distribute<T>(T &$x,T &$y,T $a,T $b):void {
	$x=$a;
	$y=$b;
}

function reversed<T>(T &$x,T &$y,T $a,T $b):void {
	distribute<T>($y,$x,$a,$b);
}

function advance_one<T>(T &$x):void where T:Integer {
	$x+=1;
}
