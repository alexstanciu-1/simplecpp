<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Binary syntax identities, independent of token IDs; native uint8. */
enum binary_operator: int
{
	case equal = 1;
	case not_equal = 2;
	case less = 3;
	case less_equal = 4;
	case greater = 5;
	case greater_equal = 6;
	case add = 7;
	case subtract = 8;
	case multiply = 9;
	case divide = 10;
	case remainder = 11;
	case logical_and = 12;
	case logical_or = 13;
	case bit_and = 14;
	case bit_or = 15;
	case bit_xor = 16;
	case shift_left = 17;
	case shift_right = 18;
	case concatenate = 19;
	case logical_xor = 20;
	case identical = 21;
	case not_identical = 22;
	case compare = 23;
	case power = 24;
	case coalesce = 25;
	case true_divide = 26;
	case floor_divide = 27;
	case floor_remainder = 28;
	case key_in = 29;
	case key_not_in = 30;

	public function ordering(): bool
	{
		return in_array($this, [self::less, self::less_equal, self::greater, self::greater_equal, self::compare], true);
	}

	public function membership(): bool
	{
		return $this === self::key_in || $this === self::key_not_in;
	}

	/** Map recognized compound spellings to ordinary binary semantics; admission belongs to generated types. */
	public static function compound(token_kind $token): ?self
	{
		return match ($token) {
			token_kind::coalesce_assign => self::coalesce,
			token_kind::power_assign => self::power,
			token_kind::plus_assign => self::add,
			token_kind::concat_assign => self::concatenate,
			token_kind::minus_assign => self::subtract,
			token_kind::star_assign => self::multiply,
			token_kind::slash_assign => self::divide,
			token_kind::percent_assign => self::remainder,
			token_kind::and_assign => self::bit_and,
			token_kind::or_assign => self::bit_or,
			token_kind::xor_assign => self::bit_xor,
			token_kind::left_assign => self::shift_left,
			token_kind::right_assign => self::shift_right,
			default => null,
		};
	}

	/** Logical operands use each type's generated condition contract. */
	public function logical(): bool
	{
		return $this->lazy() || ($this === self::logical_xor);
	}

	public function lazy(): bool
	{
		return ($this === self::logical_and) || ($this === self::logical_or);
	}

	/** Higher levels bind more tightly; power and coalesce associate right. */
	public function precedence(): int /** uint8 */
	{
		return match ($this) {
			self::logical_xor => 0,
			self::coalesce => 2,
			self::logical_or => 3,
			self::logical_and => 4,
			self::bit_or => 5,
			self::bit_xor => 6,
			self::bit_and => 7,
			self::equal, self::not_equal, self::identical, self::not_identical, self::compare, self::key_in, self::key_not_in => 8,
			self::less, self::less_equal, self::greater, self::greater_equal => 9,
			self::concatenate => 10,
			self::shift_left, self::shift_right => 11,
			self::add, self::subtract => 12,
			self::multiply, self::divide, self::remainder, self::true_divide, self::floor_divide, self::floor_remainder => 13,
			self::power => 14,
		};
	}
}

/** Ordered links. Each interior operand belongs to its preceding link. */
final class ast_comparison_chain extends ast_expression
{
	/** Prepared fact: at least one operand suspends in the enclosing coroutine. */
	public bool $suspends = false;

	/** @param list<ast_binary_expression> $links */
	public function __construct(int $start, int $end, public private(set) array $links /** list<ast_binary_expression> */)
	{
		parent::__construct($start, $end);
		foreach ($links as $link) $link->attach($this);
	}

	public function collect_inputs(prepared_input_collector $inputs): ?bool
	{
		foreach ($this->links as $link) if (!$inputs->expression($link)) return false;
		return true;
	}

	public function settle_chain(): void
	{
		$this->settle_value(type_registry::boolean(), null);
	}
}

/** Select the active value independently of the operation and its physical storage. */
enum value_projection
{
	case plain;
	case nullable;
	case checked;
	case false_sentinel;
	case bool_sentinel;

