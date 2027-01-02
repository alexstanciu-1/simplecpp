<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Prepared physical transport for a collection payload used by a source-local result. */
enum source_result_transport
{
	case compact_record;
}

/** Shared carrier transport; e.g. nullable<int> wraps an approved int conversion or checks one payload extraction. */
abstract class carrier_type_definition extends type_definition implements presence_test_type
{
	/** PROPERTIES */
	/** Retains the exact payload descriptor selected when this carrier was published. */
	public private(set) type_definition $payload_type;
	public private(set) string $family;

	/** CONSTRUCTOR */
	protected function __construct(string $family, type_definition $payload)
	{
		parent::__construct($family . '<' . $payload->name . '>');
		$this->family = $family;
		$this->payload_type = $payload;
	}

	/** METHODS */
	public function diagnostic_name(): string
	{
		return $this->family . '<' . $this->payload_type->diagnostic_name() . '>';
	}

	/** Only split optional scalar fields use direct copy. A whole result never inherits payload operations. */
	public function storage_facts(): int /** uint32 */
	{
		// A published protocol owns a return slot even when ordinary destinations are forbidden.
		if (!Resolved_Value::allows_absence($this)) return Value_Storage::STORABLE;
		$payload = $this->payload_type;
		if ($payload->scalar_kind() === value_kind::string) return Value_Storage::STORABLE | Value_Storage::MANAGED | Value_Storage::CARRIER;
		if ($payload instanceof enum_type_definition || in_array($payload->scalar_kind(), [value_kind::integer, value_kind::floating, value_kind::boolean], true)) {
			return Value_Storage::STORABLE | Value_Storage::CARRIER | Value_Storage::OPTIONAL_ELEMENT;
		}
		return $payload->storage_facts() & Value_Storage::STORABLE;
	}

	public function supports_value_move(): bool
	{
		return Resolved_Value::allows_absence($this) && $this->payload_type->supports_value_move();
	}

	public function supports_copy_assignment(): bool
	{
		return Resolved_Value::allows_absence($this) && $this->payload_type->supports_copy_assignment();
	}

	public function supports_move_assignment(): bool
	{
		return Resolved_Value::allows_absence($this) && $this->payload_type->supports_move_assignment();
	}

	/** An ordinary nullable value owns either an empty state or its copyable payload. */
	public function supports_value_copy(): bool
	{
		return Resolved_Value::allows_absence($this) && $this->payload_type->supports_value_copy();
	}

	public function structural_encoding(): ?encoding_shape
	{
		return Resolved_Value::allows_absence($this) ? encoding_shape::optional : null;
	}

	/** The structured error accessor belongs to the Result wrapper. */
	public function runtime_method(string $name): ?published_runtime_call
	{
		return $name === 'error' && $this->result_protocol()?->has_error_alternative() ? new result_error_function($this) : parent::runtime_method($name);
	}

	/** A published carrier can print when its payload has a direct output contract. */
	public function text_output(flavor $flavor): ?text_output_transport
	{
		return $flavor === flavor::php && $this->payload_type->text_output($flavor) !== null
			? text_output_transport::tagged : null;
	}

	/** @return string[] */
	public function output_headers(): array /** list<string> */
	{
		$headers = [...$this->payload_type->output_headers(), ...$this->cpp_headers()];
		if ($this->family === 'result') $headers[] = 'scpp/exception.hpp';
		return array_values(array_unique($headers));
	}

	/** Print the present payload, the true sentinel or the stored error message. */
	public function lower_cpp_output(ast_expression $value, ?string $operand): string
	{
		$reference = "($operand).checked_ref()";
		$payload = $this->payload_type === type_string::instance() ? "scpp::echo_string($reference);"
			: $this->payload_type->lower_cpp_output($value, $reference);
		return $this->output_state($operand, $payload);
	}

	/** Emit the selected payload writer only while the stored value is active. */
	public function output_state(string $operand, string $payload): string
	{
		$alternate = match ($this->family) {
			'result' => " else if (($operand).has_error()) scpp::echo_string(($operand).error().get_message());",
			'result_or_bool' => " else scpp::echo_php_bool(($operand).is_true());",
			default => '',
		};
		return "if (($operand).has_value()) { $payload }$alternate";
	}

	final public function accepts_empty(): bool
	{
		return Resolved_Value::allows_absence($this);
	}

	/** Select the payload without evaluating the lazy fallback. A throwing arm has no value type. */
	final public function coalescing_result(?type_definition $right, ast_expression $fallback): ?type_definition
	{
		if ($right === $this && $this->supports_homogeneous_coalescing()) return $this->payload_type;
		if (!$this->supports_coalescing()) return null;
		if ($right !== null && $right !== $this->payload_type) {
			throw new diagnostic($fallback->source(), $fallback->byte_start(), 'Coalescing fallback requires the exact payload type or a matching supported wrapper');
		}
		return $this->payload_type;
	}

