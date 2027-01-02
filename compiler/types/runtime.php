<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Runtime call preparation checks module availability for fixed and overloaded bindings. */
interface published_runtime_call
{
	public ?string $required_module {
		get;
	}
}

/** Supported declaration-based queries of the target record layout. */
enum layout_query: string
{
	case size = 'layout_sizeof';
	case alignment = 'layout_alignof';
	case offset = 'layout_offsetof';
	case field_size = 'layout_field_sizeof';

	public function takes_field(): bool
	{
		return $this === self::offset || $this === self::field_size;
	}
}

/** Immutable published function signature and C++ binding, e.g. strlen(string): int. */
class runtime_function implements callable_signature, call_inputs, published_runtime_call, prepared_call_target
{
	/** PROPERTIES */
	private string $source_name;
	/** @var type_definition[] Non-owning canonical parameter types in call order. */
	public private(set) array $parameters /** list<type_definition> */;
	private type_definition $result;
	public private(set) string $symbol;
	public private(set) string $header;
	public private(set) ?string $adapter_flavor;
	/** Emit the exact native first argument type when it selects a C++ overload. */
	public private(set) bool $overloaded_first;
	/** Native member binding; operand zero is the receiver, with mutability in the reference masks. */
	public private(set) bool $receiver_method;
	/** A written type qualifier selects the binding and is absent from its operands. */
	public private(set) bool $type_qualified;
	/** Unknown bindings may retain receiver storage beyond the call. */
	public private(set) bool $retains_receiver;
	public private(set) int $required_parameters /** uint32 */;
	/** One bit per mutable reference argument in the generated signature. */
	protected private(set) int $reference_mask /** uint32 */;
	protected private(set) int $const_reference_mask /** uint32 */;

	/** CONSTRUCTOR */
	/**
	 * @param type_definition[] $parameters
	 * @param string[]|null $parameter_names Published named-call labels in declaration order.
	 * @param array<class-string,bool> $retained_slot_types Eligible exact types in a variadic tail retained by the receiver.
	 * @param array<class-string,bool> $value_tail_types Exact scalar types accepted after fixed inputs for a synchronous call.
	 * @param string[] $php_argument_labels Diagnostic labels for slots with a published PHP admission policy.
	 */
	public function __construct(string $name, array $parameters /** list<type_definition> */, type_definition $result, string $symbol, string $header, ?string $adapter_flavor = null, ?int $required_parameters /** uint32 */ = null, int $reference_mask /** uint32 */ = 0, bool $overloaded_first = false, int $const_reference_mask /** uint32 */ = 0, bool $receiver_method = false, bool $retains_receiver = true, bool $type_qualified = false, public private(set) ?string $required_module = null, public private(set) ?string $full_arity_argument = null, public private(set) ?array $parameter_names /** list<string>|null */ = null, public private(set) bool $exact_arguments = false, public private(set) bool $free_receiver = false, public private(set) bool $fresh_owner = false, public private(set) array $retained_slot_types /** array<class-string,bool> */ = [], public private(set) array $php_argument_labels /** list<string> */ = [], public private(set) int $php_exact_inputs /** uint32 */ = 0, public private(set) array $value_tail_types /** array<class-string,bool> */ = [], public private(set) ?int $borrowed_local /** uint32 */ = null,
		public private(set) bool $synchronous_reader = false, public private(set) ?string $policy_name = null,
		public private(set) ?string $service_name = null)
	{
		$this->retains_receiver = $retains_receiver;
		$this->type_qualified = $type_qualified;
		$this->receiver_method = $receiver_method;
		$this->const_reference_mask = $const_reference_mask;
		$this->reference_mask = $reference_mask;
		$this->overloaded_first = $overloaded_first;
		$this->source_name = $name;
		$this->required_parameters = $required_parameters ?? count($parameters);
		$this->parameters = $parameters;
		$this->result = $result;
		$this->symbol = $symbol;
		$this->header = $header;
		$this->adapter_flavor = $adapter_flavor;
	}

	/** METHODS */
	public function parameter_type(int $index /** uint32 */): type_definition
	{
		return $this->parameters[$index];
	}

	public function accepts_argument_count(int $supplied /** uint32 */): bool
	{
		return $supplied >= $this->required_parameters && ($this->value_tail_types !== [] || $supplied <= count($this->parameters));
	}

