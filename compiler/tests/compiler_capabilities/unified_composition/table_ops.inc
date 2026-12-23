enum TableTag:int {case Low=-123;case High=7;}
function lookup<T,K>(const hash<T,K> &$h,K $key):T where K:HashKey {
	return $h[$key];
}
function store_entry<T,K>(hash<T,K> &$h,K $key,T $next):T where K:HashKey {
	$h[$key]=$next;
	return $h[$key];
}
function store_last<T,K>(T $next,K $key,hash<T,K> &$h):T where K:HashKey {
	$h[$key]=$next;
	return $h[$key];
}
function fixed_entry<T>(hash<T,int> &$h,int $key,T $next):T {
	$h[$key]=$next;
	return $h[$key];
}
function delegate_read<T,K>(const hash<T,K> &$h,K $key):T where K:HashKey {
	return lookup<T,K>($h,$key);
}
data struct Index<A,B> where A:HashKey {
	public A $first;
	public B $last;
	public function read<C>(const hash<C,A> &$h):C {return $h[$this->first];}
}