	/** Published exact-family pairs may recover an absent or failed payload. */
	public function supports_homogeneous_coalescing(): bool
	{
		return false;
	}

	abstract public function sentinel_factory(string $state): ?string;
	abstract public function implicit_extraction(): bool;

	abstract public function lower_cpp_extract(string $value): string;
	abstract public function lower_cpp_presence(string $value): string;

	/** A checked member receiver denotes the stored payload for this use. */
	public function lower_cpp_borrow(string $value): string
	{
		return '(' . $value . ').checked_ref()';
	}

	/** A false-only alternate state is published by result_or_false specializations. */
	final public function false_only_sentinel(): bool
	{
		return $this->result_protocol()?->projection === value_projection::false_sentinel;
	}

	/** Only published scalar optionals inherit the payload's program lifetime. */
	final public function supports_global_storage(): bool
	{
		return $this instanceof ordinary_presence_type && $this->payload_type->supports_global_storage()
			&& $this->concrete_storage_support('nothrow_destructible') === true;
	}

	final public function supports_static_property(): bool
	{
		return $this->supports_global_storage();
	}

	/** A source-level null box, optional value or optional owner can inhabit a successful result. */
	public function can_hold_null_payload(): bool
	{
		$type = $this->payload_type;
		return $type instanceof boxed_type_definition || Resolved_Value::optional_payload($type) !== null
			|| (Resolved_Value::shared_payload($type) !== null && Resolved_Value::allows_absence($type));
	}

	/** Project before operand staging so a mutating RHS only requires a boolean snapshot. */
	public function lower_result_observation(result_observation $observation, string $value): string
	{
		if (!$this->can_hold_null_payload()) return 'false';
		$type = $this->payload_type;
		$null = match (true) {
			$type instanceof boxed_type_definition => 'r.checked_ref().kind() == scpp::boxed_kind::null',
			$type instanceof carrier_type_definition => '!' . $type->lower_cpp_presence('r.checked_ref()'),
			$type instanceof shared_record_type_definition => '!' . $type->lower_cpp_condition('r.checked_ref()'),
			default => throw new \LogicException('Expected a null-capable result payload'),
		};
		$present = $this->has_error_alternative() ? '' : 'r.has_value() && ';
		return '([](const auto& r) { return ' . $present . '(' . $null . '); }(' . $value . '))';
	}

	/** Compare only active payloads and negate the completed equality once.
	 * @param array<string,bool> $split */
	public function lower_prepared_binary(ast_binary_expression $expr, string $left, string $right, bool $typed_initializer = false,
		bool $bare_comparison = false, array $split = []): string
	{
		$peer = $expr->peer_equality;
		if ($peer?->observation !== null) {
			$bool = type_bool::instance();
			return $bool->lower_cpp_binary($expr->operator, $left, $right, $bool);
		}
		if ($peer !== null) {
			return self::peer_comparison($peer, $expr->operator, value_projection::comparison_type($expr->left),
				value_projection::comparison_type($expr->right), $left, $right, $split);
		}
		$carrier_first = $expr->left->type_def() === $this;
		$literal = $carrier_first ? $expr->right : $expr->left;
		if ($literal instanceof ast_keyword_expression && in_array($literal->word, ['true','false'], true)) {
			$test = '(' . ($carrier_first ? $left : $right) . ').is_' . $literal->word . '()';
			return $expr->operator === binary_operator::not_identical ? '!' . $test : $test;
		}
		return $this->lower_null_presence_comparison($expr, $this->lower_cpp_presence($carrier_first ? $left : $right),
			$carrier_first ? $right : $left);
	}

	/** Ordinary updates discard the carrier result. */
	public function lower_cpp_update(update_operator $operator, string $target, bool $postfix): string
	{
		return $this->lower_cpp_carrier_update($operator, $target, $postfix, false);
	}

	/** Capture the writable slot once and optionally return the prefix or postfix value. */
	public function lower_cpp_carrier_update(update_operator $operator, string $target, bool $postfix, bool $snapshot): string
	{
		$read = $this->lower_cpp_extract('slot');
		$update = $this->payload_type->lower_cpp_update($operator, 'payload', false);
		$save = $snapshot && $postfix ? 'const auto previous = payload; ' : '';
		$type = $this->cpp_type();
		$value = $postfix ? 'previous' : 'payload';
		$result = $snapshot ? "auto result = {$type}{{$value}}; " : '';
		$return = $snapshot ? ' return result;' : '';
		return "([]({$type}& slot) { auto payload = $read; $save$update; {$result}slot = "
			. "{$type}{payload};$return }($target))";
	}

