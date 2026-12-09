    public override function iteration_key_type(): ?type_definition { return type_int64::instance(); }
    public override function iteration_method(): ?ast_function_declaration { return null; }
    public override function lower_cpp_iteration_storage(bool $keyed): string {
        return 'scpp::int64 iteration_limit{}; scpp::int64 iteration_position{}; ';
    }
    public override function lower_cpp_iteration_initialize(string $receiver, string $prefix = ''): string {
        return $prefix . 'iteration_limit = (' . $receiver . ').iteration_limit(); ' . $prefix . 'iteration_position = 0;';
    }
    public override function lower_cpp_iteration_next(string $receiver, string $value, ?string $key, string $prefix = ''): string {
        $call = '(' . $receiver . ').iteration_next(' . $prefix . 'iteration_position, ' . $prefix . 'iteration_limit, ';
        if ($key === null) { return $call . $value . ')'; }
        return $call . $key . ', ' . $value . ')';
    }
    public override function lower_cpp_element_read(string $receiver, string $index): string {
        return '(' . $receiver . ').at(' . $index . ')';
    }
    public override function lower_cpp_append_value(string $receiver, string $value): string {
        return '(' . $receiver . ').append(' . $value . ')';
    }