	/** Compact providers cannot pass a generated native container in either direction. */
	public function requires_collection_bridge(): bool
	{
		$result = $this->result->result_protocol()?->payload_type ?? $this->result;
		if (self::projected_container($result)) return true;
		foreach ($this->parameters as $type) {
			if (self::projected_container($type)) return true;
		}
		return false;
	}

	/** One native symbol may serve several source policies with distinct authored implementations. */
	public function role_key(): string
	{
		// Native overloads may share a symbol even when their ordinary exports differ.
		return json_encode([$this->symbol, $this->policy_name, array_map(static fn(type_definition $type) => $type->name, $this->parameters)], JSON_THROW_ON_ERROR);
	}

	/** Qualified SDK aliases must agree on native argument passing as well as the symbol.
	 * @return array<string,mixed>
	 */
	public function physical_signature(): array
	{
		$inputs = [];
		foreach ($this->parameters as $slot => $type) {
			$inputs[] = [$type->name, $this->is_reference($slot), $this->is_const_reference($slot)];
		}
		$signature = ['symbol'=>$this->symbol, 'header'=>$this->header, 'inputs'=>$inputs, 'result'=>$this->result->name,
			'required'=>$this->required_parameters, 'full_arity_argument'=>$this->full_arity_argument];
		// Metadata order assigns the wire tag. The module publisher qualifies the corresponding native layout.
		$domain = $this->retained_slot_types ?: $this->value_tail_types;
		if ($domain) {
			$service = $this->service_name ?? throw new \LogicException('Unpublished native pack');
			$signature['pack'] = [
				'entry' => 'scpp_' . str_replace(':', '_', $service) . '_pack',
				'retained' => $this->retained_slot_types !== [],
				'tags' => array_map(static fn(string $class): string => $class::instance()->name, array_keys($domain)),
			];
		}
		return $signature;
	}

	public function is_reference(int $index /** uint32 */): bool
	{
		return ($this->reference_mask & (1 << $index)) !== 0;
	}

	public function is_const_reference(int $index /** uint32 */): bool
	{
		return ($this->const_reference_mask & (1 << $index)) !== 0;
	}

	/** A PHP value parameter is typed unless its publication requires an exact operand or writable slot. */
	public function php_value_input(int $slot): bool
	{
		return !$this->is_reference($slot) && ($this->php_exact_inputs & (1 << $slot)) === 0;
	}

	public function direct_signature(): callable_signature
	{
		return $this;
	}

	public function name(): string
	{
		return $this->source_name;
	}

	/** Preserve the native ownership and writable-slot policy. @param type_definition[] $parameters */
	public function with_inputs(array $parameters /** list<type_definition> */, string $header): self
	{
		return clone($this, ['parameters' => $parameters, 'header' => $header]);
	}

	public function return_type_def(): type_definition
	{
		return $this->result;
	}

	/** STATIC METHODS */
	/** Weak maps preserve their own liveness policy and never bind to the standard map provider. */
	private static function projected_container(type_definition $type): bool
	{
		return $type instanceof native_index_storage_type && $type->supports_standard_projection();
	}
}

/** Checked inspection of the structured error on the wrapper itself. */
final class result_error_function extends runtime_function
{
	public function __construct(carrier_type_definition $receiver)
	{
		parent::__construct('error', [$receiver], type_registry::exception(), 'error', 'scpp/exception.hpp',
			const_reference_mask: 1, receiver_method: true, retains_receiver: false);
	}
}

/** Published runtime signatures selected by arity and one exact operand type: number_format or boxed has/remove. */
class runtime_overloads implements published_runtime_call
{
	/** PROPERTIES */
	/** @var array<int,array<string,runtime_function>> */
	public private(set) array $by_arity /** array<uint32,array<string,runtime_function>> */;
	/** @var array<int,runtime_function> Arity-only bindings whose selector operand is omitted. */
	public private(set) array $fixed /** array<uint32,runtime_function> */;
	/** Operand selecting the overload; receiver methods count the receiver as operand zero. */
	public private(set) int $argument_index /** uint32 */;
	public private(set) bool $receiver_method;

