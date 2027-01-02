<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * One shared activation owns its reservation. Forwarding constrains the descriptor independently.
 * Stage 3. Keep aligned local slots distinct from the raw per-copy budget across the call graph.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::RESOURCES)]
#[MigrationPending('M08')]
final class shared_frame
{
	/** PROPERTIES */
	/** Aligned bytes in this activation. A projected record supplies its own per-slot limits. */
	public private(set) ?int $local_limit /** uint32 */;
	/** Smallest raw per-copy budget in the chain, or null when all copies can spill. */
	public private(set) ?int $limit /** uint32 */;
	/** Peak simultaneous snapshots forwarding one whole Element to replacement. */
	public private(set) ?int $replacement_snapshots /** uint32 */;
	public private(set) bool $staged = false;

	/** CONSTRUCTOR */
	public function __construct(int $snapshots /** uint32 */, bool $projected, bool $replacement)
	{
		$this->limit = $snapshots ? intdiv(shared_scratch::FRAME_BYTES, $snapshots) : null;
		$this->local_limit = $projected ? null : $this->descriptor_limit();
		$this->replacement_snapshots = $replacement ? $snapshots : null;
	}

	/** METHODS */
	/** Staging releases only the local restriction before the forwarding graph closes. */
	public function stage(): void
	{
		$this->staged = true;
		$this->limit = null;
	}

	/** Projected relays charge each member through its record projection. */
	public function project(): void
	{
		$this->local_limit = $this->limit = null;
	}

	/** A relay forwarding an intact value must account for its own live copies too. */
	public function inherit(self $callee, ?int $relay_snapshots /** uint32 */): bool
	{
		$limit = $this->limit;
		$replacement = $this->replacement_snapshots;
		if ($callee->limit !== null) $this->limit = min($limit ?? shared_scratch::FRAME_BYTES, $callee->limit);
		if ($callee->replacement_snapshots !== null && $relay_snapshots !== null)
			$this->replacement_snapshots = max($replacement ?? $relay_snapshots, $callee->replacement_snapshots);
		return $limit !== $this->limit || $replacement !== $this->replacement_snapshots;
	}

	public function descriptor_limit(): ?int /** uint32 */
	{
		return $this->limit === null ? null : $this->limit & ~shared_scratch::ALIGNMENT_PADDING;
	}

	/** Charge each simultaneous inline owner in this frame. Independent staged copies can spill. */
	public function fits_inline_argument(type_definition $type): bool
	{
		if ($this->limit === null || !$type instanceof buffer_type_definition || !$type->inline) {
			return true;
		}
		return $type->storage_bound() + shared_scratch::ALIGNMENT_PADDING <= $this->limit;
	}
}