	/** Check participation before delegating the operation to the selected payload. */
	final public function operator_operand(ast_expression $site): type_definition
	{
		$payload = $site->source()->flavor === flavor::php ? carrier_operand_payload($this) : $this->operand_payload();
		if ($payload === null) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Carrier does not participate in payload operators');
		}
		$this->require_extraction($site, conversion_context::assignment);
		return $payload;
	}

	public function checked_payload_operators(): bool
	{
		return false;
	}

	public function update_operand(flavor $flavor, bool $direct = true): ?type_definition
	{
		return null;
	}

	/** Enforce the metadata extraction policy before selecting a payload operation. */
	public function require_extraction(ast_node $site, conversion_context $context): void
	{
		if (!$this->implicit_extraction() && ($context !== conversion_context::explicit_cast)) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Carrier requires explicit payload extraction');
		}
	}

	/** Conditions preserve alternate states; only successful payload truthiness delegates to T. */
	public function prepare_condition(ast_expression $value): void
	{
		if ($value->source()->flavor === flavor::php && $this->payload_type instanceof runtime_handle_type && $this->false_only_sentinel()) return;
		$this->payload_type->prepare_condition($value);
	}

	/** @return string[] Payload truthiness may need an additional runtime binding. */
	public function condition_headers(): array /** list<string> */
	{
		return $this->payload_type->condition_headers();
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	/** Borrow the box once so temporaries and effectful arguments have the same kind check and conversion. */
	public function cpp_conversion_adapter(int $conversion /** uint16 */, ?type_definition $source): ?cpp_inline_adapter
	{
		if ($conversion !== value_conversion::boxed_nullable_argument) return null;
		$payload = $this->payload_type->lower_cpp_conversion(value_conversion::unbox_typed, 'box', source_type: $source);
		$body = "\tif (box.kind() == scpp::boxed_kind::null) return {};\n\treturn " . $this->cpp_type() . '{' . $payload . "};\n";
		return new cpp_inline_adapter('boxed_nullable_argument', [new cpp_adapter_parameter($source, 'box', cpp_adapter_mode::const_reference)],
			$this, $body, false, headers: [...$this->cpp_headers(), ...$source->cpp_headers()]);
	}

	/** Wrap only an admitted payload conversion, or the metadata-authorized empty state. */
	public function prepare_construction(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		if ($value->type_def() instanceof carrier_sentinel_type_definition) {
			if ($this->sentinel_factory($value->type_def()->state) !== null) {
				return value_conversion::sentinel_carrier;
			}
			throw new diagnostic($value->source(), $value->byte_start(), 'Sentinel is not supported by this carrier');
		}
		if ($value->type_def()->scalar_kind() === value_kind::null) {
			if ($this->accepts_empty()) {
				return value_conversion::empty_carrier;
			}
			throw new diagnostic($value->source(), $value->byte_start(), 'Null cannot construct this carrier');
		}
		if ($value->value_type() === $this->payload_type) {
			return value_conversion::identity | value_conversion::WRAP
				| ($value->type_def() !== $value->value_type() ? value_conversion::EXTRACT : 0);
		}
		$conversion = $this->payload_type->prepare_conversion($value, $context);
		if ($conversion === value_conversion::box_nullable) {
			// Constructing a different carrier still requires a present source payload.
			$conversion = value_conversion::EXTRACT | value_conversion::box_scalar;
		}
		return $conversion | value_conversion::WRAP;
	}

	/** STATIC METHODS */
	/** Share the selected comparison with fixed services without manufacturing source expressions.
	 * @param array<string,bool> $split
	 */
	public static function peer_comparison(prepared_peer_equality $peer, binary_operator $operator,
		type_definition $first, type_definition $second, string $left, string $right, array $split /** array<string,bool> */): string
	{
		[$lp, $lv, $lb] = self::peer_input($first, $peer->left, $left, isset($split['left']));
		[$rp, $rv, $rb] = self::peer_input($second, $peer->right, $right, isset($split['right']));
		$execution = $peer->execution;
		$equal = 'false';
		if ($execution !== null) {
			$test = $execution->lower_cpp_binary($peer->operator, $execution->lower_scalar_conversion($peer->left_conversion, $lv),
				$execution->lower_scalar_conversion($peer->right_conversion, $rv), $execution);
			$equal = "($lp && $rp && $test)";
		}
		if ($peer->left === value_projection::nullable && $peer->right === value_projection::nullable) {
			$equal = "($equal || (!$lp && !$rp))";
		} elseif ($lb !== null && $rb !== null && $execution?->scalar_kind() !== value_kind::boolean) {
			$equal = "($equal || ($lb[0] && $rb[0] && ($lb[1] == $rb[1])))";
		}
		return $operator !== $peer->operator ? '!' . $equal : $equal;
	}

	/** Read a split input directly, or borrow the native wrapper only on its active edge.
	 * @return array{string,string,array{string,string}|null} Presence, payload and optional boolean test/value. */
	private static function peer_input(type_definition $type, value_projection $projection, string $name, bool $split): array
	{
		$present = $split ? $name . '_present' : ($type instanceof self ? "($name).has_value()" : 'true');
		$value = $split ? $name . '_value' : ($type instanceof self ? $type->lower_cpp_extract($name) : $name);
		$boolean = match ($projection) {
			value_projection::false_sentinel => ["!$present", 'false'],
			value_projection::bool_sentinel => ["!$present", $split ? "bool($value)" : "($name).is_true()"],
			default => $type->operand_payload()->scalar_kind() === value_kind::boolean ? [$present, $value] : null,
		};
		return [$present, $value, $boolean];
	}
}

