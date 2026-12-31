	use concrete_async_task;

	private string $native_name;

	public function __construct(type_definition $value, type_definition $key)
	{
		parent::__construct(@family@ . '<' . $value->name . ',' . $key->name . '>', $value, $key);
@presence@
		$owner = Resolved_Value::record_owner($value);
		$this->shared_lookup = ($owner === $value) && (Resolved_Value::storage_mode($value) === value_storage_mode::shared)
			&& !Resolved_Value::allows_absence($value)
			? new runtime_function('@shared_lookup_source@', [$this, $key], $owner->payload->shared,
				'@shared_lookup_member@', $this->cpp_headers()[0], const_reference_mask: 3, receiver_method: true, php_exact_inputs: 2)
			: null;
		$this->native_name = Cpp_Identifier::collection_name('hash', $value) . '_by_' . Cpp_Identifier::qualified_path($key->name);
	}
