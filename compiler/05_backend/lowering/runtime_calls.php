<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/native_fields.php';
require_once __DIR__ . '/native_values.php';
require_once __DIR__ . '/collection_algorithms.php';

/**
 * Resolved native passing mode with an already evaluated operand.
 * Stage 3: carry each captured operand with its selected native passing mode.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M09')]
final readonly class lowered_runtime_argument
{
	/** @param list<int|string|scalar_place> $captures */
	public function __construct(public string $kind, public int|string|scalar_place $value, public array $captures = [], public ?lowered_layout $row = null)
	{
	}

	public static function word_kind(type_definition $type, runtime_function $fn, int $slot): string
	{
		if ($type->scalar_kind() === value_kind::boolean) return 'bool';
		return ($fn->overloaded_first && $slot === 0) || $fn->exact_arguments ? 'exact_int' : 'int';
	}
}

/**
 * Operation selected at a published native API boundary.
 * Stage 3: bind native access only through the published API operation.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::PHYSICAL_RESOLUTION)]
#[MigrationPending('M03')]
enum native_access
{
	case function_call;
	case method;
	case construct;
	case field;
	case borrow;
	/** SDK procedure receiving a caller-owned output slot and synchronous input addresses. */
	case output_slot;
}

/**
 * Freeze the native adapter recipe while its prepared types are available.
 * Stage 3: preserve the selected native recipe after prepared types leave scope.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::SIGNATURES)]
#[MigrationPending('M15')]
final class lowered_native_adapter
{
	/** @var string[] */
	public private(set) array $headers;
	public private(set) string $lambda;
	/** @var array<mixed> Logical signature frozen before the source types leave lowering. */
	public private(set) array $signature;
	/** Capture-free body that the C++ emitter can declare once per source unit. */
	public private(set) ?string $shared_symbol;

	/** Freeze the native parameter spellings and result conversion for both emitters. */
	public function __construct(cpp_inline_adapter $adapter, ?type_definition $table = null, ?type_definition $callable = null, bool $shared = false)
	{
		$inputs = [];
		foreach ($adapter->parameters as $parameter) $inputs[] = [$parameter->type->name, $parameter->mode->name];
		$this->signature = [$adapter->pattern, $adapter->variant, $inputs, $adapter->result->name,
			$adapter->pointer_result, $adapter->noexcept, array_column($adapter->body_types, 'name')];
		$headers = $adapter->headers;
		$parameters = [];
		$alias = '';
		foreach ($adapter->parameters as $p) {
			if ($p->type === $callable) {
				$parameters[] = "auto $p->name";
				continue;
			}
			if ($p->type instanceof fixed_array_type && Physical_Storage::byte_member($p->type->element)) {
				$parameters[] = "const unsigned char* $p->name";
				continue;
			}
			if ($p->type === $table) {
				$view = 'scpp_ir::callback_table_view<' . $table->value_type->signature->inputs[0]->cpp_type() . '>';
				$parameters[] = "const $view& table";
				$alias = 'using ' . $table->cpp_type() . " = $view;" . "\n";
				continue;
			}
			$parameters[] = $p->declaration();
			array_push($headers, ...$p->type->cpp_headers());
		}
		$this->headers = array_unique($headers);
		$result = !$adapter->pointer_result && $adapter->result instanceof carrier_type_definition ? ' -> ' . $adapter->result->cpp_type() : '';
		$this->lambda = '[](' . implode(', ', $parameters) . ")$result {\n" . $alias . $adapter->body . '}';
		$this->shared_symbol = $shared ? 'enum_adapter_' . hash('sha256', $this->lambda) : null;
	}
}

/**
 * Select a checked backing conversion, a nullable lookup or a text projection.
 * Stage 3: distinguish checked conversion, nullable lookup and text projection before emission.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONVERSIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION)]
#[MigrationPending('M06')]
enum enum_case_use
{
	case membership;
	case lookup;
	case try_lookup;
	case name;
	case value;
}

/**
 * Settled case constants of a nominal enum at an application-defined helper call.
 * Stage 3: bind the same nominal case constants for direct and projected helper calls.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M03')]
final class lowered_enum_cases
{
	public private(set) string $name;
	public private(set) enum_case_use $use;
	/** @var lowered_constant[] Published cases keyed by their source spelling. */
	public private(set) array $cases /** array<string,lowered_constant> */;

	/** @param lowered_constant[] $cases */
	public function __construct(string $name, enum_case_use $use, array $cases /** array<string,lowered_constant> */)
	{
		$this->name = $name;
		$this->use = $use;
		$this->cases = $cases;
	}
}

/**
 * The fixed SDK entry takes the published prefix and a borrowed span of tagged arguments.
 * Retained entries point to caller storage already proven live by preparation.
 * Stage 3: keep the tagged span live through the fixed SDK call.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::LIFETIME)]
#[MigrationPending('M09')]
final class lowered_argument_pack
{
	public private(set) string $entry;
	public private(set) int $start;
	/** @var list<int> */
	public private(set) array $tags = [];

	/** @param array{entry:string,retained:bool,tags:list<string>} $pack
	 * @param list<type_definition> $parameters
	 */
	public function __construct(array $pack, int $start, array $parameters)
	{
		$this->entry = $pack['entry'];
		$this->start = $start;
		foreach (array_slice($parameters, $start) as $parameter) {
			$tag = array_search($parameter->name, $pack['tags'], true);
			if ($tag === false) throw new \LogicException('Unqualified argument pack tag');
			$this->tags[] = $tag;
		}
	}
}