	public static function resolve(type_definition $type): self
	{
		if (($result = $type->result_protocol()) !== null) return $result->projection;
		return Resolved_Value::allows_absence($type) && Resolved_Value::storage_mode($type) === value_storage_mode::inline
			? self::nullable : self::plain;
	}

	/** A checked scalar is captured by value. Other peers retain their alternative state or managed lifetime. */
	public static function comparison_type(ast_expression $operand): type_definition
	{
		$type = $operand->type_def();
		if (self::resolve($type) !== self::checked) return $type;
		$payload = $type->operand_payload();
		return in_array($payload->scalar_kind(), [value_kind::boolean, value_kind::integer, value_kind::floating], true) ? $payload : $type;
	}

	public function has_sentinel(): bool
	{
		return $this === self::false_sentinel || $this === self::bool_sentinel;
	}
}

/** Compare a result payload with null after checking structured success. */
enum result_observation: int
{
	case null_payload = 2;
}

/** Scalar operation to perform only inside the two-payload branch of a carrier comparison.
 * A null execution type denotes unequal scalar kinds under the strict identity policy. */
final class prepared_peer_equality
{
	/** PROPERTIES */
	public private(set) value_projection $left;
	public private(set) value_projection $right;
	public private(set) binary_operator $operator;
	public private(set) ?type_definition $execution;
	public private(set) int $left_conversion /** uint16 */;
	public private(set) int $right_conversion /** uint16 */;

	/** CONSTRUCTOR */
	public function __construct(binary_operator $operator, ?type_definition $execution,
		int $left_conversion = value_conversion::identity, int $right_conversion = value_conversion::identity,
		public private(set) ?result_observation $observation = null)
	{
		$this->operator = $operator;
		$this->execution = $execution;
		$this->left_conversion = $left_conversion;
		$this->right_conversion = $right_conversion;
	}

	/** METHODS */
	/** Distinct strict scalar kinds have a fixed outcome. Other peers need a payload comparator. */
	public function admitted(flavor $flavor): bool
	{
		return $this->execution === null || $this->execution->calculation($this->operator, $this->execution, $flavor)?->scalar_kind() === value_kind::boolean;
	}

	public function settle_operands(type_definition $left, type_definition $right): void
	{
		$this->left = value_projection::resolve($left);
		$this->right = value_projection::resolve($right);
	}
}

/** How to preserve the converted left bytes until the right operand is ready. */
enum byte_comparison
{
	case borrow_left;
	case snapshot_left;
	case literal_left;
	case literal_right;
	case literal_pair;
}

/** Fresh text may join two stable spans or build the left value before reading the suffix. */
enum string_construction
{
	case sequential;
	case join;
}

/** Shared execution strategies for prepared numeric binary operations. */
enum numeric_execution
{
	case integer_word;
	case integer_order;
	case predicate;
	case native_word;
	case native_floating;
}

/** An admitted comparison observes one presence state or compares two allocation identities. */
enum owner_comparison
{
	case left_presence;
	case right_presence;
	case identity;
}

/** Owns operands of e.g. value < limit or ready && valid; inherited type readiness records successful admission. */
class ast_binary_expression extends ast_expression
{
	/** PROPERTIES */
	/** Native owning left operand; lazy operators test its truthiness or presence before deciding whether to evaluate the RHS. */
	public private(set) ast_expression $left;
	/** Native owning right operand. */
	public private(set) ast_expression $right;
	public private(set) binary_operator $operator;