/** Published eager operators check this result before reading its payload. */
trait checked_payload_operators
{
	public function checked_payload_operators(): bool
	{
		return true;
	}
}

/** An exact wrapper fallback is published separately from plain payload fallback. */
trait homogeneous_coalescing
{
	public function supports_homogeneous_coalescing(): bool
	{
		return true;
	}
}

/** Only published nullable write destinations may rewrap a checked payload update. */
trait writable_nullable_payload
{
	public function update_operand(flavor $flavor, bool $direct = true): ?type_definition
	{
		if ($flavor !== flavor::php) return null;
		// Narrow writes are currently limited to direct destinations.
		if (!$direct && $this->payload_type->integer_value_bits() !== null && $this->payload_type !== type_registry::integer()) return null;
		return carrier_operand_payload($this);
	}
}

/** The inline optional owns the only ordinary carrier payload. */
abstract class nullable_type_definition extends carrier_type_definition implements modified_value, default_construction_provider
{
	final public function default_construction(): default_construction
	{
		return default_construction::absent;
	}

	/** Require a state-preserving comparison. Checked extraction alone cannot prove identity. */
	final public function supports_identity(flavor $flavor): bool
	{
		return peer_equality_binding($this, $this, $flavor, binary_operator::identical)?->admitted($flavor) ?? false;
	}

	final public function value_modifiers(): int /** uint8 */
	{
		return Resolved_Value::ABSENT_ALLOWED;
	}

	final public function resolved_payload(): type_definition
	{
		return $this->payload_type;
	}

	final public function operand_payload(): type_definition
	{
		return $this->resolved_payload();
	}

	/** Read installed physical storage without requiring a refreshed reference SDK catalog.
	 * @return array<string,mixed>|null
	 */
	public static function reserved_layout(string $slot): ?array
	{
		static $layouts;
		$layouts ??= defined(type_registry::class . '::NULLABLE_STORAGE') ? type_registry::NULLABLE_STORAGE : [];
		return $layouts[$slot] ?? null;
	}
}

/** Success exposes a separate canonical type only after protocol admission. */
abstract class result_type_definition extends carrier_type_definition
{
	/** PROPERTIES */
	/** The protocol publishes its alternative once for all prepared uses. */
	public private(set) value_projection $projection;

	/** CONSTRUCTOR */
	/** Derive the active alternative from the published sentinel factories. */
	protected function __construct(string $family, type_definition $payload)
	{
		parent::__construct($family, $payload);
		$this->projection = match (true) {
			$this->sentinel_factory('false') === null => value_projection::checked,
			$this->sentinel_factory('true') === null => value_projection::false_sentinel,
			default => value_projection::bool_sentinel,
		};
	}

	/** METHODS */
	/** Only the checked protocol publishes a structured error alongside success. */
	final public function has_error_alternative(): bool
	{
		return $this->projection === value_projection::checked;
	}

	/** Published native wrappers perform construction through their own carrier operation. */
	public function success_payload(?type_definition $source = null): ?type_definition
	{
		return null;
	}

	public function supports_cooperative_unique_result(): bool
	{
		return false;
	}

	/** Native result reads are repeatable. Authored results derive consumption from transfer. */
	public function consumes_payload(): bool
	{
		return false;
	}

	/** Successful operand projection follows the admitted operation, independently of absence. */
	final public function operand_payload(): type_definition
	{
		return $this->payload_type;
	}

	final public function result_protocol(): self
	{
		return $this;
	}
}

/** Native optional storage for an application-defined payload. */
abstract class application_optional_type extends nullable_type_definition
{
	protected function __construct(type_definition $payload)
	{
		parent::__construct('nullable', $payload);
	}

	public function supports_instance_field(): bool
	{
		return true;
	}

	public function lower_cpp_borrow(string $value): string
	{
		return '(' . $value . ').value()';
	}

	public function supports_coalescing(): bool
	{
		return true;
	}

	public function implicit_extraction(): bool
	{
		return true;
	}