/**
 * Count independent reservations for one shared body. Check the completed
 * frame separately because forwarding can require padding or staged storage.
 * Stage 3. Track overlapping reservations separately from final frame sizing.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::RESOURCES)]
#[MigrationPending('M08')]
final class shared_scratch
{
	/** CONSTANTS */
	/** One fixed slot covers the current normalized word, string and qualified collection transports. */
	public const int SLOT_BYTES = Generic_Capabilities::SLOT_BYTES;
	public const int FRAME_BYTES = Generic_Capabilities::FRAME_BYTES;
	/** A dynamically aligned slot may start up to seven bytes after the preceding value. */
	public const int ALIGNMENT_PADDING /** uint8 */ = 7;

	/** PROPERTIES */
	public private(set) int $slots /** uint64 */ = 0;
	/** Straight-line staging remains possible through identity locals until the return. */
	private bool $named_locals = true;
	/** @var array<int,int> Simultaneous guarded copies of each canonical field layout. */
	private array $live = [];
	/** @var array<int,int> Independent backings already charged for that layout. */
	private array $peak = [];
	/** @var list<int> */
	private array $temporaries = [];
	/** @var list<int> */
	private array $locals = [];
	private ?type_definition $named_result = null;
	private bool $first_statement = true;
	public private(set) bool $staged_iteration = false;
	/** @var array<int,int> Eligible receiver comparison counts keyed by the prepared condition. */
	private array $tests = [];
	private int $receiver_copies /** uint64 */ = 0;
	private ?int $terminal_fields /** uint32 */ = null;

	/** METHODS */
	/** Stage 3. Retiring a guard frees its backing for reuse without refunding the frame charge. */
	#[Migrated('M08')]
	#[Action('reserve_scratch')]
	#[Consumes(Contract::PHYSICAL_PLAN)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	public function reserve(int $count /** uint64 */ = 1): void
	{
		if ($count < 0) throw new \InvalidArgumentException('Negative scratch reservation');
		if ($count > PHP_INT_MAX - $this->slots) throw new \OverflowException('Scratch reservation overflow');
		$this->slots += $count;
	}

	/** A split copy owns each field until its guard leaves the statement or lexical block.
	 * Overlapping calls in one expression stay independent, including during acquisition. */
	public function new_backing(?record_type_definition $type, bool $local, bool $whole = false): bool
	{
		// Zero denotes a normalized word. Whole and split storage cannot alias.
		$id = $type === null ? 0 : ($whole ? -1 : 1) * spl_object_id($type);
		if ($local) $this->locals[] = $id;
		else $this->temporaries[] = $id;
		$count = $this->live[$id] = ($this->live[$id] ?? 0) + 1;
		if ($count <= ($this->peak[$id] ?? 0)) return false;
		$this->peak[$id] = $count;
		return true;
	}

	public function block_mark(): int
	{
		return count($this->locals);
	}

	public function temporary_mark(): int
	{
		return count($this->temporaries);
	}

	public function end_temporaries(int $mark): void
	{
		self::retire($this->temporaries, $this->live, $mark);
	}

	public function end_block(int $mark): void
	{
		self::retire($this->locals, $this->live, $mark);
	}

	/** Consume a completed top-level statement without revisiting the body at signature publication.
	 * @param array<int|string,type_definition> $binders */
	public function statement(ast_statement $statement, array $binders): void
	{
		$this->staged_iteration = $this->first_statement && $statement instanceof ast_foreach_statement
			&& self::can_stage_owned_map_row($statement, $binders);
		$this->first_statement = false;
		if ($statement instanceof ast_return_statement && ($value = $statement->value)) {
			if ($this->named_locals && $statement->conversion() === value_conversion::identity
				&& self::named_stage_source($value, $binders)) $this->named_result = $value->type_def();
			if ($this->receiver_copies && $value->type_def() instanceof record_type_definition
				&& ($constructor = $value->record_call ?? null) && array_all($constructor->arguments, self::receiver_scratch_field(...)))
				$this->terminal_fields = count($constructor->arguments);
		}
		$this->named_locals = $this->named_locals && $statement::class === ast_local_declaration::class
			&& self::staged_binder($statement->type_def(), $binders) && $statement->initialization() === value_conversion::identity
			&& $statement->initializer?->type_def() === $statement->type_def() && self::named_stage_source($statement->initializer, $binders);
	}

	/** Preparation has already qualified equality on a non-Integer binder. */
	public function comparison(ast_binary_expression $value): void
	{
		if (self::receiver_scratch_field($value->left) && self::receiver_scratch_field($value->right))
			$this->tests[spl_object_id($value)] = 2;
	}

	/** Only side-effect-free leaves can share scratch across a short-circuit test. */
	public function lazy_test(ast_binary_expression $value): void
	{
		$left = $this->test_copies($value->left);
		$right = $this->test_copies($value->right);
		if ($left !== null && $right !== null) $this->tests[spl_object_id($value)] = $left + $right;
	}

	private function test_copies(ast_expression $value): ?int
	{
		while ($value instanceof ast_not_expression) $value = $value->operand;
		if ($value instanceof ast_name_expression || $value instanceof ast_keyword_expression) return 0;
		return $this->tests[spl_object_id($value)] ?? null;
	}

	public function receiver_test(ast_expression $condition): void
	{
		$this->receiver_copies += $this->test_copies($condition) ?? 0;
	}

	/** Each comparison holds two operands. They retire before the terminal literal acquires its fields. */
	public function reusable_receiver_places(): int
	{
		return $this->terminal_fields === null ? 0 : max(0, $this->receiver_copies - max(0, 2 - $this->terminal_fields));
	}

	/** Straight-line binder values have one cleanup for each independently reached acquisition.
	 * @param array<int|string,type_definition> $binders */
	public function prepare_named_staging(ast_function_declaration $fn, shared_generic_plan $plan, array $binders): void
	{
		if ($this->named_result !== $fn->return_type_def() || $plan->frame->limit === null || !$plan->storage_only
			|| $plan->collection || $plan->shapes || $plan->writes || $plan->destinations || $plan->uses
			|| $plan->fixed_result || !self::staged_binder($fn->return_type_def(), $binders)) return;
		foreach ($fn->parameters as $parameter) {
			if ($parameter->mode === passing_mode::reference || !self::staged_binder($parameter->type_def(), $binders)) return;
		}
		$plan->frame->stage();
	}

	/** STATIC METHODS */
	/**
	 * Restore a valid prefix of copy or row reservations without refunding the peak frame charge.
	 * @param list<int|string> $stack
	 * @param array<int|string,int> $live
	 */
	public static function retire(array &$stack, array &$live, int $mark /** uint32 */): void
	{
		if ($mark < 0 || $mark > count($stack)) throw new \LogicException('Invalid scratch lifetime mark');
		while (count($stack) > $mark) --$live[array_pop($stack)];
	}

	/** A selected row has two owned results and two identity snapshots inside the sink call.
	 * @param array<int|string,type_definition> $binders */
	private static function can_stage_owned_map_row(ast_foreach_statement $loop, array $binders): bool
	{
		if ($loop->mode !== iteration_delivery::owned
			|| $loop->keys_only || $loop->delivery || $loop->destination !== $loop->value
			|| $loop->conversion !== value_conversion::identity || !$loop->key || !$loop->item_call || !$loop->key_call) return false;
		$statements = $loop->body->statements;
		$write = $statements[0] ?? null;
		if (count($statements) !== 1 || !$write instanceof ast_index_assignment || !($sink = $write->collection_call)
			|| $sink->type_def()->return_behavior() !== return_behavior::no_value || !$sink->has_direct_signature()
			|| !($call = $sink->function_def()) instanceof generic_call_binding) return false;
		$source = $loop->source_value;
		$target = $sink->receiver;
		if (!$source instanceof ast_name_expression || !$source->local_binding() instanceof ast_parameter_declaration
			|| !$target instanceof ast_name_expression || !$target->local_binding() instanceof ast_parameter_declaration
			|| $target->local_binding()->mode !== passing_mode::reference || $target->type_def() !== $source->type_def()) return false;
		$roles = Collection_Roles::of($source->type_def());
		if (!isset($roles['Map'], $roles['IndexInsertable'])) return false;
		$parameters = $call->generic_family->declaration()->parameters;
		if (count($parameters) !== 2 || count($sink->arguments) !== 2) return false;
		foreach ([[$loop->key, $loop->key_call], [$loop->value, $loop->item_call]] as $i => [$binding, $read]) {
			$operand = $sink->arguments[$i];
			$type = $binding->type_def();
			if (!$type instanceof generic_parameter_type || !self::staged_binder($type, $binders) || !$read->has_direct_signature()
				|| !$read->function_def() instanceof generic_call_binding || $read->type_def() !== $type
				|| $read->receiver !== $source || count($read->arguments) !== 1 || !$read->arguments[0] instanceof ast_collection_position
				|| !$operand instanceof ast_name_expression || $operand->local_binding() !== $binding
				|| $parameters[$i]->mode !== passing_mode::value || $call->parameter_type($i) !== $type
				|| $sink->conversion($i) !== value_conversion::identity) return false;
		}
		return true;
	}

	/** @param array<int|string,type_definition> $binders */
	private static function staged_binder(type_definition $type, array $binders): bool
	{
		$binder = Physical_Storage::symbolic($type, $binders);
		return $binder && $binder->element() && !$binder->integer();
	}

	/** A direct call may construct the slot after evaluating its named operands in source order.
	 * @param array<int|string,type_definition> $binders */
	private static function named_stage_source(ast_expression $value, array $binders): bool
	{
		if ($value::class === ast_name_expression::class) return $value->local_binding() instanceof ast_local_binding;
		if ($value::class !== ast_call_expression::class || $value->receiver !== null || !$value->has_direct_signature()
			|| !($call = $value->function_def()) instanceof generic_call_binding) return false;
		$parameters = $call->generic_family->declaration()->parameters;
		if (count($value->arguments) !== count($parameters)) return false;
		foreach ($value->arguments as $i => $argument) {
			if ($argument::class !== ast_name_expression::class || !$argument->local_binding() instanceof ast_local_binding
				|| !self::staged_binder($argument->type_def(), $binders) || $argument->type_def() !== $call->parameter_type($i)
				|| $parameters[$i]->mode === passing_mode::reference || $value->conversion($i) !== value_conversion::identity) return false;
		}
		return true;
	}

	/** Only direct receiver-field copies participate in the scoped lowering pool. */
	private static function receiver_scratch_field(ast_expression $value): bool
	{
		return $value instanceof ast_field_expression && $value->receiver instanceof ast_this_expression
			&& $value->type_def() instanceof generic_parameter_type;
	}

	/** Reserve whole scratch slots for a local owner before its element is bound. */
	public static function buffer_slots(buffer_type_definition $type): int /** uint32 */
	{
		$header = $type->wide ? sequence_header::wide : sequence_header::compact;
		return intdiv($header->shared_bound($type->inline) + self::SLOT_BYTES - 1, self::SLOT_BYTES);
	}

	/** Bound fixed slots and the padding required for each dynamically aligned forward. */
	public static function fits(int $count /** uint64 */, int $padding /** uint8 */ = 0): bool
	{
		$stride = (self::SLOT_BYTES + $padding + self::ALIGNMENT_PADDING) & ~self::ALIGNMENT_PADDING;
		return $count <= intdiv(self::FRAME_BYTES, $stride);
	}
}