	/** PREP FACTS */
	/** Prepared fact: a standard map selects its provider method. A vector selects its value comparison. */
	public private(set) ast_collection_call|vector_membership|null $membership = null;
	/** Prepared fact: ordinary binary settlement retains the execution descriptor until reset; key tests leave it absent. */
	protected ?type_definition $execution_type = null;
	/** Prepared fact: coalescing tests the selected operand directly. */
	public private(set) bool $condition_only = false;
	/** Prepared fact: possible successful payloads of a runtime-dispatched operation. */
	public private(set) int $result_kinds /** uint16 */ = 0;
	/** Prepared fact: selected numeric execution; null for operations owned by another path. */
	public private(set) ?numeric_execution $numeric_execution = null;
	/** Prepared fact: compare the byte sequences of the approved operand payloads. */
	public private(set) ?byte_comparison $byte_comparison = null;
	/** Prepared fact: selected text construction, absent for other binary expressions. */
	public private(set) ?string_construction $string_append = null;
	/** Prepared fact: fixed comparison outcome that still requires both operands to be evaluated. */
	public private(set) ?bool $fixed_comparison = null;
	/** Prepared fact: presence or owner identity comparison strategy; null for other comparisons. */
	public private(set) ?owner_comparison $owner_comparison = null;
	/** Prepared fact: positive payload comparison selected for a state-preserving peer comparison. */
	public ?prepared_peer_equality $peer_equality = null;
	/** Prepared fact: approved left conversion; identity before settlement or after reset. */
	public int $left_conversion /** uint16 */ = value_conversion::identity;
	/** Prepared fact: approved right conversion; identity before settlement or after reset. */
	public int $right_conversion /** uint16 */ = value_conversion::identity;

	/** CONSTRUCTOR */

	/** Attach both source operands once; semantic links remain on their original occurrences. */
	public function __construct(ast_expression $left, binary_operator $operator, ast_expression $right)
	{
		parent::__construct($left->start, $right->end);
		$this->left = $left;
		$this->right = $right;
		$this->operator = $operator;
		if (!($this instanceof ast_continued_comparison)) $left->attach($this);
		$right->attach($this);
	}

	/** METHODS */
	public function collect_inputs(prepared_input_collector $inputs): ?bool
	{
		return $inputs->expression($this->left) && $inputs->expression($this->right);
	}

	public function possible_kinds(): int /** uint16 */
	{
		return $this->result_kinds ?: parent::possible_kinds();
	}

	/** A primitive calculation preserves a selected inline slot when both operands do. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		if ($this->operator->logical()) {
			if ($this->type_def === null || !$proof->condition($this->left)) return false;
			// A proven Boolean shortcut excludes the right side. Otherwise it can execute.
			$left = $this->left->constant();
			if (($left === false && $this->operator === binary_operator::logical_and)
				|| ($left === true && $this->operator === binary_operator::logical_or)) return true;
			return $proof->condition($this->right);
		}
		return $this->numeric_execution !== null && $this->left->observe_storage($proof) && $proof->conversion($this->left_conversion)
			&& $this->right->observe_storage($proof) && $proof->conversion($this->right_conversion);
	}

	public function settle_membership(type_definition $receiver, ?ast_collection_call $probe): void
	{
		$this->membership = $receiver instanceof element_membership_type ? $receiver->membership($this->left->type_def()) : $probe;
		$this->settle_binary(type_registry::boolean(), $receiver);
	}

	/** Presence selects a branch, whose normal completion needs only effects or truth. */
	public function settle_coalescing_use(bool $condition): void
	{
		$this->settle_value($condition ? return_behavior::condition_type() : return_behavior::discarded(true), null);
		$this->execution_type = $this->left->value_type();
		$this->condition_only = $condition;
	}