/**
 * Native binding with its arguments in parameter order and an explicit destination.
 * Stage 3: bind both argument forms to the published runtime convention.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::PROVIDERS)]
#[MigrationPending('M09')]
final class lowered_runtime_call implements lowered_operation
{
	/** PROPERTIES */
	public private(set) bool $in_slot = false;
	public private(set) ?lowered_argument_pack $pack = null;
	/** @var array<mixed>|null Stable declaration and overload facts, without native spelling. */
	public private(set) ?array $declaration = null;
	public private(set) ?lowered_constant_table $constant_table;

	/** CONSTRUCTOR */
	/** @param lowered_runtime_argument[] $arguments @param array<string,mixed>|null $abi */
	public function __construct(public private(set) string $operation,
		public private(set) string $header,
		public private(set) array $arguments,
		public private(set) ?scalar_place $result,
		public private(set) native_access $access = native_access::function_call,
		public private(set) ?lowered_native_adapter $adapter = null,
		public private(set) bool $float_result_bits = false,
		public private(set) ?string $policy_argument = null,
		public private(set) ?array $abi = null,
		public private(set) ?binary_operator $arithmetic = null,
		public private(set) ?lowered_box_plan $box_plan = null,
		public private(set) ?lowered_enum_cases $enum_cases = null, ?runtime_function $binding = null,
		?lowered_constant_table $constant_table = null)
	{
		$this->constant_table = $constant_table;
		if ($binding === null) return;
		$parameters = $binding->parameters;
		if ($binding instanceof borrowed_slot_function || $binding instanceof Collection_IO) $binding = $binding->binding;
		$signature = $binding->physical_signature();
		if (isset($signature['pack'])) {
			$start = $binding instanceof mysqli_id_slice_binding ? $binding->required_parameters : count($binding->parameters);
			$this->pack = new lowered_argument_pack($signature['pack'], $start, $parameters);
		}
		$this->declaration = [$binding->service_name ?? $binding->name(), $binding->adapter_flavor,
			$policy_argument === null ? null : $binding->policy_name, $signature['inputs'], $signature['result']];
	}

	/** METHODS */
	/** The caller owns an inactive destination and publishes it only on normal return. */
	public function construct_in_slot(): void
	{
		$this->in_slot = true;
	}

	public function may_throw(): bool
	{
		return true;
	}

	/** STATIC METHODS */
	/** A nullary provider factory initializes fresh storage using its own declaration identity. */
	public static function construct(runtime_function $fn, scalar_place $place): self
	{
		return new self(ltrim($fn->symbol, ':'), $fn->header, [], $place,
			native_access::construct, policy_argument: $fn->full_arity_argument, binding: $fn);
	}

	/** The same checked owner conversion is used for application calls and precompiled support. */
	public static function require_exception(scalar_place $slot): self
	{
		$handle = type_registry::exception();
		$recipe = new cpp_inline_adapter('require_exception', [
			new cpp_adapter_parameter($handle, 'error', cpp_adapter_mode::const_reference),
		], type_void::instance(), $handle->lower_cpp_require('error'),
			false, headers: $handle->scalar_conversion_headers(value_conversion::require_owner));
		return new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
			[new lowered_runtime_argument('exception', $slot)], null, adapter: new lowered_native_adapter($recipe));
	}
}

