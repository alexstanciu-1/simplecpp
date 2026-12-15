	use ordered_keyed_store;

	public function prepare_key(ast_expression $key): void
	{
		if (!$key->prepare_exact_operand(@key@::instance())) {
			throw new diagnostic($key->source(), $key->byte_start(), 'String index requires ' . @key@::instance()->name);
		}
	}

	public function write_type(): type_definition
	{
		return @value@::instance();
	}

	public function byte_replace_access(): ?byte_index_access
	{
		return byte_index_access::@access@;
	}

	public function lower_cpp_key(ast_expression $syntax, string $key): string
	{
		return 'static_cast<' . @key@::instance()->cpp_type() . '>(' . $key . ')';
	}

	public function lower_cpp_write(string $receiver, string $key, string $value): string
	{
		return '(' . $receiver . ').@method@(' . $key . ', ' . $value . ')';
	}