	/** Publish the result and conversions, with a folded value for integer constant declarations. */
	public function settle_binary(type_definition $result, ?type_definition $execution = null,
		int $left /** uint16 */ = value_conversion::identity, int $right /** uint16 */ = value_conversion::identity, ?int $folded /** ?int64 */ = null, ?prepared_peer_equality $peer_equality = null,
		?owner_comparison $owner_comparison = null, int $result_kinds /** uint16 */ = 0): void
	{
		$this->settle_value($result, $folded);
		$peer_equality?->settle_operands($this->left->type_def(), $this->right->type_def());
		$this->peer_equality = $peer_equality;
		$this->owner_comparison = $owner_comparison;
		$this->result_kinds = $result_kinds;
		$this->execution_type = $execution ?? $this->left->value_type();
		$this->left_conversion = $left;
		$this->right_conversion = $right;
		if (!$this->operator->logical() && $this->execution_type->operand_payload() === $this->execution_type) {
			$this->left_conversion |= $this->left->operator_extraction();
			if ($this->right->completion() !== return_behavior::no_continuation) $this->right_conversion |= $this->right->operator_extraction();
		}
		$conversions = $this->left_conversion | $this->right_conversion;
		$kind = $result->scalar_kind();
		// Peer bindings own alternative states. Ordinary numeric predicates can extract checked operands.
		if ($folded === null && $peer_equality === null) {
			$this->numeric_execution = $this->execution_type->numeric_execution_strategy($this->operator);
			if (($this->numeric_execution === numeric_execution::integer_word && $conversions !== value_conversion::identity)
				|| ($this->numeric_execution === numeric_execution::predicate && !value_conversion::predicate_inputs($left, $right))) {
				$this->numeric_execution = numeric_execution::native_word;
			}
		}
		if ($kind === value_kind::boolean && !($conversions & value_conversion::EXTRACT)) $this->settle_scalar_equality();
		$this->byte_comparison = null;
		if ($folded === null && $peer_equality === null
			&& $this->execution_type->uses_byte_comparison($this->operator)
			&& $this->left->value_type() === $this->execution_type
			&& $this->right->value_type() === $this->execution_type) {
			// A direct local read or literal cannot write through an alias. Calls and
			// converted or guarded reads keep the snapshot even if they return a reference.
			$stable = $conversions === value_conversion::identity
				&& $this->left instanceof ast_name_expression && $this->left->declaration() instanceof ast_local_binding
				&& $this->right instanceof ast_name_expression && $this->right->declaration() instanceof ast_local_binding;
			$l = $this->left instanceof ast_string_expression && $this->left->static_bytes($this->left_conversion) !== null;
			$r = $this->right instanceof ast_string_expression && $this->right->static_bytes($this->right_conversion) !== null;
			$this->byte_comparison = match (true) {
				$l && $r => byte_comparison::literal_pair,
				$l => byte_comparison::literal_left,
				$r => byte_comparison::literal_right,
				$stable => byte_comparison::borrow_left,
				default => byte_comparison::snapshot_left,
			};
		}
		$this->string_append = $this->execution_type->uses_string_append($this->operator)
			? ($this->static_join() ? string_construction::join : string_construction::sequential) : null;
	}

	/** Only a literal and a side-effect-free local or another literal can share one acquisition. */
	private function static_join(): bool
	{
		if ($this->left_conversion !== value_conversion::identity
			|| $this->right_conversion !== value_conversion::identity) return false;
		$literal = false;
		foreach ([$this->left, $this->right] as $input) {
			if ($input instanceof ast_string_expression && $input->static_bytes(value_conversion::identity) !== null) $literal = true;
			elseif (!$input instanceof ast_name_expression || !$input->declaration() instanceof ast_local_binding) return false;
		}
		return $literal;
	}

	/** Same-domain scalar equality uses a direct predicate. Distinct strict identities can have a fixed outcome. */
	private function settle_scalar_equality(): void
	{
		$equal = match ($this->operator) {
			binary_operator::identical, binary_operator::equal => true,
			binary_operator::not_identical, binary_operator::not_equal => false,
			default => null,
		};
		if ($equal === null) return;
		$left = value_projection::comparison_type($this->left);
		$right = value_projection::comparison_type($this->right);
		if ($left === $right) {
			if ($this->peer_equality !== null || $this->numeric_execution !== null) return;
			if ($left->scalar_kind() === value_kind::null) $this->fixed_comparison = $equal;
			elseif ($left->integer_fits_int64() || in_array($left->scalar_kind(), [value_kind::boolean, value_kind::floating], true)) {
				$this->numeric_execution = numeric_execution::predicate;
			}
		} elseif (in_array($this->operator, [binary_operator::identical, binary_operator::not_identical], true)
			&& type_registry::strict_scalar_identity_peer($left) && type_registry::strict_scalar_identity_peer($right)) {
			$this->fixed_comparison = !$equal;
		}
	}