	/** CONSTRUCTOR */
	/** @param array<int,array<string,runtime_function>> $by_arity @param array<int,runtime_function> $fixed */
	public function __construct(array $by_arity /** array<uint32,array<string,runtime_function>> */, int $argument_index /** uint32 */ = 0, bool $receiver_method = false, public private(set) ?type_definition $list_context = null, public private(set) ?string $required_module = null, public private(set) bool $project_selector = false, array $fixed /** array<uint32,runtime_function> */ = [])
	{
		$this->by_arity = $by_arity;
		$this->fixed = $fixed;
		$this->argument_index = $argument_index;
		$this->receiver_method = $receiver_method;
	}

	/** METHODS */
	/** Rank an exact selector before its published payload projection. @param array<string,runtime_function> $variants */
	public function selector_type(type_definition $source, array $variants /** array<string,runtime_function> */, flavor $flavor): type_definition
	{
		if ($this->variant($source, $variants) !== null || $source->operand_payload() === $source) return $source;
		if ($flavor !== flavor::php || ($this->project_selector && $source->result_protocol() !== null)) {
			return $this->project_selector ? $source->operand_payload() : $source;
		}

		$payload = $source->result_protocol() === null ? Resolved_Value::implicit_nullable_payload($source) : carrier_operand_payload($source);
		if ($payload === null) return $source;
		$candidate = $this->variant($this->payload_selector($payload), $variants);
		if ($candidate?->php_value_input($this->argument_index) || ($candidate === null && $this instanceof json_encoder_overloads)) {
			return $payload;
		}
		return $source;
	}

	/** Select the final published overload for the prepared type. @param array<string,runtime_function> $variants */
	public function variant(type_definition $source, array $variants): ?runtime_function
	{
		$binding = $variants[$source::class] ?? null;
		if ($binding !== null || !$this->list_context instanceof library_collection) return $binding;
		$collection = $source instanceof library_collection ? $source : library_collection::authored($source);
		return $collection === null ? null : ($variants[$collection->name] ?? null);
	}

	protected function payload_selector(type_definition $payload): type_definition
	{
		return Type_Resolution::published_collection($payload) ?? $payload;
	}

	/** STATIC METHODS */
	/** Resolve one pinned overload by supplied arity and canonical selector. '-' means no selector.
	 * @return array{runtime_function,int}
	 */
	public static function published_variant(string $key): array
	{
		[, $arity, $selector, $surface] = array_pad(explode(':', $key, 4), 4, null);
		$group = $surface !== null ? runtime_functions::resolve($surface) : null;
		if (!$group instanceof runtime_overloads || !preg_match('/^(0|[1-9][0-9]*)$/D', $arity)) {
			throw new \RuntimeException('Incompatible SDK overload group');
		}
		$binding = $selector === '-' ? ($group->fixed[$arity] ?? null) : null;
		foreach ($group->by_arity[$arity] ?? [] as $variant) {
			if ($variant->parameters[$group->argument_index]->name === $selector) {
				if ($binding !== null) throw new \RuntimeException('Ambiguous SDK overload');
				$binding = $variant;
			}
		}
		if (!$binding instanceof runtime_function || $binding->required_module !== $group->required_module) {
			throw new \RuntimeException('Unknown SDK overload');
		}
		return [$binding, (int)$arity];
	}
}

/** Select only canonical authored archive collections by their exact arguments. */
final class runtime_archive_collection_overloads extends runtime_overloads
{
	/** @param array<int,array<string,runtime_function>> $by_arity */
	public function __construct(array $by_arity, int $argument_index, ?type_definition $list_context = null,
		public private(set) ?runtime_function $named_binding = null)
	{
		parent::__construct($by_arity, $argument_index, list_context: $list_context);
	}

	/** @param array<string,runtime_function> $variants */
	public function variant(type_definition $source, array $variants): ?runtime_function
	{
		$collection = library_collection::authored($source);
		if ($collection !== null) return $variants[$collection->name] ?? null;
		return $source === type_string::instance() || $source instanceof inline_box_type_definition ? ($variants[$source->name] ?? null) : null;
	}

	protected function payload_selector(type_definition $payload): type_definition
	{
		return $payload;
	}
}

