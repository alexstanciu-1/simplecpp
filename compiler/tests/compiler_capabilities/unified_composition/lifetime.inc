data struct Probe<A,B> {
	public A $first;
	public B $second;

	public function rewrite<C>(C $x, C $y):C {
		$x=$y;
		$y=$x;
		return $x;
	}
}