	public function execution_type(): type_definition
	{
		return $this->execution_type ?? throw new \LogicException('Binary operation is not prepared');
	}

	/** Clear the selected operation and conversions before incremental re-preparation. */
	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->membership = null;
		$this->condition_only = false;
		$this->execution_type = null;
		$this->numeric_execution = null;
		$this->result_kinds = 0;
		$this->byte_comparison = null;
		$this->string_append = null;
		$this->fixed_comparison = null;
		$this->owner_comparison = null;
		$this->peer_equality = null;
		$this->left_conversion = value_conversion::identity;
		$this->right_conversion = value_conversion::identity;
	}
}

/** Key policy equality is distinct from general source equality. */
final class ast_key_equivalence extends ast_binary_expression
{
}

/** Its left operand is a non-owning link to the previous comparison's right operand. */
final class ast_continued_comparison extends ast_binary_expression
{
	/** The preceding link already collected the middle operand. */
	public function collect_inputs(prepared_input_collector $inputs): ?bool
	{
		return $inputs->expression($this->right);
	}
}

/** Strict indexed comparison whose bare RHS can bind to a declaration or denote a missing key. */
final class ast_key_comparison extends ast_binary_expression
{
	public function settle_key_test(): void
	{
		$this->settle_value(type_registry::boolean(), null);
	}

	/** A bound RHS takes the ordinary binary settlement path and has an execution type. */
	public function tests_key(): bool
	{
		return $this->type_def !== null && $this->execution_type === null;
	}
}

/** Numeric prefix syntax identities, independent of token IDs; native uint8. */
enum unary_operator: int
{
	case positive = 1;
	case negative = 2;
	case bit_not = 3;
}

/** Owns the operand of e.g. -count(); inherited readiness stores only the approved result type. */
final class ast_unary_expression extends ast_expression
{
	/** PROPERTIES */
	public private(set) unary_operator $operator;
	public private(set) int $conversion /** uint16 */ = value_conversion::identity;
	/** Native owning operand; the result is a value, never assignable storage. */
	public private(set) ast_expression $operand;

	/** CONSTRUCTOR */
	/** $start/$end: token positions spanning the sign and operand, including operand grouping. */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, unary_operator $operator,
		ast_expression $operand)
	{
		parent::__construct($start, $end);
		$this->operator = $operator;
		$this->operand = $operand;
		$operand->attach($this, observe: true);
	}

	/** METHODS */
	public function collect_inputs(prepared_input_collector $inputs): ?bool
	{
		return $inputs->expression($this->operand);
	}

	/** A primitive unary operation adds no invalidating effect to its operand. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		return $proof->observe($this->operand) && $proof->conversion($this->conversion);
	}

	/** Only declaration folding supplies a known integer result. */
	public function settle_unary(type_definition $type, ?int $folded /** ?int64 */ = null): void
	{
		$this->settle_value($type, $folded);
		$this->conversion = value_conversion::identity | $this->operand->operator_extraction();
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->conversion = value_conversion::identity;
	}
}

/** Runtime word operations consume checked integer inputs. Group offsets count elements. */
final class ast_probe_word extends ast_expression
{
	/** CONSTANTS */
	/** @var array<string,int> */
	public const array ARITY = [
		'__runtime_bits'=>3, '__runtime_set_byte'=>3, '__runtime_group_masks'=>3,
		'__runtime_first64'=>1, '__runtime_rest64'=>1, '__runtime_first32'=>1, '__runtime_rest32'=>1,
		'__runtime_weak_alive'=>2, '__runtime_weak_identity'=>1,
	];

