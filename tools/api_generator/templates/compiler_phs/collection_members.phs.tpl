    use collection_keyed_store { override lower_cpp_replace; override lower_cpp_store; }
    public override function write_type(): type_definition { return $this->@element@; }
    public override function iteration_value_type(): type_definition { return $this->@element@; }
    public override function prepare_key(ast_expression $key): void {
        if ($key->type_def() !== @key@) {
            throw new diagnostic($key->source(), $key->byte_start(), '@kind@ index requires ' . @key@->name);
        }
    }
    public function lower_cpp_key(ast_expression $syntax, string $key): string {
        return @key@->lower_cpp_exact_argument($syntax, value_conversion::identity, $key);
    }
    public override function lower_cpp_index(ast_expression $key, string $receiver, string $index): string {
        return '(' . $receiver . ').at(' . $this->lower_cpp_key($key, $index) . ')';
    }
    public function lower_cpp_write(string $receiver, string $key, string $value): string {
        return $receiver . '.set(' . $key . ', ' . $value . ')';
    }
    public override function lower_cpp_empty(): string { return $this->cpp_type() . '{}'; }
    public override function cardinality_result(collection_cardinality $operation): ?type_definition {
        if ($operation === collection_cardinality::count) { return type_int64::instance(); }
        return type_bool::instance();
    }
    public override function lower_cpp_cardinality(collection_cardinality $operation, string $receiver): string {
        return '(' . $receiver . ').' . ($operation === collection_cardinality::count ? 'size()' : 'empty()');
    }