	public function sentinel_factory(string $state): ?string
	{
		return null;
	}


	public function lower_cpp_extract(string $value): string
	{
		return '(' . $value . ').value()';
	}

	public function lower_cpp_presence(string $value): string
	{
		return '(' . $value . ').has_value()';
	}

	public function cpp_type(): string
	{
		return 'std::optional<' . $this->payload_type->cpp_type() . '>';
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return ['optional', ...$this->payload_type->cpp_headers()];
	}
}

/** No representation is selected until the binding supplies its Integer payload. */
final class symbolic_nullable_type extends application_optional_type implements ordinary_presence_type
{
	public function __construct(generic_parameter_type $payload)
	{
		parent::__construct($payload);
	}
}

/** An open checked result retains the same success and error alternatives as its concrete binding. */
final class symbolic_result_type extends result_type_definition
{
	use checked_payload_operators;

	public function __construct(generic_parameter_type $payload)
	{
		parent::__construct('result', $payload);
	}

	public function implicit_extraction(): bool
	{
		return true;
	}

	public function sentinel_factory(string $state): ?string
	{
		return null;
	}

	public function cpp_type(): string
	{
		throw new \LogicException('An open result has no native representation');
	}

	public function lower_cpp_extract(string $value): string
	{
		throw new \LogicException('An open result has no native representation');
	}

	public function lower_cpp_presence(string $value): string
	{
		throw new \LogicException('An open result has no native representation');
	}
}

/** A published optional collection shares the ordinary presence and extraction
 * contract. Only its payload identity, permissions and native binding vary.
 */
final class published_collection_optional extends application_optional_type
{
	use collection_specializations;
	use concrete_value_storage;

	/** CONSTRUCTOR */
	protected function __construct(type_definition $payload, public private(set) string $storage,
		private bool $field, private bool $homogeneous, private bool $implicit)
	{
		parent::__construct($payload);
	}

	/** METHODS */
	public function implicit_extraction(): bool
	{
		return $this->implicit;
	}

	public function dispatch_label_type(): type_definition
	{
		return $this->payload_type;
	}

	public function supports_instance_field(): bool
	{
		return $this->field;
	}

	public function supports_homogeneous_coalescing(): bool
	{
		return $this->homogeneous;
	}

	public function lower_cpp_borrow(string $value): string
	{
		return '(' . $value . ').checked_ref()';
	}

	public function lower_cpp_condition(string $value, bool $negated = false): string
	{
		return '([&]() { const auto &carrier = ' . $value . '; return carrier.has_value() ? '
			. $this->payload_type->lower_cpp_condition('carrier.value()') . ' : false; }())';
	}

	public function cpp_type(): string
	{
		return 'scpp::' . $this->storage;
	}

	/** @return list<string> */
	public function cpp_headers(): array
	{
		return [type_registry::OPTIONAL_COLLECTION_HEADERS[$this->storage]];
	}

	/** STATIC METHODS */
	/** Only generated singleton payloads enter this registry. */
	public static function of(type_definition $payload, string $storage, bool $field, bool $homogeneous, bool $implicit): self
	{
		static $published = [];
		return $published[spl_object_id($payload)] ??= new self($payload, $storage, $field, $homogeneous, $implicit);
	}
}

/** Nullable nominal enum preserving its dispatch label type. */
final class nullable_enum_type_definition extends application_optional_type implements ordinary_presence_type
{
	public function __construct(enum_type_definition $payload)
	{
		parent::__construct($payload);
	}

	/** Presence is trivial. Keep the nominal payload and derive its integer storage operations. */
	public function storage_facts(): int /** uint32 */
	{
		$facts = parent::storage_facts();
		$enum = $this->payload_type;
		if (!$enum->prepared() || !$enum->backing()->integer_fits_int64()) return $facts;
		return $facts | ($enum->storage_facts() & Value_Storage::NATIVE);
	}

	public function dispatch_label_type(): type_definition
	{
		return $this->payload_type;
	}
}

/** Nullable collection snapshot retaining its required application class owners. */
final class nullable_owner_collection_type extends application_optional_type
{
	public function __construct(type_definition $payload)
	{
		parent::__construct($payload);
	}
}

/** An optional inline record, e.g. nullable<Point>, owns its payload when present. */
final class nullable_record_type_definition extends application_optional_type implements ordinary_presence_type
{
	use composed_async_task;
	use collection_specializations;

	/** CONSTRUCTOR */
	public function __construct(record_type_definition $payload)
	{
		parent::__construct($payload);
	}

	/** METHODS */
	public function storage_facts(): int /** uint32 */
	{
		$facts = $this->payload_lifetime();
		return Value_Storage::MANAGED | ($facts & ~(Value_Storage::AUTHORED_DROP_MASK | Value_Storage::OPTIONAL_ELEMENT));
	}