	/** @var array<string,string> Owner, word, plan, literal field, value and declaration-order pack. */
	public const array SPARSE = [
		'__runtime_sparse_masks'=>'sii', '__runtime_sparse_capacity'=>'s',
		'__runtime_sparse_count'=>'s', '__runtime_sparse_control'=>'si',
		'__runtime_sparse_read'=>'sif', '__runtime_sparse_insert'=>'sii*', '__runtime_sparse_replace'=>'sifv',
		'__runtime_sparse_erase'=>'si', '__runtime_sparse_relocate'=>'sp',
		'__runtime_sparse_clear'=>'s', '__runtime_sparse_reset'=>'s',
	];

	/** PROPERTIES */
	public private(set) string $op;
	/** @var ast_expression[] */
	public private(set) array $args /** list<ast_expression> */;

	/** PREP FACTS */
	/** Prepared fact: byte stride for dense group reads, zero for other operations. */
	public private(set) int $stride /** uint32 */ = 0;
	/** Prepared fact: selected field ordinal. Absent for whole values and header operations. */
	public private(set) ?int $member /** uint32 */ = null;
	/** Prepared fact: true for a complete element operation. */
	public private(set) bool $whole = false;
	/** Prepared fact: only synchronous observations can omit the owned snapshot. */
	public private(set) bool $borrowed = false;

	/** CONSTRUCTOR */
	/** @param list<ast_expression> $args */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, string $op, array $args)
	{
		parent::__construct($start, $end);
		$this->op = $op;
		$this->args = $args;
		foreach ($args as $child) $child->attach($this, observe: true);
	}

	/** METHODS */
	public function role(int $i /** uint32 */): string
	{
		if ($this->whole && $i >= 2 && $this->op === '__runtime_sparse_replace') return 'v';
		return self::SPARSE[$this->op][$i] ?? '*';
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->stride = 0;
		$this->member = null;
		$this->whole = $this->borrowed = false;
	}

	public function select_member(int $index /** uint32 */): void
	{
		$this->member = $index;
	}

	public function select_whole(): void
	{
		$this->whole = true;
	}

	public function borrow_read(): void
	{
		$this->borrowed = true;
	}

	public function settle_member(type_definition $type): void
	{
		$this->settle_value($type, null);
	}

	public function settle_word(int $stride /** uint32 */): void
	{
		$this->stride = $stride;
		// Packed masks and bit scans have the same canonical result as a key hash.
		$this->settle_value(type_registry::integer(), null);
	}

	/** STATIC METHODS */
	public static function accepts(string $op, int $arity /** uint32 */): bool
	{
		return match ($op) {
			'__runtime_sparse_insert' => $arity >= 4,
			'__runtime_sparse_read', '__runtime_sparse_replace' => in_array($arity, [strlen(self::SPARSE[$op]), strlen(self::SPARSE[$op]) - 1], true),
			default => $arity === (isset(self::SPARSE[$op]) ? strlen(self::SPARSE[$op]) : (self::ARITY[$op] ?? -1)),
		};
	}
}

/** Internal HashKey observation. Its only child supplies the canonical key policy. */
final class ast_key_hash extends ast_expression
{
	public function __construct(int $start, int $end, public private(set) ast_expression $operand)
	{
		parent::__construct($start, $end);
		$operand->attach($this, observe: true);
	}

	public function settle_hash(): void
	{
		$this->settle_value(type_registry::integer(), null);
	}
}

/** Logical negation, e.g. !ready(); owns one operand and retains only the inherited bool result fact. */
final class ast_not_expression extends ast_expression
{
	/** Native owning operand; interpreted through its generated condition handler. */
	public private(set) ast_expression $operand;

	/** $start: position of !; $end: exclusive token position including operand grouping. */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_expression $operand)
	{
		parent::__construct($start, $end);
		$this->operand = $operand;
		$operand->attach($this, observe: true);
	}

	public function collect_inputs(prepared_input_collector $inputs): ?bool
	{
		return $inputs->expression($this->operand);
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->type_def !== null && $proof->condition($this->operand);
	}

	public function settle_not(): void
	{
		$this->settle_value(type_registry::boolean(), null);
	}
}