/** A subject overload can also take ordered pattern and replacement collections. */
final class rewrite_rule_overloads extends runtime_overloads
{
	/** @param array<int,array<class-string<type_definition>,runtime_function>> $by_arity
	 * @param array<int,runtime_function> $fixed
	 * @param array<class-string<type_definition>,type_definition> $rule_types
	 */
	public function __construct(array $by_arity /** array<int,array<class-string<type_definition>,runtime_function>> */, int $argument_index, type_definition $list_context, bool $project_selector,
		string $required_module, public private(set) array $rule_types /** array<class-string,type_definition> */, public private(set) string $rule_header, array $fixed /** array<uint32,runtime_function> */ = [])
	{
		parent::__construct($by_arity, $argument_index, list_context: $list_context, required_module: $required_module, project_selector: $project_selector, fixed: $fixed);
	}
}

/** A PHP observation resolved through the operand's structural encoding capability. */
final class dump_contract extends runtime_overloads
{
	/** @param array<int,array<string,runtime_function>> $by_arity */
	public function __construct(array $by_arity, ?type_definition $list_context = null,
		public private(set) bool $portable = false)
	{
		parent::__construct($by_arity, list_context: $list_context);
	}
}

/** A declaration-based intrinsic with no runtime operands. */
final class layout_query_function extends runtime_function
{
	public private(set) layout_query $query;
	public private(set) record_type_definition $record;
	public private(set) ?ast_instance_field $field;

	/** Carry the declarations selected by preparation without evaluating source operands. */
	public function __construct(layout_query $query, record_type_definition $record, ?ast_instance_field $field)
	{
		parent::__construct($query->value, [], type_int64::instance(), '', '');
		$this->query = $query;
		$this->record = $record;
		$this->field = $field;
	}
}

/** Prepared, synchronous access to a standard collection's live values and optional dense keys. */
final class structural_collection
{
	public bool $text_key {
		get => $this->key_type === type_string::instance();
	}

	public function __construct(public private(set) type_definition $element, public private(set) string $values,
		public private(set) ?string $keys = null, public private(set) ?type_definition $key_type = null)
	{
	}
}

/** One synchronous observation of the prepared operand. */
final class dump_function extends runtime_function
{
	/** @param array<string,structural_collection> $collections */
	public function __construct(type_definition $input, public private(set) array $collections /** array<string,structural_collection> */,
		public private(set) bool $recursive)
	{
		parent::__construct('var_dump', [$input], type_void::instance(), '::scpp::dump_value', 'scpp/encoder.hpp', const_reference_mask: 1);
	}
}

/** Published leaf encoders also define the admissible fields of a data record. */
final class json_encoder_overloads extends runtime_overloads
{
	/** @param array<class-string<type_definition>,runtime_function> $encoders */
	public function __construct(array $encoders /** array<class-string<type_definition>,runtime_function> */, public private(set) string $record_header)
	{
		parent::__construct([1 => $encoders], required_module: 'runtime-json');
	}
}

/** Keep the borrowed argument and its concrete record declaration available to the calling unit. */
final class record_encode_function extends runtime_function
{
	/**
	 * @param array<string,structural_collection> $lists
	 * @param library_function[] $installed Selected JSON record encoders.
	 */
	public function __construct(public private(set) record_type_definition $target, type_definition $input, runtime_function $published, json_encoder_overloads $encoders,
		public private(set) array $lists /** array<string,structural_collection> */, public private(set) array $installed = [])
	{
		parent::__construct($published->name(), [$input], $published->return_type_def(), '::scpp::json::encode_fields',
			$encoders->record_header, const_reference_mask: 1, required_module: $encoders->required_module);
	}
}

/** Published scalar and sequence readers for a typed record destination. */
final class json_decoder_contract extends runtime_overloads
{
	public private(set) ?library_function $nominal_primitives;
	public private(set) ?library_function $nominal_sequences;

	/** @param array<class-string<type_definition>,string> $sequences */
	public function __construct(public private(set) string $header, public private(set) array $sequences /** array<class-string<type_definition>,string> */ = [],
		public private(set) ?library_function $nominal_text = null, public private(set) ?string $nominal_text_error = null,
		?library_function $nominal_primitives = null, ?library_function $nominal_sequences = null)
	{
		parent::__construct([], required_module: 'runtime-json');
		$this->nominal_primitives = $nominal_primitives;
		$this->nominal_sequences = $nominal_sequences;
	}
}

