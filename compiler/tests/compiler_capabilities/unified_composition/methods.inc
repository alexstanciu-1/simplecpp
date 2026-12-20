data struct Choice<A,B> {
	public A $first;
	public B $last;
	public function choose<C>(C $x, C $y, bool $take):C {
		$q C=$x;
		if ($take) { $q=$y; }
		return $q;
	}
	public function read<C>(const C &$x):C { return $x; }
	public function increment<C>(C $x):C where C:Integer { $x+=10; return $x; }
	public function lookup<C>(const hash<B,C> &$table, C $key):B where C:HashKey { return $table[$key]; }
}