/** Explicit value conversion, e.g. (byte) count; owns syntax and caches only the approved conversion. */
final class ast_cast_expression extends ast_expression
{
	/** PROPERTIES */
	/** Native owning written type syntax. */
	public private(set) ast_type_reference $type_reference;
	/** Native owning operand; a cast produces a value, never mutable-reference storage. */
	public private(set) ast_expression $operand;

	/** PREP FACTS */
	/** Prepared fact: conversion of a reached boolean alternative. Null requires checked payload access. */
	public private(set) ?int $alternative_conversion /** uint16 */ = null;
	/** Prepared fact: standard list projections captured by a structural boxed cast. @var array<string,structural_collection> */
	public private(set) array $export_lists = [];
	/** Prepared fact: selected text strategy for a string cast, null for other casts or before preparation. */
	public private(set) ?prepared_text_format $text_format = null;
	/** Prepared fact: extract an exact checked result into a plain installed inline record. */
	public private(set) bool $checked_inline_result = false;
	/** Prepared fact: generated conversion decision; null before preparation or after reset. */
	protected ?int $conversion /** uint16 */ = null;

	/** CONSTRUCTOR */
	/** $start/$end: token positions spanning the written target and operand, including operand grouping. */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_type_reference $type_reference,
		ast_expression $operand)
	{
		parent::__construct($start, $end);
		$this->type_reference = $type_reference;
		$this->operand = $operand;
		$this->attach_children([$type_reference, $operand]);
	}

	/** METHODS */
	/** Formatting may invoke authored code. Require the exact prepared conversion. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->conversion !== null && $this->text_format === null && $this->alternative_conversion === null
			&& $proof->observe($this->operand) && $proof->conversion($this->conversion);
	}

	/** Keep converted scalar facts on this occurrence; the generated destination owns conversion behavior.
	 * @param array<string,structural_collection> $lists */
	public function settle_cast(type_definition $type, int $conversion /** uint16 */,
		array $lists /** array<string,structural_collection> */ = [], bool $checked_inline_result = false): void
	{
		$this->export_lists = $lists;
		$this->checked_inline_result = $checked_inline_result;
		$this->settle_value($type, $type->evaluate_constant($conversion, $this->operand), true);
		$this->conversion = $conversion;
		$protocol = $this->operand->checked_result ?? $this->operand->type_def()->result_protocol();
		if ($protocol?->projection->has_sentinel() && $this->source()->flavor === flavor::php) {
			$this->alternative_conversion = $type->explicit_boolean_conversion();
		}
	}

	public function settle_text_cast(type_definition $type, prepared_text_format $format): void
	{
		$this->settle_cast($type, $format->conversion ?? value_conversion::stringable_text);
		$this->text_format = $format;
	}

	public function conversion(): int /** uint16 */
	{
		return $this->conversion ?? throw new \LogicException('Cast conversion is not settled');
	}

	/** Clear conversions and collection projections so the cast can be prepared again. */
	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->conversion = null;
		$this->alternative_conversion = null;
		$this->export_lists = [];
		$this->text_format = null;
		$this->checked_inline_result = false;
	}
}

/** Presence query, e.g. isset(value); retains its carrier operand without extracting the payload. */
final class ast_isset_expression extends ast_expression
{
	/** PROPERTIES */
	/** Native owning queried expression. */
	public private(set) ast_expression $operand;

	/** PREP FACTS */
	/** Prepared fact: ordinary slot observation, separate from indexed and result probes. */
	public private(set) bool $ordinary_presence = false;

	/** Prepared fact: single-key entry probe, the index remains owned by the operand. */
	public private(set) ?ast_index_expression $indexed_entry = null;

