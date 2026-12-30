    public function survives_clear(int $pos,V $target):int {
        $snapshot = __runtime_sparse_read($this->slots,$pos,"value");
        $cleared = $this->clear();
        if (__scpp_key_equal($snapshot,$target)) {return 1;}
        return 0;
    }
    public function matches(K $needle,V $target):int {
        $count = 0;
        $p = 0;
        while ($p >= 0) {
            $p = $this->next_live($p);
            if ($p === 0) {return $count;}
            $k = __runtime_sparse_read($this->slots,$p-1,"key");
            $v = __runtime_sparse_read($this->slots,$p-1,"value");
            if (__scpp_key_equal($k,$needle)) {$count = $count + 1;}
            if (__scpp_key_equal($v,$target)) {$count = $count + 2;}
        }
        return $count;
    }
