<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Transient links kept outside serialized preparation facts. None owns its target. */
final class enum_type_links
{
	/** @var \WeakReference<ast_enum_declaration> */
	public \WeakReference $declaration;
	/** @var \WeakReference<nullable_enum_type_definition>|null */
	public ?\WeakReference $nullable = null;
	/** @var \WeakReference<runtime_function>|null */
	public ?\WeakReference $from_value = null;
	/** @var \WeakReference<runtime_function>|null */
	public ?\WeakReference $try_from_value = null;
}

/** Nominal enum identity; case ranges and backing facts are shared by every occurrence of this declaration. */
final class enum_type_definition extends type_definition implements nullable_provider
{
	use copyable_value_type;
	use concrete_async_task;
	use collection_specializations;

	/** STATIC PROPERTIES */
	/** @var \WeakMap<enum_type_definition,enum_type_links>|null */
	private static ?\WeakMap $links = null;

	/** PROPERTIES */
	private string $cpp_scope;
	private string $cpp_name;

	public ast_enum_declaration $declaration {
		get => self::$links[$this]->declaration->get() ?? throw new \LogicException('Enum declaration has expired');
	}

	public nullable_enum_type_definition $nullable {
		get {
			$links = self::$links[$this];
			$type = $links->nullable?->get();
			if ($type === null) {
				$type = new nullable_enum_type_definition($this);
				$links->nullable = \WeakReference::create($type);
			}
			return $type;
		}
	}

	/** PREP FACTS */
	/** Prepared fact: null until all cases validate. The source backing can differ from compact native storage. */
	private ?type_definition $backing = null;
	/** Prepared fact: validated minimum, including ordinal positions for text. Read only after backing settles. */
	private int $minimum /** int64 */;
	/** Prepared fact: upper bound of all validated case values or text ordinals. */
	private int $maximum /** int64 */;
	/** Prepared fact: an explicit integer width constrains every physical use of this declaration. */
	private bool $fixed_width;
	/** Prepared fact: immutable enum_value signature, published at the declaration gate before body readers. */
	private ?runtime_function $value_function = null;
	/** Prepared fact: immutable case-name binding; shared across call sites. */
	private ?runtime_function $name_function = null;

	/** CONSTRUCTOR */
	/** Bind the enum identity to its declaration and derive its native qualified name. */
	public function __construct(ast_enum_declaration $declaration)
	{
		parent::__construct($declaration->name());
		self::$links ??= new \WeakMap();
		$links = new enum_type_links();
		$links->declaration = \WeakReference::create($declaration);
		self::$links[$this] = $links;
		$this->cpp_scope = Cpp_Identifier::record_namespace($declaration->namespace, $declaration->short_name);
		$this->cpp_name = $this->cpp_scope . '::' . Cpp_Identifier::source($declaration->short_name);
	}

	/** METHODS */
	public function storage_facts(): int /** uint32 */
	{
		return Value_Storage::STORABLE | Value_Storage::NATIVE | Value_Storage::CARRIER | Value_Storage::OPTIONAL_ELEMENT;
	}

	public function backing(): type_definition
	{
		return $this->backing ?? throw new \LogicException('Enum declaration is not prepared');
	}

	public function storage(): type_definition
	{
		$backing = $this->backing();
		return Physical_Storage::enum_storage($backing, $this->fixed_width, $this->minimum, $this->maximum);
	}

	/** Publish canonical references and immutable helper signatures after every case succeeds. */
	public function settle(type_definition $backing, bool $fixed_width, int $minimum /** int64 */, int $maximum /** int64 */): void
	{
		$this->value_function = new runtime_function('enum_value', [$this], $backing,
			$backing->scalar_kind() === value_kind::string ? 'scpp_enum_value_' . Cpp_Identifier::qualified_path($this->name)
				: 'static_cast<' . $backing->cpp_type() . '>', $backing->cpp_headers()[0]);
		$links = self::$links[$this];
		$links->from_value = null;
		$links->try_from_value = null;
		$this->name_function = new runtime_function('enum_name', [$this], type_string::instance(),
			'scpp_enum_name_' . Cpp_Identifier::qualified_path($this->name), type_string::instance()->cpp_headers()[0]);
		$this->fixed_width = $fixed_width;
		$this->minimum = $minimum;
		$this->maximum = $maximum;
		$this->backing = $backing;
	}

	public function constant_dispatch(): ?constant_dispatch
	{
		// Every accepted backing has distinct signed-word values or dense text ordinals.
		$this->backing();
		return constant_dispatch::enum_switch;
	}

	public function invalidate_storage(): void
	{
		$this->backing = null;
	}