	/** Only installed optionals with an owned, published parameter may cross suspension. */
	public function supports_async_parameter(): bool
	{
		$published = Type_Resolution::published_collection($this->payload_type);
		return $published !== null && Type_Resolution::nullable_value($published)?->supports_async_parameter()
			&& $this->async_task() !== null;
	}

	/** Ordinary assignment must handle both possible states of an existing destination. */
	public function require_write(ast_node $site, bool $clear): void
	{
		$facts = $this->payload_lifetime();
		if ($clear ? ($facts & Value_Storage::RETIRE) : Value_Storage::can_replace($facts)) return;
		$operation = $clear ? 'retirement' : 'replacement';
		throw new diagnostic($site->source(), $site->byte_start(), "Nullable $operation unavailable for " . $this->payload_type->name);
	}

	public function supports_copy_assignment(): bool
	{
		return Value_Storage::can_replace($this->payload_lifetime()) && parent::supports_copy_assignment();
	}

	public function supports_move_assignment(): bool
	{
		return Value_Storage::can_replace($this->payload_lifetime()) && parent::supports_move_assignment();
	}

	/** The native optional container copies its payload directly and cannot retain raw handles. */
	public function supports_collection_copy(): bool
	{
		$facts = $this->payload_lifetime();
		return self::reserved_owner($this->payload_type) === null && ($facts & Value_Storage::OPTIONAL_ELEMENT)
			&& !($facts & Value_Storage::OWNER) && $this->payload_type->supports_collection_copy();
	}

	public function lower_cpp_condition(string $value, bool $negated = false): string
	{
		return ($negated ? '!' : '') . $this->lower_cpp_presence($value);
	}

	/** Apply the guarded range proof only to this nullable wrapper. */
	private function payload_lifetime(): int /** uint32 */
	{
		$facts = $this->payload_type->storage_facts();
		return Lifetime_Evidence::nested_payload($this->payload_type)
			? $facts | Value_Storage::CARRIER | Value_Storage::OPTIONAL_ELEMENT : $facts;
	}

	/** STATIC METHODS */
	/** Target-selected state for the authorized authored collection. @return array<string,mixed>|null */
	public static function authored_reserved_owner(record_type_definition $type): ?array
	{
		$origin = $type->application?->origin;
		$family = $origin?->standard_family;
		if (!Generic_Policy::compact_buffers() || $family === null
			|| $origin->root()->type_availability->source_collection !== $family) return null;
		$layout = self::reserved_layout('nullable_' . $family);
		return ($layout['payload'] ?? null) === $family ? $layout : null;
	}

	/** Check that the selected compact layout supports each argument's cleanup. */
	public static function supports_reserved_owner(record_type_definition $type): bool
	{
		$arguments = $type->application?->arguments;
		if ($arguments === null) return false;
		$layout = self::authored_reserved_owner($type);
		$key = $arguments[1] ?? null;
		if (($layout['payload'] ?? null) === 'hash' && Generic_Policy::projected_locals()
			&& $key instanceof shared_record_type_definition && $key->has_hash_policy()
			&& Generic_Capabilities::supports_element($key) && Element_Provider::range($key)) {
			unset($arguments[1]);
		}
		// In both canonical collections the first argument is the stored value.
		$value = $arguments[0] ?? null;
		$nested_hash_value = ($layout['payload'] ?? null) === 'hash' && $key === type_string::instance()
			&& $value instanceof self
			&& $value->payload_type->application?->arguments === [type_string::instance(), type_string::instance()]
			&& Element_Provider::nullable_reserved_element($value);
		if ((($layout['shared_value'] ?? false) && $value instanceof shared_record_type_definition)
			|| ($layout !== null && self::qualified_scalar_value($value)) || $nested_hash_value) {
			$arguments = array_slice($arguments, 1);
		}
		return array_all($arguments, self::reserved_owner_child(...));
	}

	/** Select physical storage after the element lifetime has been qualified. @return array<string,mixed>|null */
	public static function reserved_owner(record_type_definition $type): ?array
	{
		$layout = self::authored_reserved_owner($type);
		return $layout !== null && self::supports_reserved_owner($type) ? $layout : null;
	}

	/** A qualified scalar or nominal slot retains its own lifetime inside the reserved owner. */
	private static function qualified_scalar_value(?type_definition $type): bool
	{
		if (!Generic_Policy::projected_locals() || $type === null) return false;
		$optional = $type instanceof nullable_type_definition;
		$payload = $optional ? $type->operand_payload() : $type;
		$known = $payload instanceof enum_type_definition
			? $payload->prepared() && $payload->backing()->integer_fits_int64()
			: $optional && (in_array($payload->scalar_kind(), [value_kind::string, value_kind::boolean], true)
				|| (type_registry::is_numeric_scalar($payload)
					&& ($payload->scalar_kind() === value_kind::floating || $payload->integer_fits_int64())));
		return $known && Element_Provider::range($type);
	}

