        $p = $this->probe($key,__scpp_key_hash($key));
        if ($p < 0) {return 0;}
        return $p;
