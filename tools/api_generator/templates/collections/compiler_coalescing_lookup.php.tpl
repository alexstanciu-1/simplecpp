	public function lower_cpp_coalescing_lookup(ast_expression $key, string $receiver, string $index): string
	{
		return $receiver . '.@coalescing_lookup@(' . $this->lower_cpp_key($key, $index) . ')';
	}
