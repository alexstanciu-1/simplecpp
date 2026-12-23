export data struct Box<T> implements List<T>, Appendable<T>, IndexReplaceable<T,int> {
    private buffer<T> $items;
    public function append(T $x):void {
        $this->items->grow_to($this->items->initialized_count()+1);
        $this->items->construct_next($x);
    }
    public function at(int $i):T {return $this->items->read_initialized($i);}
    public function replace(int $i,T $v):void {$this->items->replace_initialized($i,$v);}
    public function get():T {return $this->items->read_initialized(0);}
    public function clear():void {$this->items->clear();}
    public function size():int {return $this->items->initialized_count();}
}
export data struct PairStore<V,K> implements Collection<V> {
    private buffer<K> $keys;
    private buffer<V> $values;
    public function store(K $k,V $v):void {
        $this->keys->grow_to(1);
        $this->values->grow_to(1);
        $this->keys->construct_next($k);
        $this->values->construct_next($v);
    }
    public function first():V {return $this->values->read_initialized(0);}
    public function size():int {return $this->values->initialized_count();}
    public function value_at(int $i):V {return $this->values->read_initialized($i);}
    public function key():K {return $this->keys->read_initialized(0);}
}
export data struct Dict<V,K> where K:HashKey implements Map<V,K>,IndexInsertable<V,K> {
 private buffer<K> $keys;
 private buffer<V> $values;
 public function size():int {return $this->keys->initialized_count();}
 public function find(K $key):int {
    $i=0;
    while ($i < $this->keys->initialized_count()) {
        $x=$this->keys->read_initialized($i);
        if (__scpp_key_equal($x,$key)) {return $i;}
        $i=$i+1;
    }
    return $i;
 }
 public function at(K $key):V {return $this->values->read_initialized($this->find($key));}
 public function has(K $key):bool {return $this->find($key) < $this->keys->initialized_count();}
 public function value_at(int $i):V {return $this->values->read_initialized($i);}
 public function key_at(int $i):K {return $this->keys->read_initialized($i);}
 public function fail_after_key(K $key):void {
    $i=$this->keys->initialized_count();
    $this->keys->grow_to($i+1);
    $this->values->grow_to($i+1);
    $this->keys->construct_next($key);
    try { $this->values->construct_next($this->values->read_initialized($i)); }
    finally { $this->keys->truncate($this->values->initialized_count()); }
 }
 public function put(K $key,V $v):void {
    $i=$this->find($key);
    if ($i < $this->keys->initialized_count()) {
       $this->values->replace_initialized($i,$v);
       return;
    }
    $this->keys->grow_to($i+1);
    $this->values->grow_to($i+1);
    $this->keys->construct_next($key);
    try { $this->values->construct_next($v); } finally { $this->keys->truncate($this->values->initialized_count()); }
 }
}