/** One data constructor input after resolving the reader and missing-field behavior. */
final class prepared_decode_field
{
	public function __construct(public private(set) ast_instance_field $field, public private(set) type_definition $leaf,
		public private(set) ?structural_collection $list, public private(set) bool $sequence, public private(set) ?string $reader,
		public private(set) bool $required, public private(set) int|bool|string|null $default /** int64|bool|string|null */,
		public private(set) ?ast_collection_expression $sequence_default, public private(set) ?string $bulk_reader)
	{
	}
}

/** A reachable schema. Recursive edges refer to the same record through the binding's name index. */
final class prepared_decode_schema
{
	/** @var list<prepared_decode_field> Constructor order includes inherited fields. */
	public private(set) array $fields = [];

	public function __construct(public private(set) record_type_definition $type)
	{
	}

	public function append(prepared_decode_field $field): void
	{
		$this->fields[] = $field;
	}
}

/** The selected source reader and its validated graph of constructor inputs. */
final class record_decode_function extends runtime_function
{
	public private(set) bool $nominal_sequences;

	/**
	 * @param array<string,prepared_decode_schema> $schemas
	 * @param array<string,structural_collection> $lists
	 * @param library_function[] $record_steps Selected staged reader operations by name.
	 */
	public function __construct(public private(set) record_type_definition $target, public private(set) json_decoder_contract $contract, public private(set) bool $cursor,
		public private(set) array $schemas, public private(set) array $lists /** array<string,structural_collection> */,
		public private(set) ?library_function $nominal_text = null, bool $nominal_sequences = false,
		public private(set) bool $nominal_tree = false, public private(set) bool $recursive_tree = false,
		public private(set) array $record_steps = [])
	{
		$this->nominal_sequences = $nominal_sequences;
		$result = $target->record_result();
		$input = $cursor ? ($nominal_text?->parameters[0] ?? type_json_pull_reader::instance()) : type_string::instance();
		parent::__construct($cursor ? 'decode' : 'json_decode_as', [$input],
			$cursor ? $target->default_type() : $result, $result->cpp_type() . ($cursor ? '::from_cursor' : '::from_text'),
			$contract->header, const_reference_mask: 1, required_module: $contract->required_module,
			synchronous_reader: $cursor && $nominal_text !== null);
	}
}

/** The selected traversal and callback signature for a typed collection transform. */
final class collection_transform_function extends runtime_function
{
	public private(set) int $source_index /** uint8 */;

	public function __construct(runtime_factory $operation, type_definition $input, ?type_definition $callable,
		type_definition $output, public private(set) bool $filter)
	{
		$this->source_index = $operation->collection_source_index();
		$parameters = $callable === null ? [$input] : ($this->source_index === 1 ? [$callable, $input] : [$input, $callable]);
		parent::__construct($operation->name, $parameters, $output, $operation->name,
			$output->cpp_headers()[0], const_reference_mask: 1 << $this->source_index);
	}
}

/** PHP kind observations inspect a box at runtime or use the prepared source type. */
final class php_kind_predicate extends runtime_overloads
{
	public function __construct(public private(set) value_kind $kind)
	{
		parent::__construct([]);
	}
}

/** Membership walks native collection values and stops at the first equal element. */
final class collection_membership_function extends runtime_function
{
}

/** The argument still evaluates once when its kind is statically known. */
final class prepared_kind_predicate extends runtime_function
{
	public function __construct(string $name, type_definition $type, public private(set) value_kind $kind, public private(set) ?bool $answer)
	{
		parent::__construct($name, [$type], type_bool::instance(), $name, '', const_reference_mask: 1);
	}
}

/** Free factory names are visible before their operand-dependent signatures are known. */
interface inferred_runtime_factory
{
}

/** Bind one position search and a conditional owned value read to the same receiver. */
final class prepared_map_lookup extends runtime_function
{
	public function __construct(type_definition $result, public private(set) ast_collection_call $probe,
		public private(set) ast_collection_call $read, public private(set) ast_instance_field $values,
		public private(set) bool $immediate = false, public private(set) ?ast_collection_call $erase_expired = null)
	{
		parent::__construct('map_lookup', [$probe->receiver->type_def(), $probe->arguments[0]->type_def()], $result, '', '');
	}

	/** The parent consumes presence directly, without publishing an optional value. */
	public static function immediate_for(ast_expression $expression): ?self
	{
		if (!$expression instanceof ast_binary_expression || $expression->operator !== binary_operator::coalesce
			|| !$expression->left instanceof ast_index_expression) return null;
		$plan = $expression->left->collection_call?->runtime_binding();
		return $plan instanceof self && $plan->immediate ? $plan : null;
	}
}