	public function prepared(): bool
	{
		return $this->backing !== null;
	}

	/** Signed-word-backed cases can initialize namespace storage without ownership work. */
	public function supports_global_storage(): bool
	{
		return $this->backing?->integer_fits_int64() ?? false;
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	public function supports_instance_field(): bool
	{
		return true;
	}

	public function supports_cooperative_parameter(): bool
	{
		return $this->prepared() && Collection_Transport::matches('cooperative', 'parameter_enums', $this->backing());
	}

	public function supports_async_parameter(): bool
	{
		return true;
	}

	public function cpp_trivial_value(): bool
	{
		return true;
	}

	/** Nominal equality is universal. Ordering delegates its result type to the integer comparison family. */
	public function binary_result(binary_operator $operator, type_definition $right): ?type_definition
	{
		if ($right !== $this) return null;
		if ($operator->ordering() && $this->backing()->integer_fits_int64()) {
			$integer = type_registry::integer();
			return $integer->binary_result($operator, $integer);
		}
		return in_array($operator,
			[binary_operator::equal, binary_operator::not_equal, binary_operator::identical, binary_operator::not_identical], true)
			? type_bool::instance() : null;
	}

	/** Order only plain peers. All admitted integer backing domains fit the normalized signed word. */
	public function prepare_binary(ast_binary_expression $value): void
	{
		if (!$value->operator->ordering()) {
			parent::prepare_binary($value);
			return;
		}
		$result = $this->binary_result($value->operator, $value->right->type_def());
		if ($result === null || $value->left->type_def() !== $this) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported binary operands or operator');
		}
		$value->settle_binary($result, type_registry::integer(), value_conversion::integer_widen, value_conversion::integer_widen);
	}

	/** Emit only the equality operators admitted for this nominal identity. */
	public function lower_cpp_binary(binary_operator $operator, string $left, string $right, type_definition $right_type, bool $typed_initializer = false): string
	{
		$sign = match ($operator) {
			binary_operator::equal, binary_operator::identical => '==',
			binary_operator::not_equal, binary_operator::not_identical => '!=',
			default => throw new \LogicException('Unprepared enum operator'),
		};
		return '(' . $left . ' ' . $sign . ' ' . $right . ')';
	}

	public function cpp_namespace(): string
	{
		return $this->cpp_scope;
	}

	public function nullable_type(): type_definition
	{
		return $this->nullable;
	}

	public function cpp_type(): string
	{
		return $this->cpp_name;
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return $this->storage()->cpp_headers();
	}

	/** Reuse the concrete callable path; static_cast is a native expression, not a template instantiation. */
	public function value_function(): runtime_function
	{
		return $this->value_function ?? throw new \LogicException('Enum value signature is not prepared');
	}

	public function from_value_function(): runtime_function
	{
		return $this->lookup_function(false);
	}

	/** Reuse or rebuild the runtime signature for the selected enum lookup mode. */
	private function lookup_function(bool $nullable): runtime_function
	{
		$links = self::$links[$this];
		$cached = $nullable ? $links->try_from_value : $links->from_value;
		$function = $cached?->get();
		if ($function !== null) return $function;
		$backing = $this->backing();
		if ($nullable && $backing->scalar_kind() !== value_kind::string) throw new \LogicException('Nullable enum lookup is unavailable');
		$name = $nullable ? 'enum_try_from_value' : 'enum_from_value';
		$input = $backing->scalar_kind() === value_kind::string ? $backing : type_int64::instance();
		$function = new runtime_function($name, [$input], $nullable ? $this->nullable : $this,
			'scpp_' . $name . '_' . Cpp_Identifier::qualified_path($this->name), $input->cpp_headers()[0]);
		if ($nullable) $links->try_from_value = \WeakReference::create($function);
		else $links->from_value = \WeakReference::create($function);
		return $function;
	}

	/** Integer backing values use the binding's direct cast; other operations publish a helper. */
	public function helper_usage(dependency_use $operation): int /** uint8 */
	{
		return $operation === dependency_use::enum_value && $this->backing()->scalar_kind() !== value_kind::string ? 0 : $operation->value;
	}

	/** Select a concrete helper without allocating a call-site signature. */
	public function helper_function(dependency_use $use): runtime_function
	{
		return match ($use) {
			dependency_use::enum_from_value => $this->from_value_function(),
			dependency_use::enum_try_from_value => $this->lookup_function(true),
			dependency_use::enum_value => $this->value_function(),
			dependency_use::enum_name => $this->name_function ?? throw new \LogicException('Enum name signature is not prepared'),
		};
	}
}