	/** The pilot qualifies recursive storage cleanup without authored or shared-release callbacks. */
	private static function reserved_owner_child(type_definition $type): bool
	{
		if ($type instanceof buffer_type_definition) return self::reserved_owner_child($type->element_type);
		if ($type instanceof generic_parameter_type || $type instanceof nullable_type_definition
			|| $type instanceof record_handle_definition || $type instanceof owned_callable_type) return false;
		if ($type instanceof record_type_definition) {
			return $type->layout_ready() && $type->base() === null && !$type->declaration instanceof ast_payload_enum_declaration
				&& !($type->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)
				&& array_all($type->declaration->fields, static fn(ast_instance_field $field) => self::reserved_owner_child($field->type_def()));
		}
		return $type->scalar_kind() === value_kind::string || $type->scalar_kind() === value_kind::boolean
			|| $type->scalar_kind() === value_kind::floating || $type->integer_value_bits() !== null;
	}
}

/** Caller-owned structured result with an inline payload and independent error storage. */
final class aggregate_result_type_definition extends result_type_definition
{
	use composed_async_task;

	/** CONSTRUCTOR */
	private function __construct(string $family, type_definition $payload)
	{
		parent::__construct($family, $payload);
	}

	/** METHODS */
	/** A sentinel selects its alternate state directly. Other inputs construct the success slot. */
	public function success_payload(?type_definition $source = null): ?type_definition
	{
		return $source instanceof carrier_sentinel_type_definition ? null : $this->payload_type;
	}

	/** The inline text sentinel uses the published scalar string protocols. */
	public function has_reserved_text_alternatives(): bool
	{
		return $this->family === 'result_or_bool' && $this->payload_type === type_string::instance()
			&& isset(type_registry::NULLABLE_STORAGE['ir_bool_text']);
	}

	public function checked_payload_operators(): bool
	{
		return $this->has_reserved_text_alternatives();
	}

	public function supports_coalescing(): bool
	{
		return false;
	}

	public function implicit_extraction(): bool
	{
		return true;
	}

	public function sentinel_factory(string $state): ?string
	{
		if ($this->family === 'result' || ($state === 'true' && $this->family === 'result_or_false')) return null;
		return $state . '_sentinel';
	}

	public function consumes_payload(): bool
	{
		return !$this->payload_type->supports_value_copy();
	}

	public function lower_cpp_extract(string $value): string
	{
		return '(' . $value . ').value()';
	}

	public function lower_cpp_presence(string $value): string
	{
		return '(' . $value . ').has_value()';
	}

	public function cpp_type(): string
	{
		return 'ir_result_record_Q_' . Resolved_Value::storage_mode($this->payload_type)->name . '_' . bin2hex($this->name);
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return [type_registry::RECORD_RESULT_HEADER];
	}

	/** The cooperative slice uses the existing checked, source-only unique carrier. */
	public function supports_cooperative_unique_result(): bool
	{
		return $this->family === 'result' && self::authored_unique($this->family, $this->payload_type)
			&& async_task_binding::cooperative_words();
	}

	/** STATIC METHODS */
	/** Intern by protocol and exact success type without keeping old revisions alive. */
	public static function of(string $family, type_definition $payload): self
	{
		/** @var array<string,\WeakMap<type_definition,\WeakReference<self>>> $families */
		static $families = [];
		$types = $families[$family] ??= new \WeakMap();
		$type = ($types[$payload] ?? null)?->get();
		if ($type === null) {
			$type = new self($family, $payload);
			$types[$payload] = \WeakReference::create($type);
		}
		return $type;
	}

	/** An ordinary result can carry a nominal enum using the qualified signed-word storage. */
	public static function supports_word_enum(string $family, type_definition $payload): bool
	{
		if ($family !== 'result' || !defined(type_registry::class . '::AUTHORED_ENUM_RESULTS') || !type_registry::AUTHORED_ENUM_RESULTS) return false;
		$enum = $payload instanceof nullable_enum_type_definition ? $payload->payload_type : $payload;
		return $enum instanceof enum_type_definition && $enum->prepared() && $enum->backing()->integer_fits_int64();
	}

	/** The staged owner result supports copyable strong and weak handles to authored structs. */
	public static function authored_owner(type_definition $type): bool
	{
		$mode = Resolved_Value::storage_mode($type);
		$payload = Resolved_Value::record_owner($type)?->payload;
		return ($mode === value_storage_mode::shared || $mode === value_storage_mode::weak)
			&& $type->supports_value_copy() && $payload?->declaration->kind === record_kind::structure
			&& $payload->application?->origin->standard_family === null
			&& defined(type_registry::class . '::AUTHORED_OWNER_RESULTS') && type_registry::AUTHORED_OWNER_RESULTS;
	}