/** Record filters with observable retirement reuse their output across visits. */
enum scan_delivery
{
	case read;
	case snapshot;
	case cursor;
}

/** Ordinary provider calls and per-visit values selected for a synchronous transform or membership test. */
final class prepared_collection_scan extends runtime_function
{
	public private(set) scan_delivery $delivery;
	public private(set) int $source_index /** uint8 */;

	/** Fixed byte arrays supply their own logical extent and indexed read. */
	public function __construct(ast_call_expression $site, public private(set) ast_expression $source,
		public private(set) ?ast_collection_call $limit, public private(set) ?ast_collection_call $read,
		public private(set) ast_produced_binding $item,
		public private(set) ?ast_collection_call $read_key, public private(set) ?ast_produced_binding $key,
		public private(set) ?ast_produced_binding $callback, public private(set) ?ast_expression $predicate,
		public private(set) ?ast_produced_binding $needle, public private(set) ?ast_collection_literal $output)
	{
		$this->source_index = $source === $site->arguments[0] ? 0 : 1;
		$this->delivery = scan_delivery::read;
		$element = $read?->type_def();
		$receiver = $source->member_type();
		if ($element !== null && Resolved_Value::record_layout($element) === $element
			&& $receiver instanceof published_collection_application && $receiver->standard_arguments()) {
			$this->delivery = $predicate && !$needle && ($element->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)
				? scan_delivery::cursor : scan_delivery::snapshot;
		}
		parent::__construct($site->name, array_map(static fn($arg) => $arg->type_def(), $site->arguments),
			$output?->type_def() ?? type_bool::instance(), '', '');
	}
}

/** A synchronous packed-box transform reuses the ordinary value and key cursor. */
final class prepared_boxed_collection_transform extends runtime_function
{
	public private(set) int $source_index /** uint8 */;

	public function __construct(ast_call_expression $site, public private(set) ast_expression $source,
		public private(set) ast_produced_binding $item, public private(set) ast_produced_binding $callback,
		public private(set) ast_call_expression $invoke, public private(set) bool $filter)
	{
		$this->source_index = $source === $site->arguments[0] ? 0 : 1;
		parent::__construct($site->name, array_map(static fn($arg) => $arg->type_def(), $site->arguments),
			$source->type_def(), '', '');
	}
}

/** A standard fill factory delivers a guarded construction through the selected provider. */
final class prepared_collection_factory extends runtime_function
{
	public function __construct(string $name, public private(set) ast_collection_literal $construction)
	{
		$type = $construction->type_def();
		if (!$type instanceof published_collection_application || !($shape = $type->standard_arguments())) {
			throw new \LogicException('Expected a prepared standard collection fill');
		}
		parent::__construct($name, [type_registry::integer(), $shape->collection_element()], $type, '', '');
	}
}

/** Publication selects the result family. The resolved provider supplies its count and fill signature. */
final class collection_fill_factory implements inferred_runtime_factory
{
	public function __construct(public private(set) string $name, public private(set) string $family)
	{
	}

	public function bind(type_definition $element): ?runtime_function
	{
		$collection = Type_Resolution::collection($this->family, $element, null);
		return $collection instanceof filled_collection_type ? $collection->filled_function() : null;
	}
}

/** PHP's argument aliases prepare the canonical owned text vector before boxing its live prefix. */
final class prepared_mixed_arguments extends runtime_function
{
	public function __construct(string $name, type_definition $result, public private(set) record_type_definition $vector,
		public private(set) buffer_type_definition $values)
	{
		parent::__construct($name, [], $result, '', '', fresh_owner: true);
	}
}

/** Published free functions whose signatures depend on source operand types. */
enum runtime_factory implements inferred_runtime_factory
{
	case entry_arguments;
	case entry_mixed_arguments;
	case array_map;
	case array_filter;
	case in_array;
	case collection_map;
	case collection_filter;
	case sequence_map;
	case sequence_filter;
	case keyed_map;
	case keyed_filter;

	/** The source follows the mapper or needle only in the PHP callback-first and membership forms. */
	public function collection_source_index(): int /** uint8 */
	{
		return match ($this) {
			self::array_map, self::in_array => 1,
			self::entry_arguments, self::entry_mixed_arguments => throw new \LogicException('No collection operand'),
			default => 0,
		};
	}
}