	/** CONSTRUCTOR */
	/** $start/$end: token positions including the keyword and closing parenthesis. */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_expression $operand,
		public private(set) bool $success_query = false)
	{
		parent::__construct($start, $end);
		$this->operand = $operand;
		$operand->attach($this, observe: true);
	}

	/** METHODS */
	public function collect_inputs(prepared_input_collector $inputs): ?bool
	{
		return $this->ordinary_presence || $this->operand->ordinary_storage() ? $inputs->expression($this->operand) : null;
	}

	public function settle_presence(?ast_index_expression $indexed_entry = null): void
	{
		$this->indexed_entry = $indexed_entry;
		$this->ordinary_presence = $indexed_entry === null && !$this->success_query && Resolved_Value::ordinary_presence($this->operand->type_def());
		$this->settle_value(type_registry::boolean(), null);
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->indexed_entry = null;
		$this->ordinary_presence = false;
	}
}

/** One prepared write supplies its result and any continued access to the selected destination. */
interface prepared_mutation
{
	public function mutation(): ast_statement;
}

/** Prefix updates preserve access to the selected destination. Postfix updates only deliver the old value. */
final class ast_update_expression extends ast_expression implements prepared_mutation
{
	public function __construct(public private(set) ast_update_statement $update)
	{
		parent::__construct($update->start, $update->end);
		$update->attach($this, observe: true);
	}

	public function mutation(): ast_statement
	{
		return $this->update;
	}

	public function settle_update(): void
	{
		$type = $this->update->branches?->type ?? $this->update->selected?->type_def()
			?? ($this->update instanceof ast_index_update ? $this->update->target->type_def() : $this->update->local_def()->type_def());
		$this->settle_value($type, null);
		if ($this->update->continues_destination() && $type->return_behavior() === return_behavior::value) $this->select_access(expression_access::replaceable);
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->update->reset_preparation();
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->type_def !== null && Storage_Stability::plain($this->type_def) && $this->mutation()->observe_storage($proof);
	}
}

/** A numeric field write with an independent value snapshot, e.g. ($point->x += 2). */
final class ast_property_write_expression extends ast_expression implements prepared_mutation
{
	public private(set) ast_property_compound|ast_property_update $write;

	public function __construct(ast_property_compound|ast_property_update $write, int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($start, $end);
		$this->write = $write;
		$this->attach_children([$write]);
	}

	public function mutation(): ast_statement
	{
		return $this->write;
	}

	public function settle_write(): void
	{
		$this->settle_value($this->write->target->type_def(), null);
		if ($this->write->continues_destination()) $this->select_access(expression_access::replaceable);
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->type_def !== null && Storage_Stability::plain($this->type_def) && $this->mutation()->observe_storage($proof);
	}
}

/** An assignment used as an expression, e.g. while ((n = read()) >= 0). */
final class ast_condition_assignment extends ast_expression implements prepared_mutation
{
	/** PREP FACTS */
	/** Prepared fact: statement view over the operands owned by this expression. */
	public private(set) ast_assignment_statement|ast_field_assignment|ast_index_assignment|null $write = null;
	/** Prepared fact: RHS conversion for the committed result. */
	public private(set) ?int $conversion /** uint16 */ = null;

	/** CONSTRUCTOR */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, public private(set) ast_expression $target,
		public private(set) ast_expression $value, public private(set) ?binary_operator $operator = null)
	{
		parent::__construct($start, $end);
		$this->attach_children([$target, $value]);
	}

	/** METHODS */
	public function ordinary_storage(): bool
	{
		return $this->target->ordinary_storage();
	}

	public function mutation(): ast_statement
	{
		return $this->write ?? throw new \LogicException('Assignment is not prepared');
	}

	public function settle_assignment(ast_assignment_statement|ast_field_assignment|ast_index_assignment $write, int $conversion /** uint16 */,
		expression_access $access = expression_access::replaceable): void
	{
		$type = ($write instanceof ast_assignment_statement ? $write->branches?->type : null) ?? $this->target->type_def();
		$this->settle_value($type, null);
		if ($type->return_behavior() === return_behavior::value) $this->select_access($access);
		$this->write = $write;
		$this->conversion = $conversion;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->write = null;
		$this->conversion = null;
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->type_def !== null && Storage_Stability::plain($this->type_def) && $this->mutation()->observe_storage($proof);
	}
}