	/** A required authored data-class value uses the same checked shared-owner result. */
	public static function authored_checked_class(type_definition $type): bool
	{
		$payload = Resolved_Value::record_owner($type)?->payload;
		return Resolved_Value::storage_mode($type) === value_storage_mode::shared && !Resolved_Value::allows_absence($type)
			&& $payload?->declaration->kind === record_kind::class_type && $payload->declaration->is_data
			&& $payload->application === null && !$payload->exception_descendant()
			&& defined(type_registry::class . '::AUTHORED_OWNER_RESULTS') && type_registry::AUTHORED_OWNER_RESULTS;
	}

	/** Source-only unique results deliver a general owner through the tagged aggregate. */
	public static function authored_unique(string $family, type_definition $type): bool
	{
		$payload = Resolved_Value::record_owner($type)?->payload;
		return ($family === 'result' || $family === 'result_or_bool') && Resolved_Value::storage_mode($type) === value_storage_mode::unique
			&& $payload?->declaration->kind === record_kind::structure && $payload->application === null
			&& defined(type_registry::class . '::AUTHORED_UNIQUE_RESULTS') && type_registry::AUTHORED_UNIQUE_RESULTS;
	}

	/** Select the staged sentinel capability for the exact authored inline payload. */
	public static function authored_inline_record_sentinel(string $family, type_definition $payload): ?string
	{
		if ($family === 'result_or_bool' && Library_Opaque_Record::mysqli_query_payload($payload)) return 'mysqli-query-result';
		$record = $payload instanceof nullable_record_type_definition ? $payload->payload_type : $payload;
		if (!$record instanceof record_type_definition || $record->declaration->kind !== record_kind::structure
			|| $record->application !== null) return null;
		if ($family === 'result_or_false' && $record === $payload
			&& defined(type_registry::class . '::AUTHORED_FALSE_INLINE_RECORDS') && type_registry::AUTHORED_FALSE_INLINE_RECORDS) {
			return 'authored-false-inline-record';
		}
		if ($family === 'result_or_bool' && $payload instanceof nullable_record_type_definition
			&& defined(type_registry::class . '::AUTHORED_NULLABLE_RECORD_SENTINELS') && type_registry::AUTHORED_NULLABLE_RECORD_SENTINELS) {
			return 'authored-sentinel-nullable-record';
		}
		return null;
	}

	/** Check the published result shape without replacing the applied collection identity. */
	public static function authored_collection_service(string $family, type_definition $type): ?string
	{
		$collection = library_collection::authored($type);
		return $collection !== null && defined(type_registry::class . '::AUTHORED_AGGREGATE_RESULTS')
			? (type_registry::AUTHORED_AGGREGATE_RESULTS[$family . '<' . $collection->name . '>'] ?? null) : null;
	}

	/** The packed-history catalog supplies a complete managed false-only box carrier. */
	public static function authored_boxed_sentinel(string $family, type_definition $type): bool
	{
		return $family === 'result_or_false' && $type instanceof inline_box_type_definition && $type->name === 'mixed'
			&& inline_box_type_definition::has_private_packed_history();
	}

	/** Source publication requires a complete transfer strategy for the success slot. */
	public static function eligible(type_definition $type): bool
	{
		$type = Resolved_Value::optional_payload($type) ?? $type;
		if (Resolved_Value::record_layout($type) === $type) return $type->supports_carrier_storage();
		if (Resolved_Value::owner_mode($type) !== null) return !Resolved_Value::payload($type)->exception_descendant()
			&& ($type->supports_value_copy() || $type->concrete_storage_support('nothrow_move_constructible') === true);
		return $type instanceof enum_type_definition || $type->integer_fits_int64()
			|| in_array($type->scalar_kind(), [value_kind::boolean, value_kind::string, value_kind::floating], true);
	}
}

/** Compiler-only literal identity for an explicit alternate state; e.g. false_sentinel is not the bool false. */
abstract class carrier_sentinel_type_definition extends type_definition
{
	public private(set) string $state;

	protected function __construct(string $name, string $state)
	{
		parent::__construct($name);
		$this->state = $state;
	}

	public function prepare_literal(ast_expression $syntax): void
	{
		if (!($syntax instanceof ast_keyword_expression) || ($syntax->word !== $this->name)) {
			throw new \LogicException('Expected sentinel literal');
		}
		$syntax->settle_keyword($this);
	}

	public function cpp_type(): string
	{
		throw new \LogicException('Sentinel has no independent storage');
	}

	public function lower_cpp_literal(ast_expression $syntax): string
	{
		return 'nullptr';
	}
}