/** Published callback input, subject-specific adapters and their capture flags. */
final class regex_callback_overload_row
{
	public private(set) type_definition $input;
	/** @var array<class-string,string> */
	public private(set) array $headers /** array<class-string,string> */;
	public private(set) int $flags /** int32 */;

	/** @param array<class-string,string> $headers */
	public function __construct(type_definition $input, array $headers /** array<class-string,string> */, int $flags /** int32 */)
	{
		$this->input = $input;
		$this->headers = $headers;
		$this->flags = $flags;
	}
}

/** Published PHP callback row types, keyed by canonical source type name. */
final class regex_callback_overloads extends runtime_overloads
{
	/** @param array<string,regex_callback_overload_row> $rows
	 * @param array<class-string,type_definition> $subjects Subject class to falseable result.
	 * @param array<class-string,type_definition> $pattern_inputs
	 */
	public function __construct(public private(set) string $name, public private(set) bool $table, private int $allowed_flags, private array $rows /** array<string,regex_callback_overload_row> */, private array $subjects /** array<class-string,type_definition> */, public private(set) array $pattern_inputs /** array<class-string,type_definition> */)
	{
		parent::__construct([], argument_index: $table ? 0 : 1,
			list_context: isset($subjects[type_vector_string::class]) ? type_vector_string::instance() : null, required_module: 'runtime-regex');
	}

	/** The SDK grants the generated family together. Pin its complete input and output domain.
	 * @return array<string,mixed> */
	public function callback_profile(): array
	{
		$rows = $subjects = [];
		foreach ($this->rows as $name => $row) {
			$rows[$name] = [$row->flags, array_values($row->headers)];
		}
		foreach ($this->subjects as $type => $result) $subjects[$type::instance()->name] = $result->name;
		return ['table'=>$this->table, 'allowed'=>$this->allowed_flags, 'rows'=>$rows, 'subjects'=>$subjects,
			'patterns'=>array_values(array_map(static fn(type_definition $type) => $type->name, $this->pattern_inputs))];
	}

	/** Resolve a concrete adapter from the row type of its single string-producing callback. */
	public function binding(?type_definition $row, ast_expression $site, ?type_definition $subject = null, ?type_definition $pattern = null): regex_callback_function
	{
		$variant = $this->rows[$row?->name ?? ''] ?? null;
		if ($variant === null) throw new diagnostic($site->source(), $site->byte_start(), 'Unsupported callback row for ' . $this->name);
		$subject ??= type_string::instance();
		$result = $this->subjects[$subject::class] ?? throw new diagnostic($site->source(), $site->byte_start(), 'Unsupported subject type for ' . $this->name);
		return new regex_callback_function($this->name, $variant->input, $this->table, $variant->headers[$subject::class], true, $variant->flags, $this->allowed_flags, $subject, $result, $pattern);
	}
}

/** Regex consumes owned-callable values synchronously. The concrete adapter borrows each callable for one native call. */
final class regex_callback_function extends runtime_function
{
	public private(set) owned_callable_type $callback;

	/** Resolve the canonical capture callback and the ordered hash used by the array form. */
	public function __construct(string $name, type_definition $input, public private(set) bool $table, string $header, bool $count_output = false, public private(set) ?int $capture_flags = null, private int $allowed_flags = 0, ?type_definition $subject = null, ?type_definition $result = null, ?type_definition $pattern = null)
	{
		$string = type_string::instance();
		$this->callback = callable_signature_index::element(new callback_type_definition($string, [$input]));
		$subject ??= $string;
		$parameters = $table
			? [Type_Resolution::collection('hash', $this->callback, $string), $subject]
			: [$pattern ?? $string, $this->callback, $subject];
		$required = count($parameters);
		$parameters[] = type_int64::instance();
		$count_mask = $count_output ? 1 << count($parameters) : 0;
		if ($count_output) $parameters[] = type_int64::instance();
		if ($capture_flags !== null) $parameters[] = type_int64::instance();
		parent::__construct($name, $parameters, $result ?? type_result_or_false_string::instance(), ($capture_flags === null ? '::scpp::regex::replace_callback' : '::scpp::regex::replace_capture_callback'), $header,
			required_parameters: $required, reference_mask: $count_mask, const_reference_mask: (1 << $required) - 1, required_module: 'runtime-regex');
	}