/**
 * Bind prepared library signatures to typed operands shared by both emitters.
 * Stage 3: bind both argument forms to the published runtime convention.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::PROVIDERS)]
#[MigrationPending('M09')]
trait Lowered_Runtime_Calls
{
	use Lowered_Native_Fields, Lowered_Native_Values, Lowered_Collection_Algorithms;

	/** SDK validation proves that the list record consists of one compact field. */
	private function collection_prefix(scalar_place $owner, ?record_type_definition $type = null): scalar_place
	{
		$layout = $this->function->layouts[$owner->type];
		$field = array_key_first($layout->fields);
		$element = $type?->application->arguments[0] ?? type_string::instance();
		if (count($layout->fields) !== 1 || $layout->fields[$field] !== 'sequence'
			|| $layout->buffer_slot($field) !== compact_buffer::slot($element)) {
			throw new \LogicException('Expected one compact buffer at the SDK boundary');
		}
		return $this->function->field($owner, $field);
	}

	/** Copy the startup argument bytes into the already selected canonical text vector. */
	private function snapshot_entry_arguments(ast_call_expression $site, scalar_place $destination): scalar_place
	{
		$this->requirements?->require_at('entry-arguments', $site);
		$values = $this->collection_prefix($destination);
		$this->function->instructions[] = new lowered_runtime_call('entry.arguments', '', [], $values, native_access::output_slot);
		return $values;
	}

	/** Only the verified compact fields cross the module boundary.
	 * @return list<lowered_runtime_argument> */
	private function map_outputs(scalar_place $owner): array /** list<lowered_runtime_argument> */
	{
		$layout = $this->function->layouts[$owner->type];
		if (array_values($layout->fields) !== array_fill(0, 4, 'sequence')) throw new \LogicException('Unqualified map output');
		$fields = [];
		foreach ($layout->fields as $name => $storage) {
			$fields[] = new lowered_runtime_argument('sequence_ref', $this->function->field($owner, $name));
		}
		return $fields;
	}

	/** A renderer borrows one private capture row for the duration of a synchronous call. */
	private function render_argument(Collection_IO $fn, lowered_closure $renderer): lowered_runtime_argument
	{
		$row = $fn->callback->signature->inputs[0];
		$layout = $row instanceof record_type_definition ? $this->declarations->layout($row, $this->function, true) : null;
		if ($layout && array_values($layout->fields) !== array_fill(0, $row->application->origin->standard_family === 'hash' ? 4 : 1, 'sequence')) {
			throw new \LogicException('Unqualified capture row');
		}
		return new lowered_runtime_argument($fn->binding->table ? 'render_entry' : 'render',
			new scalar_place($renderer->entry->name, 'function'), $renderer->captures, $layout);
	}

	/** Use the native cursor only when both the source and its copied callback row have published storage. */
	private static function transform_row(type_definition $source): ?string
	{
		if (!self::published_text_collection($source)) return null;
		$row = $source->iteration_value_type();
		if (native_index_layout::of($row) === null) return null;
		$name = self::native_value_name($row);
		return Lowered_Callables::capture_row($name) ? $name : null;
	}

	/** A stable occurrence can lend storage only to a read-only parameter.
	 * Map named operands after checking the written position, including an explicit receiver. */
	private static function reader_borrow(ast_call_expression|ast_new_expression $site, int $written /** uint32 */): bool
	{
		return $site instanceof ast_call_expression && ($site->stable_reads & (1 << $written)) !== 0
			&& $site->runtime_binding()->is_const_reference($site->formal_slot($written));
	}

	/** Complete the checked conversion, or snapshot an earlier borrow, before later operands run. */
	private function reader_string(ast_expression $argument, int $conversion /** uint16 */, bool $stable): scalar_place
	{
		return !$stable && $this->borrowed_string($argument)
			? $this->materialize_string($argument, $conversion) : $this->string_operand($argument, $conversion);
	}

	/** The native transform loop transports a signed word, a byte or an owned text slot. */
	private static function transform_slot(type_definition $type): bool
	{
		return $type->signed_word_scalar() || Physical_Storage::byte_member($type) || $type->scalar_kind() === value_kind::string;
	}

	/**
	 * Select a published operation with supported argument conversions and passing modes.
	 * Stage 3: retain provider qualification when sharing argument adaptation.
	 */
	#[Migrated('M09')]
	#[Action('runtime_call')]
	#[Consumes(Contract::SEMANTIC_CALL)]
	#[Produces(Contract::PHYSICAL_CALL)]
	private function runtime_binding(ast_call_expression|ast_new_expression $site, type_definition $output): ?runtime_function
	{
		if ($site instanceof ast_new_expression) {
			if (!$output instanceof runtime_handle_type || $site->unpacked) return null;
			$fn = $site->runtime_factory;
			$receiver = null;
		} else {
			if (!$site->has_direct_signature()) return null;
			$receiver = $site->receiver;
			$fn = $site->runtime_binding();
		}
		if ($fn instanceof library_function || $fn instanceof runtime_byte_operation || !$fn instanceof runtime_function || in_array($fn->name(), ['enum_from_value', 'enum_try_from_value', 'enum_name', 'enum_value'], true)) return null;
		if ($fn instanceof mysqli_id_slice_binding || ($fn instanceof borrowed_slot_function && $fn->binding instanceof mysqli_retained_binding)) return $fn;
		if ($fn instanceof Collection_IO || $fn instanceof record_encode_function || $fn instanceof result_error_function) {
			return $fn->return_type_def() === $output ? $fn : null;
		}
		if ($fn->type_qualified) $receiver = null;
		$table = $fn->parameters[0] ?? null;
		$native_presence = $table instanceof key_presence_type && self::published_optional_collection($table) && $fn === $table->presence_function();
		$boxed_method = $fn->receiver_method && $receiver?->type_def() instanceof boxed_type_definition
			&& ($fn->parameters[0] ?? null) === $receiver->type_def() && in_array($fn->name(), ['has', 'remove', 'clear'], true);
		if ($receiver !== null && ((!$boxed_method && $receiver->type_def()->scalar_kind() !== value_kind::string && vector_storage_kind::of($receiver->type_def()) !== vector_storage_kind::strings && !$receiver->type_def() instanceof type_json_pull_reader && !($fn->free_receiver && self::native_handle($receiver->member_type()))) || !empty($site->named->slots))) return null;
		$private_clear = $boxed_method && $table instanceof inline_box_type_definition
			&& inline_box_type_definition::has_private_tables() && $fn->name() === 'clear';
		if (($fn->receiver_method && !$native_presence && !$boxed_method && !$receiver?->type_def() instanceof type_json_pull_reader && !(($fn->parameters[0] ?? null) instanceof text_builder_type) && ($fn->parameters[0] ?? null)?->scalar_kind() !== value_kind::string) || $fn->return_type_def() !== $output
			|| $fn->symbol === '' || ($fn->header === '' && $fn->service_name === null && !$private_clear) || ($fn->overloaded_first && !$fn->parameters[0]->signed_word_scalar() && $fn->parameters[0]->scalar_kind() !== value_kind::floating)) return null;
		if ($fn instanceof collection_transform_function) {
			$source = $fn->parameters[$fn->source_index];
			if (self::box_kind($source) !== null) return $fn;
			if (!$source instanceof native_index_storage_type && !($source instanceof fixed_array_type && Physical_Storage::byte_member($source->element))) return null;
			if (count($fn->parameters) === 2 && self::transform_row($source) !== null) {
				if ($fn->filter) return $source === $output ? $fn : null;
				if (self::mapped_rows($site) !== null) return null;
				return self::native_integer_hash($output) !== null || self::string_hash($output)
					|| Lowered_Declarations::native_vector_storage($output) !== null ? $fn : null;
			}
			if (count($fn->parameters) === 2 && (!self::transform_slot($source->iteration_value_type())
				|| !self::transform_slot($output->iteration_value_type()))) return null;
			return self::native_integer_hash($output) !== null || self::string_hash($output) || in_array(vector_storage_kind::of($output), [vector_storage_kind::integers, vector_storage_kind::strings], true) ? $fn : null;
		}
		if ($fn instanceof collection_membership_function) {
			$source = $fn->parameters[1];
			return self::native_integer_hash($source) !== null || self::string_hash($source)
				|| in_array(vector_storage_kind::of($source), [vector_storage_kind::integers, vector_storage_kind::strings, vector_storage_kind::flags, vector_storage_kind::floating], true) ? $fn : null;
		}
		$operands = $site instanceof ast_call_expression ? $site->runtime_operands($fn) : $site->arguments;
		foreach ($operands as $i => $argument) {
			$slot = $site->formal_slot($i);
			if (!isset($fn->parameters[$slot]) || $slot >= count($operands)) return null;
			$type = $fn->parameters[$slot];
			if ($fn instanceof regex_callback_function && native_index_layout::of($type) === native_index_layout::table && $type->collection_element() === $fn->callback && $site->conversion($i) === value_conversion::identity) continue;
			if ($fn instanceof regex_callback_function && $type === $fn->callback
				&& ($argument instanceof ast_callable_reference || $argument instanceof ast_lambda_expression
					|| ($argument instanceof ast_call_expression && $argument->type_def() instanceof owned_callable_type)
					|| ($argument instanceof ast_name_expression && $argument->local_binding() !== null))) continue;
			if ($type instanceof callback_type_definition && $type->result->scalar_kind() === value_kind::boolean && count($type->inputs) === 1 && $type->inputs[0]->signed_word_scalar() && $type->input_mode(0) === passing_mode::value && $type->reference_origin === null && $type->variadic_slot === null && !$fn->is_reference($slot)) continue;
			if ($this->declarations->carrier($type)?->native_input !== null && $fn->is_const_reference($slot) && !$fn->is_reference($slot)) continue;
			if (self::native_handle($type) && $fn->is_const_reference($slot) && !$fn->is_reference($slot) && self::native_extract($type, $argument, $site->conversion($i))) continue;
			if ($type->scalar_kind() === value_kind::string && !$fn->is_reference($slot) && self::box_kind($argument->type_def()) !== null && $site->conversion($i) === value_conversion::unbox_typed) continue;
			if (self::nullable_native_vector($argument->type_def()) && $argument->type_def()->payload_type === $type
				&& $fn->is_const_reference($slot) && !$fn->is_reference($slot) && $fn->borrowed_local !== $slot
				&& $site->conversion($i) === (value_conversion::EXTRACT | value_conversion::identity)) continue;
			if ($type->scalar_kind() === value_kind::string && !$fn->is_reference($slot) && $argument->type_def() instanceof carrier_type_definition
				&& $argument->type_def()->payload_type === $type && $site->conversion($i) === (value_conversion::EXTRACT | value_conversion::identity)) continue;
			if (($type->signed_word_scalar() || $type->scalar_kind() === value_kind::floating) && !$fn->is_reference($slot) && $fn->borrowed_local !== $slot
				&& $argument->type_def() instanceof carrier_type_definition && $argument->type_def()->payload_type === $type
				&& $site->conversion($i) === (value_conversion::EXTRACT | value_conversion::identity)) continue;
			if ($type->scalar_kind() === value_kind::floating && !$fn->is_reference($slot) && $fn->borrowed_local !== $slot
				&& $site->conversion($i) === value_conversion::numeric_floating) continue;
			// These providers consume the prepared integer word. A reference still needs matching storage.
			if ($type->signed_word_scalar() && !$fn->is_reference($slot) && $fn->borrowed_local !== $slot
				&& (($fn->name() === 'vector_filled' && $slot === 0) || ($fn->header === '' && $fn->service_name !== null))
				&& in_array($site->conversion($i), [value_conversion::boolean_integer, value_conversion::integer_widen, value_conversion::integer_proven], true)) continue;
			if ($site->conversion($i) !== value_conversion::identity) return null;
			if ($slot === 0 && $fn->service_name === 'filesystem-scan-bridge' && $type instanceof record_type_definition) continue;
			if (($fn instanceof borrowed_slot_function || $fn instanceof native_abi_function) && $fn->is_reference($slot)) continue;
			if (self::native_handle($type) && $fn->is_const_reference($slot)) continue;
			if (self::native_integer_hash($type) !== null && $fn->is_const_reference($slot) && !$fn->is_reference($slot)) continue;
			if (($type instanceof text_builder_type || $type instanceof type_file_lock_handle || self::native_collection($type) || vector_storage_kind::of($type) === vector_storage_kind::strings) && $fn->is_reference($slot)) continue;
			if ($type instanceof type_nullable_json_parse_error && $fn->is_reference($slot)) continue;
			if ($fn->receiver_method && (($slot === 0 && $type instanceof type_json_pull_reader) || $type->scalar_kind() === value_kind::string)) continue;
			if (($type->scalar_kind() === value_kind::string || in_array(vector_storage_kind::of($type), [vector_storage_kind::integers, vector_storage_kind::strings], true)) && $fn->is_const_reference($slot) && !$fn->is_reference($slot)) continue;
			if ($type->scalar_kind() === value_kind::string && !$fn->is_reference($slot) && (!$fn->is_const_reference($slot) || isset($fn->value_tail_types[$type::class]))) continue;
			if ($type->scalar_kind() === value_kind::null && $argument instanceof ast_keyword_expression && !$fn->is_reference($slot)) continue;
			if ($type->scalar_kind() === value_kind::floating && !$fn->is_reference($slot) && $fn->borrowed_local !== $slot) continue;
			if (self::box_kind($type) !== null && $fn->is_reference($slot)) continue;
			if (self::box_kind($type) !== null && $fn->is_const_reference($slot) && !$fn->is_reference($slot)) continue;
			if ($type->signed_word_scalar() && (!$fn->is_const_reference($slot) || $fn->borrowed_local !== $slot)) continue;
			if ($type->scalar_kind() !== value_kind::boolean || ($fn->is_const_reference($slot) && $fn->borrowed_local === $slot) || $fn->is_reference($slot)) return null;
		}
		return $fn;
	}

	/** Lower the prepared receiver and retained slot references for the installed mysqli call. */
	private function mysqli_retained_call(borrowed_slot_function $binding, ast_call_expression $site,
		?scalar_place $destination): lowered_runtime_call
	{
		$this->requirements?->require_at(mysqli_retained_binding::SERVICE, $site);
		$source = $site->receiver ?? throw new \LogicException('Retained call requires prepared receiver');
		$receiver = ($site->conversion(0) & value_conversion::EXTRACT) ? $this->checked_record_payload($source)
			: $this->record_source($source);
		$types = $this->string_operand($site->arguments[0], $site->conversion(1));
		$arguments = [new lowered_runtime_argument('mysqli_stmt', $receiver), new lowered_runtime_argument('string', $types)];
		foreach (array_slice($site->arguments, 1) as $argument) {
			$kind = match ($argument->type_def()) {
				type_int64::instance() => 'int_ref',
				type_float64::instance() => 'float_ref',
				type_string::instance() => 'string_ref',
				library_value::mixed_box->canonical(runtime_2: true) => 'mixed_ref',
				default => throw new \LogicException('Unexpected prepared retained slot'),
			};
			$arguments[] = new lowered_runtime_argument($kind, $this->reference($argument));
		}
		return new lowered_runtime_call($binding->symbol, '', $arguments, $destination, binding: $binding);
	}

	/** The vector owner is borrowed after all the ordinary operands have run. */
	private function mysqli_id_slice_call(mysqli_id_slice_binding $binding, ast_call_expression $site,
		?scalar_place $destination): lowered_runtime_call
	{
		$this->requirements?->require_at(mysqli_id_slice_binding::SERVICE, $site);
		$source = $site->receiver ?? throw new \LogicException('ID slice requires prepared receiver');
		$stable_receiver = self::reader_borrow($site, 0);
		if ($site->conversion(0) & value_conversion::EXTRACT) {
			$receiver = $this->checked_record_payload($source);
			if (!$stable_receiver) $receiver = $this->stage_record($receiver);
		} else {
			$receiver = $stable_receiver ? $this->record_source($source) : $this->snapshot_record($binding->parameters[0], $source);
		}
		$arguments = [new lowered_runtime_argument('mysqli_stmt', $receiver)];
		foreach (array_slice($site->arguments, 1, null, true) as $index => $argument) {
			$slot = $index + 1;
			$type = $binding->parameters[$slot];
			$conversion = $site->conversion($slot);
			if ($type->scalar_kind() === value_kind::string) {
				$stable = $index === array_key_last($site->arguments) || self::reader_borrow($site, $slot);
				$operand = new lowered_runtime_argument('string', $this->reader_string($argument, $conversion, $stable));
			} elseif ($type->scalar_kind() === value_kind::null) {
				$operand = new lowered_runtime_argument('null', 0);
			} else {
				$kind = $type->scalar_kind() === value_kind::floating ? 'float64_bits' : 'int';
				$operand = new lowered_runtime_argument($kind, $this->word_operand($type, $argument, $conversion));
			}
			$arguments[$slot] = $operand;
		}
		$ids = $this->reference($site->arguments[0]);
		$arguments[1] = new lowered_runtime_argument('sequence', $this->collection_prefix($ids, $binding->parameters[1]));
		ksort($arguments);
		return new lowered_runtime_call($binding->symbol, '', $arguments, $destination, binding: $binding);
	}

	/** SDK publication and application calls must agree on writable physical arguments. */
	public static function native_parameter_kind(type_definition $type, runtime_function $fn, int $slot, string $storage): string
	{
		if (!$fn->is_reference($slot)) return $storage;
		if ($type instanceof text_builder_type || self::native_collection($type)) return $storage . '_ref';
		return $type instanceof type_file_lock_handle ? 'file_lock_ref' : $storage;
	}

	/** Keep the owner stable while subsequent operands run. */
	private function byte_owner(ast_expression $argument): scalar_place
	{
		$place = $this->reference($argument);
		$type = $argument->type_def();
		if ($type instanceof buffer_type_definition) $place->bind_buffer(compact_buffer::owner($type));
		return $place;
	}

	/** Snapshot arguments in written order before placing them in native parameter order. */
	private function runtime_call(runtime_function $fn, ast_call_expression|ast_new_expression $site, ?scalar_place $destination): lowered_runtime_call|lowered_structural_export|lowered_root_result_error|scalar_instruction
	{
		if ($fn instanceof record_encode_function) {
			$destination ??= $this->native_value_slot('result_string');
			if ($fn->installed) return $this->json_record_encoder($site, $fn, $destination);
			return $this->structural_export($site->arguments[0], $destination, $fn->symbol, $fn->header, $fn->lists);
		}
		if ($fn instanceof result_error_function && $site instanceof ast_call_expression) {
			return $this->checked_result_error($site->receiver, $destination);
		}
		if ($fn instanceof borrowed_slot_function && $fn->binding instanceof mysqli_retained_binding
			&& $site instanceof ast_call_expression) {
			return $this->mysqli_retained_call($fn, $site, $destination);
		}
		if ($fn instanceof mysqli_id_slice_binding && $site instanceof ast_call_expression) {
			return $this->mysqli_id_slice_call($fn, $site, $destination);
		}
		$args = [];
		$operands = $site instanceof ast_call_expression ? $site->runtime_operands($fn) : $site->arguments;
		foreach ($operands as $i => $argument) {
			$slot = $site->formal_slot($i);
			$type = $fn->parameters[$slot];
			if ($slot === 0 && $fn->service_name === 'filesystem-scan-bridge' && $type instanceof record_type_definition) {
				$prefix = $this->collection_prefix($this->reference($argument), $type);
				$args[$slot] = new lowered_runtime_argument('sequence_ref', $prefix);
				continue;
			}
			if ($fn instanceof native_abi_function && $fn->is_reference($slot)) {
				if ($type instanceof record_type_definition) {
					$layout = $this->declarations->layout($type, $this->function);
					$fields = array_keys($fn->plan['record']['offsets']);
					if ($layout->fields !== array_fill_keys($fields, 'i64') || $layout->indices !== array_flip($fields)) {
						throw new \LogicException('Native output record layout mismatch');
					}
					$args[$slot] = new lowered_runtime_argument('record_out', $this->reference($argument));
					$args[] = new lowered_runtime_argument('record_stage', $this->function->place($layout->name));
					continue;
				}
				// Capture only the owner. Evaluate the live suffix after later operand effects.
				$args[$slot] = new lowered_runtime_argument('writable_bytes', $this->byte_owner($argument));
				continue;
			}
			if ($fn instanceof Collection_IO && $type instanceof record_type_definition) {
				if ($fn->is_reference($slot)) {
					// Reference binding selected a stable owner. Later arguments can replace its contents.
					$place = $this->reference($argument);
					$args[$slot] = $type->application->origin->standard_family === 'hash'
						? new lowered_runtime_argument('map_ref', $place)
						: new lowered_runtime_argument('sequence_ref', $this->collection_prefix($place, $type));
					continue;
				}
				$owner = ($site->conversion($i) & value_conversion::EXTRACT)
					? $this->checked_record_payload($argument) : $this->record_source($argument);
				// A later operand can replace the source. Finish the snapshot at its written position.
				if ($fn->abi === collection_abi::callback || ($i !== array_key_last($operands)
					&& array_any(array_slice($operands, $i + 1), static fn(ast_expression $arg): bool => !$arg->is_effect_free_literal()))) {
					$snapshot = $this->record_slot($type);
					$this->copy_record($snapshot, $owner, physical_operation::acquire);
					$owner = $snapshot;
				}
				$profile = $type->collection_projection($site->root()->type_availability);
				$values = $this->function->field($owner, $profile['values']);
				if ($fn->abi === collection_abi::callback && !$slot && $fn->binding->table) {
					$renderer = $this->runtime_renderer($argument, $fn->callback, $values);
					$args[0] = new lowered_runtime_argument('sequence', $this->function->field($owner, $profile['keys']));
					$table_renderer = $this->render_argument($fn, $renderer);
					continue;
				}
				$args[$slot] = new lowered_runtime_argument('sequence', $values);
				// Only the subject's keys participate in ordered replacements.
				if ($fn->abi === collection_abi::callback ? $slot === $fn->required_parameters - 1
					: ($fn->abi !== collection_abi::ordered_rules || $slot === 2)) {
					$keys = isset($profile['keys']) ? $this->function->field($owner, $profile['keys']) : null;
				}
				continue;
			}
			if ($fn instanceof collection_transform_function && $type instanceof fixed_array_type) {
				$args[$slot] = new lowered_runtime_argument('fixed_bytes', $this->fixed_source($argument));
				continue;
			}
			if (($fn instanceof collection_transform_function || $fn instanceof collection_membership_function)
				&& (native_index_layout::of($type) !== null || self::box_kind($type) !== null)) {
				// Traversal borrows the live field even if the callback replaces the source owner.
				$place = null;
				if ($argument instanceof ast_name_expression) $place = $this->reference($argument);
				elseif ($argument instanceof ast_field_expression && Resolved_Value::shared_payload($argument->receiver->type_def()) !== null) {
					$place = $this->record_field_place($argument, retain_shared: true);
				}
				if ($place !== null) {
					$args[$slot] = new lowered_runtime_argument(substr($type->cpp_type(), strlen('scpp::')), $place);
					continue;
				}
			}
			if ($fn instanceof collection_transform_function && count($fn->parameters) === 2 && $slot !== $fn->source_index) {
				$closure = $argument->type_def() instanceof owned_callable_type
					? $this->runtime_renderer($argument, $argument->type_def()) : $this->transform_closure($argument);
				$input = $fn->parameters[$fn->source_index]->iteration_value_type();
				$row = $input->scalar_kind() === value_kind::string ? 'string' : self::transform_row($fn->parameters[$fn->source_index]);
				$string_output = !$fn->filter && $fn->return_type_def()->iteration_value_type()->scalar_kind() === value_kind::string;
				$kind = $row !== null ? ($string_output ? "callback_$row" : $row . '_word_callback')
					: ($string_output ? 'word_string_callback' : 'word_callback');
				if (($box = self::box_kind($input)) !== null) $kind = $fn->filter ? $box->value . '_word_callback' : 'callback_box_' . $box->value;
				$args[$slot] = $closure instanceof lowered_closure
					? new lowered_runtime_argument($kind, new scalar_place($closure->entry->name, 'function'), $closure->captures)
					: new lowered_runtime_argument($kind, $this->callback_operand($argument));
				continue;
			}
			if ($slot === 0 && $fn->symbol === 'boxed.remove') {
				// Bind a writable receiver before the key. An expression receiver owns its temporary.
				$place = match (true) {
					$argument instanceof ast_field_expression && $argument->field_access !== null => $this->record_field_place($argument, retain_shared: true),
					$argument instanceof ast_name_expression,
					$argument instanceof ast_call_expression && $argument->reference_origin() !== null => $this->reference($argument),
					default => $this->box_operand($argument),
				};
				$args[$slot] = new lowered_runtime_argument($place->type . '_ref', $place);
				continue;
			}
			if ($fn instanceof borrowed_slot_function && $fn->is_reference($slot)) {
				$kind = match (true) {
					$type->scalar_kind() === value_kind::floating => 'float_ref',
					$type->signed_word_scalar() => 'int_ref',
					$type->scalar_kind() === value_kind::string => 'string_ref',
					$type instanceof boxed_type_definition => $type->name . '_ref',
					default => Scalar_Lowering::unsupported($argument),
				};
				$args[$slot] = new lowered_runtime_argument($kind, $this->reference($argument));
				continue;
			}
			if ($type->scalar_kind() === value_kind::null) {
				if (!$argument instanceof ast_keyword_expression) Scalar_Lowering::unsupported($argument);
				$args[$slot] = new lowered_runtime_argument('null', 0);
				continue;
			}
			if ($fn instanceof regex_callback_function && native_index_layout::of($type) === native_index_layout::table && $type->collection_element() === $fn->callback) {
				$table = $this->function->place('hash_callable');
				$this->initialize_hash($table, builtin_drop::hash_callable, $argument);
				$renderer = $this->runtime_renderer($argument, $fn->callback, $table);
				$args[$slot] = new lowered_runtime_argument('table_' . $renderer->contract->parameter_types[0], new scalar_place($renderer->entry->name, 'function'), [$table]);
				continue;
			}
			if (($fn instanceof regex_callback_function || $fn instanceof Collection_IO) && $type === $fn->callback) {
				$closure = match (true) {
					$argument instanceof ast_callable_reference => $this->named_closure($argument),
					$argument instanceof ast_lambda_expression => $this->closure($argument),
					$argument->type_def() instanceof owned_callable_type => $this->runtime_renderer($argument, $argument->type_def()),
					default => $this->locals[spl_object_id($argument->local_binding())] ?? null,
				};
				if (!$closure instanceof lowered_closure || !$closure->entry->string_result()) Scalar_Lowering::unsupported($argument);
				if ($fn instanceof Collection_IO) {
					$args[$slot] = $this->render_argument($fn, $closure);
					continue;
				}
				$row = $closure->entry->parameter_types[0] ?? '';
				if (!Lowered_Callables::capture_row($row)) Scalar_Lowering::unsupported($argument);
				$args[$slot] = new lowered_runtime_argument('callback_' . $row, new scalar_place($closure->entry->name, 'function'), $closure->captures);
				continue;
			}
			if ($type instanceof callback_type_definition) {
				$args[$slot] = new lowered_runtime_argument('byte_predicate', $this->callback_operand($argument));
				continue;
			}
			$plan = $this->declarations->carrier($type);
			if ($plan?->storage === carrier_storage::nullable_text) {
				if ($site->conversion($i) === value_conversion::identity && ($i === array_key_last($operands) || $fn->borrowed_local === $slot)) $place = $this->reference($argument);
				else {
					$place = $this->native_value_slot('nullable_string');
					$this->write_nullable_string($place, $argument, $site->conversion($i));
				}
				$args[$slot] = new lowered_runtime_argument($plan->native_input, $place);
				continue;
			}
			if (self::native_handle($type) || $type instanceof type_nullable_json_parse_error) {
				$conversion = $site instanceof ast_call_expression && $argument === $site->receiver && $argument->member_borrow !== null
					? value_conversion::EXTRACT | value_conversion::identity : $site->conversion($i);
				// Keep writable aliases intact. Non-place inputs (including collection reads)
				// use the same prepared producer and conversion as a native local initializer.
				$snapshot = !$fn->is_reference($slot) && self::native_handle($type)
					&& !$argument instanceof ast_name_expression && !$argument instanceof ast_field_expression
					&& !($argument instanceof ast_call_expression && $argument->reference_origin() !== null);
				if ($snapshot || self::native_extract($type, $argument, $conversion)) {
					$place = $this->opaque_slot($type);
					$this->write_native_value($place, $type, $argument, $conversion);
				} else {
					$place = $argument instanceof ast_field_expression && $argument->call_borrow
						? $this->collection_place($argument) : $this->reference($argument);
					if (!$fn->is_reference($slot) && $i !== array_key_last($operands) && $fn->borrowed_local !== $slot) $place = $this->opaque_slot($type, $place);
				}
				$args[$slot] = new lowered_runtime_argument(self::native_parameter_kind($type, $fn, $slot, $place->type), $place);
				continue;
			}
			if ($type instanceof type_json_pull_reader) {
				$reader = $this->reference($argument);
				if ($i !== array_key_last($operands)) $reader = $this->opaque_slot($type, $reader);
				$args[$slot] = new lowered_runtime_argument('json_pull_reader', $reader);
				continue;
			}
			if ($plan?->native_input !== null) {
				$carrier = $plan->direct;
				$slot_value = $this->function->place($carrier);
				$this->function->store($slot_value, $this->carrier_value($carrier, $argument, $site->conversion($i)));
				$args[$slot] = new lowered_runtime_argument($plan->native_input, $slot_value);
				continue;
			}
			if (($box = self::box_kind($type)) !== null && !$fn->is_reference($slot)) {
				$source = $this->box_operand($argument);
				if ($i !== array_key_last($operands) && $fn->borrowed_local !== $slot) {
					$copy = $this->function->place($box->value);
					$this->function->define(scalar_opcode::box_copy, [$copy, $source]);
					$this->function->instructions[] = new lowered_cleanup_local($box, $copy);
					++$this->next_guard;
					$source = $copy;
				}
				$args[$slot] = new lowered_runtime_argument($box->value, $source);
				continue;
			}
			if (($hash = self::native_integer_hash($type)) !== null) {
				if ($argument instanceof ast_name_expression && ($i === array_key_last($operands) || $fn->borrowed_local === $slot)) $place = $this->reference($argument);
				else {
					$place = $this->function->place($hash->value);
					$this->initialize_hash($place, $hash, $argument);
				}
				$args[$slot] = new lowered_runtime_argument(substr($type->cpp_type(), strlen('scpp::')), $place);
				continue;
			}
			if (vector_storage_kind::of($type) === vector_storage_kind::integers) {
				if ($fn->borrowed_local === $slot || ($argument instanceof ast_name_expression && $argument->type_def() === $type && $i === array_key_last($operands))) $place = $this->reference($argument);
				else {
					$place = $this->function->place('vector');
					$this->initialize_vector($place, $argument);
				}
				$args[$slot] = new lowered_runtime_argument('vector_int64', $place);
				continue;
			}
			if (vector_storage_kind::of($type) === vector_storage_kind::strings) {
				if ($fn->is_reference($slot)) {
					$args[$slot] = new lowered_runtime_argument('vector_string_ref', $this->reference($argument));
					continue;
				}
				$copy = $i !== array_key_last($operands) && $slot !== $fn->borrowed_local;
				$args[$slot] = new lowered_runtime_argument('vector_string', $this->string_vector_operand($argument, $copy));
				continue;
			}
			if ($type->scalar_kind() === value_kind::floating) {
				$args[$slot] = new lowered_runtime_argument('float64_bits', $this->word_operand($type, $argument, $site->conversion($i)));
				continue;
			}
			if ($type->scalar_kind() !== value_kind::string) {
				if ($fn->is_reference($slot)) {
					$kind = (self::box_kind($type)?->value ?? 'int') . '_ref';
					$args[$slot] = new lowered_runtime_argument($kind, $this->reference($argument));
				} else {
					$kind = lowered_runtime_argument::word_kind($type, $fn, $slot);
					$args[$slot] = new lowered_runtime_argument($kind, $type->signed_word_scalar() ? $this->word_operand($type, $argument, $site->conversion($i)) : $this->value($argument));
				}
				continue;
			}
			if ($fn instanceof native_abi_function && $argument instanceof ast_string_expression
				&& ($bytes = $argument->static_bytes($site->conversion($i))) !== null) {
				$args[$slot] = new lowered_runtime_argument('static_bytes', $bytes);
				continue;
			}
			$stable = $i === array_key_last($operands) || $slot === $fn->borrowed_local || self::reader_borrow($site, $i);
			$place = $this->reader_string($argument, $site->conversion($i), $stable);
			$args[$slot] = new lowered_runtime_argument('string', $place);
		}
		ksort($args);
		if ($fn->symbol === 'entry.environment') $this->requirements?->require_at('entry-environment', $site);
		if (in_array($fn->service_name, [Library_Query::FLOAT_FORMAT, Runtime_Requirements::JSON_PUBLICATION_FLOAT], true)) {
			$this->requirements?->require_at($fn->service_name, $site);
		}
		if (in_array($fn->service_name, ['process-peak-rss', 'process-current-rss', Runtime_Requirements::PROCESS_SHELL,
			Runtime_Requirements::PROCESS_CHILD, Runtime_Requirements::PROCESS_CHANNEL, Runtime_Requirements::PROCESS_FRAGMENT, 'regex-pcre2', Runtime_Requirements::REGEX_PREG_NUMBERED, 'boxed-json-proof', library_value::BOXED_SERVICE], true)) {
			$this->requirements?->require_at($fn->service_name, $site);
		}
		if ($fn->service_name === 'io-stdout-byte-sink') $this->requirements?->require_at('io-stdout-byte-sink', $site);
		if (in_array($fn->service_name, ['io-stream-owner-proof', Runtime_Requirements::IO_STREAM, Runtime_Requirements::IO_STDIO, Runtime_Requirements::IO_UNIX, Runtime_Requirements::FCGI_HOST, Runtime_Requirements::UI_GTK, Runtime_Requirements::WEBVIEW_HOST], true)) {
			$this->requirements?->require_at($fn->service_name, $site);
		}
		if ($fn->service_name === 'datetime-sleep') $this->requirements?->require_at('datetime-sleep', $site);
		if (in_array($fn->service_name, ['datetime-strtotime-companion', 'curl-lifecycle-companion', 'mysqli-connector-companion', Runtime_Requirements::MYSQLI_CURSOR], true)) {
			$this->requirements?->require_at($fn->service_name, $site);
		}
		if ($fn->symbol === 'mysqli.retained_stage') $this->requirements?->require_at(mysqli_retained_binding::SERVICE, $site);
		if ($fn->symbol === 'mysqli.id_slice_execute') $this->requirements?->require_at(mysqli_id_slice_binding::SERVICE, $site);
		if ($fn->service_name === 'datetime-clock') $this->requirements?->require_at('datetime-clock', $site);
		if (in_array($fn->service_name, ['datetime-utc-calendar', 'datetime-local-calendar'], true)) {
			$this->requirements?->require_at($fn->service_name, $site);
		}
		if (in_array($fn->service_name, ['filesystem-read', 'filesystem-write', 'filesystem-status', 'filesystem-measure', 'filesystem-mutation', 'filesystem-realpath', 'filesystem-scan-bridge', 'filesystem-snapshot', 'filesystem-stage', Runtime_Requirements::FILE_PIN, Runtime_Requirements::FILE_LOCK], true)) {
			$this->requirements?->require_at($fn->service_name, $site);
		}
		if ($fn instanceof Collection_IO) {
			if ($fn->abi === collection_abi::list_with_tail) {
				// The ordinary typed native call packs the prepared scalar tail. Only the list transport changes.
				return new lowered_runtime_call(ltrim($fn->binding->symbol, ':'), $fn->binding->header, $args, $destination, binding: $fn);
			}
			if ($fn->abi === collection_abi::callback) {
				if ($fn->binding->table) array_splice($args, 1, 0, [$table_renderer]);
				$row = $fn->binding->callback->signature->inputs[0];
				$kind = $row instanceof type_mixed ? 0 : (native_index_layout::of($row) === native_index_layout::dense ? 1 : 2);
				$mode = $fn->binding->table ? 2 : (int)($args[0]->kind === 'sequence');
				$args = [$args[0], new lowered_runtime_argument('int', $mode), $args[1],
					new lowered_runtime_argument('int', $kind), new lowered_runtime_argument('int', $fn->binding->capture_flags ?? 0),
					isset($keys) ? new lowered_runtime_argument('sequence', $keys) : new lowered_runtime_argument('omitted', 0),
					$args[2], $args[3] ?? new lowered_runtime_argument('int', -1),
					isset($args[4]) ? new lowered_runtime_argument('payload_out', $args[4]->value) : new lowered_runtime_argument('omitted_out', 0),
					$args[5] ?? new lowered_runtime_argument('int', 0)];
				if (!$fn->return_type_def()->result_protocol()?->payload_type instanceof record_type_definition) {
					return new lowered_runtime_call($fn->symbol, '', $args, $destination, native_access::output_slot);
				}
			}
			return $this->collection_output_call($fn, $args, $destination, $keys ?? null);
		}
		if ($fn instanceof native_abi_function) {
			foreach ($fn->plan['args'] as [$type, $from]) {
				if ($type !== 'i32' || !is_int($from)) continue;
				$word = $this->function->define(scalar_opcode::checked_integer, [$args[$from]->value], width: new lowered_integer_width(32, true));
				$args[$from] = new lowered_runtime_argument('int', $word);
			}
			return new lowered_runtime_call($fn->symbol, $fn->header, $args, $destination,
				abi: $fn->plan + ['headers' => $fn->headers]);
		}
		if ($fn instanceof collection_transform_function) return $this->collection_transform_call($fn, $args, $destination);
		if ($fn instanceof collection_membership_function) return $this->collection_membership_call($fn, $args, $destination);
		if ($fn instanceof regex_callback_function) {
			return new lowered_runtime_call($fn->name(), $fn->header, $args, $destination, adapter: new lowered_native_adapter($fn->adapter(count($args)), str_starts_with($args[0]->kind, 'table_') ? $fn->parameters[0] : null));
		}
		return new lowered_runtime_call(ltrim($fn->symbol, ':'), $fn->header, $args, $destination, $fn->receiver_method ? native_access::method : native_access::function_call,
			float_result_bits: $fn->return_type_def()->scalar_kind() === value_kind::floating,
			policy_argument: count($args) === count($fn->parameters) ? $fn->full_arity_argument : null, binding: $fn);
	}

	/** The compact query boundary receives independent physical kinds for keys and values. */
	private static function query_kind(?scalar_place $field): lowered_runtime_argument
	{
		return new lowered_runtime_argument('int', match ($field?->buffer) {
			null => 0, 'string' => 1, 'i64' => 2, 'u8' => 3, 'f64' => 4,
			default => throw new \LogicException('Unpublished query field representation'),
		});
	}

	/**
	 * Normalize only completed operands. A missing CSV control is distinct from an explicit empty escape.
	 * @param lowered_runtime_argument[] $args
	 */
	private function collection_output_call(Collection_IO $fn, array $args /** list<lowered_runtime_argument> */,
		scalar_place $destination, ?scalar_place $keys): lowered_runtime_call
	{
		if ($fn->abi === collection_abi::ordered_rules) {
			$args[3] ??= new lowered_runtime_argument('int', -1);
			$args[4] = isset($args[4]) ? new lowered_runtime_argument('payload_out', $args[4]->value)
				: new lowered_runtime_argument('omitted_out', 0);
			array_splice($args, 2, 0, [new lowered_runtime_argument('int', (int)($args[1]->kind === 'sequence'))]);
			if (!$fn->return_type_def()->result_protocol()?->payload_type instanceof record_type_definition) {
				return new lowered_runtime_call($fn->symbol, '', $args, $destination, native_access::output_slot);
			}
		}
		if ($fn->return_type_def()->result_protocol()?->payload_type instanceof record_type_definition) {
			// A producer writes a fresh list and publishes its presence only on success.
			if (in_array($fn->abi, [collection_abi::match_row, collection_abi::match_rows, collection_abi::match_columns], true)) $args[2] ??= new lowered_runtime_argument('int', 0);
			if ($fn->abi === collection_abi::split_rows) {
				$args[2] ??= new lowered_runtime_argument('int', -1);
				$args[3] ??= new lowered_runtime_argument('int', 0);
			}
			if (in_array($fn->abi, [collection_abi::filter_rows, collection_abi::replace_rows, collection_abi::filter_map, collection_abi::replace_map], true)) {
				$args[3] ??= new lowered_runtime_argument('int', -1);
				if ($fn->abi !== collection_abi::filter_rows) {
					$args[4] = isset($args[4]) ? new lowered_runtime_argument('payload_out', $args[4]->value)
						: new lowered_runtime_argument('omitted_out', 0);
				}
			}
			$slot = $this->optional_record_parts($destination);
			$destination = $slot->present;
			$payload = $fn->return_type_def()->result_protocol()->payload_type;
			if ($payload->application->origin->standard_family === 'hash') {
				if ($fn->abi === collection_abi::filter_map || $fn->abi === collection_abi::replace_map) {
					array_splice($args, 2, 0, [$keys ? new lowered_runtime_argument('sequence', $keys) : new lowered_runtime_argument('omitted', 0)]);
				}
				if ($fn->abi === collection_abi::ordered_rules) {
					array_splice($args, 3, 0, [$keys ? new lowered_runtime_argument('sequence', $keys) : new lowered_runtime_argument('omitted', 0)]);
					$args[] = new lowered_runtime_argument('int', (int)($fn->name() === 'preg_filter'));
				}
				$args = [...$this->map_outputs($slot->payload), ...$args];
			} else {
				$prefix = $this->collection_prefix($slot->payload, $payload);
				if (in_array($fn->abi, [collection_abi::match_rows, collection_abi::match_columns], true)) {
					$args[] = new lowered_runtime_argument('sequence_layout', $prefix->buffer);
				}
				$args = [new lowered_runtime_argument('sequence_ref', $prefix),
					new lowered_runtime_argument($slot->error ? 'error_out' : 'omitted_out', $slot->error ?? 0), ...$args];
			}
		}
		elseif (in_array($fn->abi, [collection_abi::write_csv, collection_abi::list_option, collection_abi::list_input, collection_abi::capture_row,
			collection_abi::capture_matrix, collection_abi::capture_rows, collection_abi::capture_columns, collection_abi::start_process, collection_abi::open_channel], true)) {
			// The providers distinguish omitted trailing text from an explicitly empty string.
			$capturing = $fn->is_reference(2);
			$args = array_pad($args, count($fn->parameters), new lowered_runtime_argument($capturing ? 'int' : 'omitted', 0));
			if ($capturing && $fn->abi !== collection_abi::capture_row) {
				if ($fn->abi !== collection_abi::capture_matrix) {
					$args[4] = $args[3];
					$args[3] = new lowered_runtime_argument('int', $fn->abi === collection_abi::capture_rows ? 2 : 1);
				}
				$args[] = new lowered_runtime_argument('sequence_layout', compact_buffer::slot($fn->parameters[2]->application->arguments[0]));
			}
			if ($capturing && $args[2]->kind === 'map_ref') {
				array_splice($args, 2, 1, $this->map_outputs($args[2]->value));
			}
			if ($fn->return_type_def() === type_result_or_false_int64::instance()) {
				array_unshift($args, new lowered_runtime_argument('payload_out', $this->function->field($destination, 'payload')));
				$destination = $this->function->field($destination, 'present');
			}
		}
		elseif ($fn->abi === collection_abi::query) {
			$absent = new lowered_runtime_argument('omitted', 0);
			$args = [
				$keys === null ? $absent : new lowered_runtime_argument('sequence', $keys), self::query_kind($keys),
				$args[0], self::query_kind($args[0]->value), $args[1] ?? $absent, $args[2] ?? $absent,
				$args[3] ?? new lowered_runtime_argument('int', 1),
			];
		}
		elseif ($fn->abi === collection_abi::join) {
			if ($args[0]->kind === 'string') {
				$args = array_reverse($args);
			}
		}
		else
		{
			$destination = $this->collection_prefix($destination);
			if ($fn->abi === collection_abi::csv) {
				$args = array_pad($args, count($fn->parameters), new lowered_runtime_argument('omitted', 0));
			}
			elseif ($fn->abi !== collection_abi::arguments)
			{
				if (!isset($args[2])) {
					$args[2] = new lowered_runtime_argument('int', PHP_INT_MAX);
				}
				elseif ($fn->abi === collection_abi::split_js) {
					$cap = $this->function->define(scalar_opcode::bit_and, [$args[2]->value, 0xFFFFFFFF]);
					$args[2] = new lowered_runtime_argument('int', $cap);
				}
			}
		}
		return new lowered_runtime_call($fn->symbol, '', $args, $destination, native_access::output_slot);
	}
}