	/** Borrow a callable for the duration of replacement, walking table entries in insertion order. */
	public function adapter(int $arity): cpp_inline_adapter
	{
		$names = $this->table ? ['table', 'subject', 'limit', 'count', 'flags'] : ['pattern', 'callback', 'subject', 'limit', 'count', 'flags'];
		$params = [];
		for ($i = 0; $i < $arity; ++$i) {
			$params[] = new cpp_adapter_parameter($this->parameters[$i], $names[$i],
				match (true) {
					$this->is_reference($i) => cpp_adapter_mode::reference,
					$this->is_const_reference($i) => cpp_adapter_mode::const_reference,
					default => cpp_adapter_mode::value,
				});
		}
		$limit = $arity === $this->required_parameters ? '-1' : 'limit';
		$counted = $arity >= $this->required_parameters + 2;
		$count_argument = $counted ? ($this->table ? ', pattern_count' : ', count') : '';
		$flags = $arity === $this->required_parameters + 3 ? 'flags' : '0';
		if ($this->capture_flags !== null) {
			$count_argument = ', ' . ($counted ? ($this->table ? '&pattern_count' : '&count') : 'nullptr') . ', ' . $flags;
		}
		$input = $this->callback->signature->inputs[0]->cpp_type();
		$body = "\tauto invoke = [](const void* ctx, $input input) -> scpp::string {\n"
			. "\t\treturn (*static_cast<const " . $this->callback->cpp_type() . "*>(ctx))(static_cast<$input&&>(input));\n\t};\n";
		$headers = [$this->header];
		if ($this->table) {
			$headers[] = 'scpp/value_error.hpp';
			if ($this->capture_flags !== null) {
				$invalid = $this->capture_flags < 0 ? "($flags & ~{$this->allowed_flags}LL) != 0" : "$flags != $this->capture_flags";
				$body .= "\tif ($invalid) throw scpp::ValueError(\"capture flags do not match callback row\");\n";
			}
			$result = $this->return_type_def()->cpp_type();
			$subject = $this->parameters[1]->cpp_type();
			$body .= ($limit === 'limit' ? "\tif (limit < -1) throw scpp::ValueError(\"regex limit must be -1 or nonnegative\");\n" : '')
				. "\tauto current = subject;\n\tscpp::int64 pos = 0;\n\tauto stop = table.iteration_limit();\n\tscpp::string pattern;\n"
				. "\t" . $this->parameters[0]->cpp_type() . "::iteration_output callback;\n"
				. ($counted ? "\tscpp::int64 total = 0, pattern_count;\n" : '')
				. "\twhile (table.iteration_next(pos, stop, pattern, callback)) {\n"
				. "\t\tauto replaced = {$this->symbol}(pattern, &callback.value, invoke, current, $limit$count_argument);\n"
				. "\t\tif (!replaced.has_value()) return replaced;\n"
				. ($counted ? "\t\ttotal += pattern_count;\n" : '')
				. "\t\tcurrent = replaced.value();\n\t}\n"
				. ($counted ? "\tauto result = {$result}{static_cast<{$subject}&&>(current)};\n\tcount = total;\n\treturn result;\n"
					: "\treturn {$result}{static_cast<{$subject}&&>(current)};\n");
		} else {
			$body .= "\treturn {$this->symbol}(pattern, &callback, invoke, subject, $limit$count_argument);\n";
		}
		return new cpp_inline_adapter($this->name(), $params, $this->return_type_def(), $body, false,
			headers: $headers, body_types: [$this->callback]);
	}
}

/** The variadic tail consists of exact caller slots whose lifetime preparation has proven. */
final class borrowed_slot_function extends runtime_function
{
	public private(set) runtime_function $binding;

	/** @param type_definition[] $parameters Fixed published operands followed by the prepared slots. */
	public function __construct(runtime_function $signature, array $parameters /** list<type_definition> */)
	{
		$this->binding = $signature;
		parent::__construct($signature->name(), $parameters, $signature->return_type_def(), $signature->symbol, $signature->header,
			const_reference_mask: $signature->const_reference_mask, free_receiver: true, retains_receiver: $signature->retains_receiver);
	}

	public function is_reference(int $index /** uint32 */): bool
	{
		return $index >= count($this->binding->parameters);
	}
}
