<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/requirements.php';

/**
 * Physical slot dimensions are independent of normalized call words and live assignment.
 * Stage 3: reuse settled stride and alignment for inline, descriptor and frame slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::STORAGE)]
#[MigrationPending('M02')]
class lowered_slot_layout
{
	/** CONSTANTS */
	public const array COPY_WIDTHS = ['copy_1'=>1, 'copy_2'=>2, 'copy_4'=>4];
	public const int TEXT_CAPACITY = type_registry::STRING_PROVIDER['inline_capacity'];
	public const int TEXT_STRIDE = type_registry::STRING_PROVIDER['size'];
	public const int TEXT_ALIGNMENT = type_registry::STRING_PROVIDER['alignment'];
	public const int TEXT_WORDS = type_registry::STRING_PROVIDER['words'];
	public const string TEXT_TYPE = type_registry::STRING_PROVIDER['symbol'];

	/** PROPERTIES */
	/** Shares the settled slot geometry with the selected physical description. */
	public private(set) physical_geometry $geometry;
	public int $stride /** uint32 */ {
		get => $this->geometry->stride;
	}
	public int $alignment /** uint32 */ {
		get => $this->geometry->alignment;
	}

	/** CONSTRUCTOR */
	public function __construct(physical_geometry $geometry)
	{
		$this->geometry = $geometry;
	}

	/** METHODS */
	/** The inline optional prefixes the payload with its ordinary presence word. */
	public function with_record_presence(): self
	{
		$layout = new physical_layout_builder();
		$layout->append(8, 8);
		$layout->append($this->stride, $this->alignment);
		return new self($layout->geometry());
	}

	/** STATIC METHODS */
	public static function narrow_bits(string $slot): ?int /** uint8 */
	{
		return in_array($slot, lowered_layout::NARROW_WORDS, true) ? self::width($slot) * 8 : null;
	}

	public static function fixed_extent(string $slot): ?int /** uint32 */
	{
		return preg_match('/^bytes_([0-9]+)$/D', $slot, $size) ? (int)$size[1] : null;
	}

	/**
	 * Compose the frame slot from the same words and canonical text used by the inline layout.
	 * @param list<string> $fields Lowered field types in declaration order.
	 */
	public static function cooperative_record(array $fields): self
	{
		$layout = new physical_layout_builder();
		foreach ($fields as $field) {
			if (!in_array($field, ['i64', 'f64', 'string'], true)) throw new \LogicException("Unqualified cooperative record field $field");
			$slot = self::scalar_geometry($field);
			$layout->append($slot->stride, $slot->alignment);
		}
		return new self($layout->geometry());
	}

	/** Direct fields and descriptor copies share the same natural size and alignment. */
	public static function scalar_geometry(string $word): physical_geometry
	{
		if ($word === 'string') return new physical_geometry(self::TEXT_STRIDE, self::TEXT_ALIGNMENT);
		$width = $word === 'bool' ? 1 : self::width($word);
		return new physical_geometry($width, $width);
	}

	public static function width(string $word): int
	{
		return intdiv((int)substr($word, 1), 8);
	}

	protected static function physical_copy(int $bytes): string
	{
		if ($bytes === 8) return 'word';
		return array_search($bytes, self::COPY_WIDTHS, true) ?: throw new \LogicException("Invalid direct copy width $bytes");
	}
}

/**
 * Compare the active scalar in its physical layout, ignoring padding and inactive bytes.
 * Stage 3: compare active payloads using the same presence and value widths for either layout.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
final class lowered_equality
{
	public private(set) ?string $carrier;
	public private(set) bool $floating;
	public private(set) int $presence_bits;
	public private(set) int $bits;

	/** The carrier layout owns both field widths, including normalized boolean payloads. */
	public function __construct(string $kind)
	{
		$this->carrier = lowered_layout::carrier_layout_name($kind) ? $kind : null;
		$fields = $this->carrier ? lowered_layout::scalar_carrier($kind)->fields : [];
		$this->presence_bits = $fields ? (int)substr($fields['present'], 1) : 0;
		$this->floating = $kind === 'f64' || $kind === 'ir_nullable_float64';
		$this->bits = $fields ? (int)substr($fields['payload'], 1) : match ($kind) {
			'word', 'f64' => 64,
			'8', '16', '32' => (int)$kind,
		};
	}
}

/**
 * Unit-owned contracts are indexed by identity before any function body is lowered.
 * Stage 3: intern descriptor dependencies before publishing shared and concrete unit bodies.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::DESCRIPTORS, Responsibility::RESOURCES)]
#[MigrationPending('M01')]
final class structured_unit
{
	/** PROPERTIES */
	/** @var array<string,structured_function_symbol|structured_record_symbol|lowered_global> */
	public array $symbols = [];
	/** @var array<string,true> Definitions whose active values retire from app entry. */
	public array $entry_globals = [];
	/** @var array<string,scalar_function> Text helpers in the defining unit, including no-op startup. */
	public private(set) array $text_startups = [];
	/** @var list<lowered_global> Definitions retired by the unit in cleanup order. */
	public private(set) array $retired_globals = [];
	/** @var array<string,lowered_cursor_frame_plan> Plans published before LLVM cursor storage is emitted. */
	public array $cursor_plans = [];
	public private(set) Runtime_Requirements $requirements;
	public private(set) Physical_Elements $elements;
	/** @var array<string,shared_generic_plan> Source-owned generic algorithms. */
	public array $algorithms = [];
	/** @var string[][] Canonical provider bindings for bounded source-owned loops only. */
	public array $provider_loops /** array<string,array<string,string>> */ = [];
	/** @var array<string,scalar_function> Source-owned or optimizer-visible bodies. */
	public array $operations = [];
	/** @var array<string,generic_collection_layout|lowered_slot_layout|lowered_equality|table_provider|physical_member_layout|true> Interned physical projections used by this source. */
	public array $descriptors = [];
	/** @var array<string,array{scalar_function,scalar_function}> Consumer-owned copy and release operations. */
	public array $record_providers = [];
	/** @var array<string,lowered_layout> */
	public array $provider_layouts = [];
	/** @var array<string,array{array<string,physical_projection>,int}> Ordered projections and input arity of direct calls. */
	public private(set) array $shared_imports = [];

	/** @var array[] Consumer-specific inline requests keyed by caller and bound signature identity. */
	public private(set) array $inline_calls /** array<int,array<int,true>> */ = [];

	/** @var bool[] Body hints for optimizer-visible definitions in this unit. */
	public private(set) array $inline_hints /** array<string,true> */ = [];

	/** CONSTRUCTOR */
	/**
	 * @param array[]|null $primitives Installed physical primitive roles and symbol index.
	 * @param string[]|null $services Verified provider bindings by service name.
	 */
	public function __construct(public private(set) ?generic_visibility $visibility = null, public private(set) ?array $primitives = null, ?array $services = null)
	{
		$this->requirements = new Runtime_Requirements($services);
		$this->elements = new Physical_Elements();
		// Target text helpers use these ranges even in a unit with no explicit buffer declaration.
		foreach (['u8', 'string', 'i64'] as $slot) $this->elements->bind($slot, []);
	}

	/** METHODS */
	/** Only selected definitions need startup bodies and a unit retirement sequence. */
	public function plan_global_lifetimes(): void
	{
		$retire = [];
		foreach ($this->symbols as $symbol) {
			if (!$symbol instanceof lowered_global) continue;
			if (!isset($this->entry_globals[$symbol->name])) {
				if ($symbol->needs_retirement()) $retire[] = $symbol;
				continue;
			}
			if ($symbol->text_startup === null) continue;
			$body = $this->text_startups[$symbol->name] ??= $symbol->startup_body();
			$this->collect_shared($body);
		}
		$this->retired_globals = array_reverse($retire);
	}

	/** Intern physical arguments before their parents in every consuming unit. */
	private function descriptor(lowered_descriptor $binding): void
	{
		$name = $binding->name;
		$slot = $binding->slot;
		if (isset($this->descriptors[$name])) return;
		switch ($binding->role) {
			case descriptor_role::member:
				$this->descriptors[$name] = $binding->member;
				return;
			case descriptor_role::parameter:
			case descriptor_role::initialize:
			case descriptor_role::buffer:
			case descriptor_role::forward_buffer:
				return;
			case descriptor_role::key_equal:
			case descriptor_role::key_hash:
			case descriptor_role::presence:
				$this->descriptors[$name] = true;
				return;
			case descriptor_role::equality:
				$this->descriptors[$name] = $slot === 'text' ? true : new lowered_equality($slot);
				return;
			case descriptor_role::policy:
				$this->descriptors[$name] = $binding->table ?? new table_provider($slot);
				return;
			case descriptor_role::required:
				$this->descriptor(new lowered_descriptor(descriptor_role::element, $slot));
				$this->descriptors[$name] = true;
				return;
			case descriptor_role::element:
				$layout = new lowered_element_layout($slot);
				if ($layout->needs_copy_provider()) $this->storage_descriptor($layout->copy);
				$this->descriptors[$name] = $layout;
				return;
			case descriptor_role::inline_codec:
			case descriptor_role::storage:
				$this->storage_descriptor($name);
				return;
		}
	}

	/** Reference backends publish native wrappers and their child copy entries in dependency order. */
	private function storage_descriptor(string $kind): void
	{
		if (isset($this->descriptors[$kind])) return;
		if ($width = lowered_slot_layout::COPY_WIDTHS[$kind] ?? null) {
			$this->descriptors[$kind] = new lowered_slot_layout(new physical_geometry($width, $width));
			return;
		}
		$layout = compact_buffer::nested_owner($kind) !== null ? generic_collection_layout::compact : generic_collection_layout::tryFrom($kind);
		if (!$layout && $kind !== 'string' && $kind !== 'word') $this->storage_descriptor('word');
		foreach ($layout?->children() ?? [] as $child) $this->storage_descriptor($child);
		$this->descriptors[$kind] = $layout ?? true;
	}

	/** Only a small projected insertion with a compact non-inline buffer qualifies. */
	private function inline_hint(scalar_function $fn): bool
	{
		$plan = $fn->signature->shared;
		// Expose checked compact append to LLVM's existing inline cost model.
		return $plan?->record && !$plan->edges
			&& array_keys($plan->uses) === ['insert']
			&& $plan->visibility_cost(true) <= generic_visibility::FIELD_COST
			&& array_any($fn->instructions, static fn($step): bool => $step instanceof collection_leaf
				&& $step->op === 'append' && $step->buffer !== null
				&& !$step->receiver->wide_header && $step->receiver->inline_slots === 0);
	}

	/** Include nested worker and closure calls in the consuming source. */
	public function collect_shared(scalar_function $body): void
	{
		$this->validate_plan($body);
		$body->bind_fallthrough();
		$body->plan_frame();
		if ($this->inline_hint($body)) $this->inline_hints[$body->signature->link_identity()] = true;
		$this->requirements->body($body);
		$this->elements->body($body);
		$this->collect_plan($body);
	}

	/** Reject unfinished definitions and stale contracts before any unit consumes their dependencies. */
	public function validate_plan(Physical_Plan $body, ?scalar_signature $contract = null): void
	{
		if ($contract !== null && $contract !== $body->signature) throw new \LogicException('Mismatched physical signature');
		if (!isset($body->return_kind)) throw new \LogicException('Unfinished physical body');
		foreach ($body->signatures as $entry) $entry->validate_transport();
		$parameters = $body->signature->shared ? $body->signature->projections : $body->lexical_projections;
		foreach ($body->shared_calls as $call) {
			if ($call->shared === null || count($call->bindings) !== count($call->projections)) {
				throw new \LogicException('Incomplete physical descriptor bindings');
			}
			$call->validate_transport();
			$this->requirements->shared_call($call, $parameters);
			if (array_keys($call->specializations) !== array_keys($call->shared->specializations))
				throw new \LogicException('Mismatched specialized target order');
			foreach ($call->specializations as $key => $place) {
				$requirement = $call->shared->specializations[$key];
				if ($place->type === 'callback' && $body->signature->shared) {
					foreach (array_values($body->signature->shared->specializations) as $index => $source) {
						if ($place->name === "adapter$index" && $source->name === $requirement->name
							&& $source->inputs === $requirement->inputs && $source->transport === $requirement->transport
							&& $source->strings === $requirement->strings) {
							$call->validate_target($key, $source->key());
							continue 2;
						}
					}
					throw new \LogicException('Unbound forwarded adapter');
				}
				$entry = $body->signatures[$place->name] ?? null;
				if ($place->type !== 'function' || !$entry || $entry->shared || $entry->void || $entry->async)
					throw new \LogicException('Unbound specialized definition');
				$call->validate_target($key, $entry->name);
				if ($requirement->transport === adapter_transport::element) {
					$width = $call->adapter_widths[$key] ?? null;
					if ($entry->inputs !== ['value'] || $entry->output !== ($width ? 'i64' : 'string')
						|| $entry->address_inputs !== [$width === null] || ($width && !in_array($width->bits, [8, 16, 32, 64], true)))
						throw new \LogicException('Mismatched specialized element transport');
					continue;
				}
				if ($entry->output !== 'i64' || $entry->inputs !== $requirement->inputs)
					throw new \LogicException('Mismatched specialized call transport');
				foreach ($requirement->inputs as $slot => $mode) {
					$address = $mode !== 'value' || isset($requirement->strings[$slot]);
					if ($entry->address_inputs[$slot] !== $address) throw new \LogicException('Mismatched adapter input');
				}
			}
		}
	}

	/** Consume descriptor dependencies through the same view for every body form. */
	private function collect_plan(Physical_Plan $body): void
	{
		$parameters = $body->shared_calls ? ($body->signature->shared ? $body->signature->projections : $body->lexical_projections) : [];
		$layouts_interned = false;
		foreach ($body->shared_calls as $call) {
			if ($this->visibility?->inline_call($call->forwarded ? $body->signature->shared : null, $call->shared)) {
				$this->inline_calls[spl_object_id($body)][spl_object_id($call)] = true;
			}
			$demands = array_values($call->projections);
			foreach ($call->bindings as $position => $binding) {
				$demand = $demands[$position];
				if (!$binding || $binding->role === descriptor_role::parameter) {
					$this->elements->argument($call, $position, $demand, $binding, $binding ? $parameters[$binding->name] : null, null);
					continue;
				}
				if (!$layouts_interned) {
					$this->provider_layouts += $body->layouts;
					$layouts_interned = true;
				}
				$this->elements->bind($binding->slot, $body->layouts);
				$this->descriptor($binding);
				$layout = $this->descriptors[$binding->name] ?? null;
				$this->elements->argument($call, $position, $demand, $binding, null, $layout instanceof lowered_slot_layout ? $layout : null);
			}
			$this->shared_imports[$call->shared->link_name] = [$call->projections, count($call->inputs)];
		}
		foreach ($body->closures as $closure) $this->collect_shared($closure);
	}
}

/**
 * Layouts required to publish this concrete record, nested definitions first.
 * Stage 3: publish nested definitions before each applied or concrete record layout.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS)]
#[MigrationPending('M02')]
final readonly class structured_record_symbol
{
	/** @param array<string,lowered_layout> $layouts */
	public function __construct(public lowered_layout $layout, public array $layouts)
	{
	}

	public function dump(): string
	{
		return "record {$this->layout->name} { " . implode(', ', array_keys($this->layout->fields)) . " }\n";
	}
}

/**
 * The symbol's immutable contract is also the contract referenced by direct calls.
 * Stage 3: share the published call contract with each definition and leave abstract symbols bodyless.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES)]
#[MigrationPending('M05')]
final class structured_function_symbol
{
	public scalar_function $body;

	public function __construct(public readonly scalar_signature $contract, public readonly bool $abstract = false)
	{
	}
}

/**
 * A fresh local with a proven reservation. No selected address escapes the loop.
 * Stage 3: keep the reservation proof local to the loop and prevent element addresses from escaping.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::CONSTRUCTION)]
#[MigrationPending('M12')]
final class append_window implements lowered_operation
{
	public function __construct(public private(set) scalar_place $owner, public private(set) scalar_place $index,
		public private(set) bool $publish = false)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}

	/** @param object[] $prefix */
	public static function prove(structured_for $loop, array $prefix, ?scalar_place $scratch): ?self
	{
		if ($loop->initial !== 0 || !$scratch || $loop->limit === $loop->index) return null;
		$leaf = null;
		$stored = false;
		$bounds = [];
		foreach ($loop->body as $s) {
			if ($s instanceof lowered_region || $s instanceof lowered_scope) continue;
			if ($leaf) return null;
			if ($s instanceof scalar_load && $s->place === $loop->index) continue;
			if ($s instanceof scalar_instruction && $s->op === scalar_opcode::bit_and) {
				$mask = $s->arguments[1];
				if (is_int($mask) && $mask >= 0) $bounds[$s->result] = $mask;
				continue;
			}
			if ($s instanceof scalar_instruction && $s->op === scalar_opcode::checked_integer) {
				$value = $s->arguments[0];
				[, $max] = Lowered_Declarations::integer_bounds(($s->width->signed ? 'i' : 'u') . $s->width->bits);
				if (!isset($bounds[$value]) || $bounds[$value] > $max) return null;
				continue;
			}
			if ($s instanceof scalar_store && $s->place === $scratch && !$stored) {
				$stored = true;
				continue;
			}
			if (!$s instanceof collection_leaf || $s->op !== 'append' || !$stored || $s->input !== $scratch) return null;
			$leaf = $s;
		}
		if (!$leaf) return null;
		$b = $leaf->receiver;
		if (!$b->inline_slots || !$b->buffer || $b->global || $b->aggregate
			|| $scratch->type !== compact_buffer::child($b->buffer) || !compact_buffer::trivial($scratch->type)) return null;

		// Walk only the straight-line suffix back to construction. A successful grow_to(limit+k)
		// covers every positive trip. An overflowing positive sum cannot pass the capacity check.
		$need = $loop->limit;
		$covered = is_int($need) && $need <= $b->inline_slots;
		$reserved = null;
		$offset = false;
		for ($i = count($prefix) - 1; $i >= 0; --$i) {
			$s = $prefix[$i];
			if ($s instanceof lowered_sequence_op && $s->action === sequence_action::initialize && $s->container === $b) {
				if (!$covered) return null;
				$leaf->bind_window($loop->index);
				return new self($b, $loop->index);
			}
			if ($s instanceof lowered_cleanup_local || $s instanceof lowered_region) continue;
			if ($s instanceof collection_leaf && $s->receiver === $b) {
				if ($s->op === 'buffer_capacity') continue;
				if ($s->op !== 'reserve' || $reserved !== null) return null;
				$reserved = $s->index;
				if (is_int($need) && is_int($reserved) && $reserved >= $need) $covered = true;
				continue;
			}
			if ($s instanceof scalar_load) {
				if ($s->result === $reserved && $s->place === $need) $covered = true;
				continue;
			}
			if ($s instanceof scalar_instruction && $s->op === scalar_opcode::add && !$offset && $s->result === $reserved
				&& is_int($s->arguments[1]) && $s->arguments[1] >= 0) {
				$offset = true;
				$reserved = $s->arguments[0];
				continue;
			}
			return null;
		}
		return null;
	}
}

/**
 * Count up by one while the current index is less than the current bound, all in signed i64.
 * Stage 3: preserve lexical destinations and branch order for direct and projected values.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::CONTROL_FLOW)]
#[MigrationPending('M10')]
final class structured_for
{
	/** @var list<object> */
	public array $body = [];
	public bool $needs_update_label = false;

	/** @var object[] Initial value and bound reads, followed by the resolved test and body label. */
	public private(set) array $header /** list<object> */ = [];
	/** @var object[] Continue target, increment and back edge, followed by the exit label. */
	public private(set) array $latch /** list<object> */ = [];
	public private(set) lowered_label $update;
	public private(set) scalar_place $index;
	public private(set) int|scalar_place $initial /** int64|scalar_place */;
	public private(set) int|scalar_place $limit /** int64|scalar_place */;

	/** Construct the loop edges with the original index, bound and continue depth. */
	public function __construct(lowered_label $update, scalar_place $index,
		int|scalar_place $initial /** int64|scalar_place */, int|scalar_place $limit /** int64|scalar_place */)
	{
		$this->update = $update;
		$this->index = $index;
		$this->initial = $initial;
		$this->limit = $limit;
		$id = $this->update->name;
		$depth = $this->update->depth;
		$test = new lowered_label($id . '.test', $depth);
		$body = new lowered_label($id . '.body', $depth);
		$end = new lowered_label($id . '.end', $depth);
		if ($initial instanceof scalar_place) {
			$this->header[] = new scalar_load($id . '.init', $initial);
			$initial = $id . '.init';
		}
		$this->header[] = new scalar_store($this->index, $initial);
		$this->header[] = $test;
		$this->header[] = new scalar_load($id . '.i', $this->index);
		if ($limit instanceof scalar_place) {
			$this->header[] = new scalar_load($id . '.limit', $limit);
			$limit = $id . '.limit';
		}
		$this->header[] = new lowered_branch('slt', $id . '.i', $limit, $body, $end);
		$this->header[] = $body;
		$this->latch[] = $this->update;
		$this->latch[] = new scalar_load($id . '.old', $this->index);
		$this->latch[] = new scalar_instruction(scalar_opcode::add, $id . '.next', [$id . '.old', 1], null);
		$this->latch[] = new scalar_store($this->index, $id . '.next');
		$this->latch[] = new lowered_jump($test);
		$this->latch[] = $end;
	}
}

/**
 * Evaluate the right region only on the edge selected by the left predicate.
 * Stage 3: evaluate the right region only on the prepared short-circuit edge for either operand form.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::CONTROL_FLOW)]
#[MigrationPending('M06')]
final readonly class structured_logical
{
	/** @param object[] $left @param object[] $right */
	public function __construct(public bool $and, public array $left, public array $right,
		public lowered_label $rhs, public lowered_label $yes, public lowered_label $no)
	{
	}
}

/**
 * Conditional execution of an owned body after the two operands have been evaluated.
 * Stage 3: preserve lexical destinations and branch order for direct and projected values.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::CONTROL_FLOW)]
#[MigrationPending('M10')]
final readonly class structured_if
{
	/** @param object[] $body */
	public function __construct(public lowered_branch|structured_logical $test, public array $body)
	{
	}
}

/**
 * Continue the selected loop and leave lexical regions in innermost-first order.
 * Stage 3: unwind intervening regions in order before resuming the selected loop.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::CLEANUP)]
#[MigrationPending('M10')]
final readonly class structured_continue
{
	/** @param lowered_region[] $leaves */
	public function __construct(public lowered_label $update, public bool $nearest, public array $leaves)
	{
	}
}

/**
 * Ordered parts of a control construct whose effects require explicit branches.
 * Stage 3: preserve lexical destinations and branch order for direct and projected values.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::CONTROL_FLOW)]
#[MigrationPending('M10')]
final readonly class structured_region
{
	/** @param object[] $steps */
	public function __construct(public string $role, public array $steps)
	{
	}
}

/**
 * Build typed loop nodes directly from settled clauses and the prepared transfer target.
 * Stage 3: preserve lexical destinations and branch order for direct and projected values.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::CONTROL_FLOW)]
#[MigrationPending('M10')]
trait Structured_Lowering
{
	/** @var array<int,structured_for> */
	private array $active_loops = [];
	/** @var list<lowered_region> */
	private array $regions = [];

	private function header_value(ast_expression $e): int|scalar_place
	{
		if (!$e->type_def()->signed_word_scalar()) Scalar_Lowering::unsupported($e);
		if ($e instanceof ast_integer_expression) return $e->integer();
		if ($e::class === ast_name_expression::class) return $this->reference($e);
		Scalar_Lowering::unsupported($e);
	}

	/** The bounded prototype admits a declared induction slot, strict upper bound and unit increment. */
	private function counted_loop(ast_for_statement $s): bool
	{
		if (count($s->initializers) !== 1 || count($s->conditions) !== 1 || count($s->updates) !== 1) return false;
		[$init] = $s->initializers;
		[$test] = $s->conditions;
		[$advance] = $s->updates;
		if ($init::class !== ast_local_declaration::class || !$init->type_def()->signed_word_scalar()
			|| $init->initialization() !== value_conversion::identity || !$test instanceof ast_binary_expression
			|| $test->operator !== binary_operator::less || !$test->left instanceof ast_name_expression || $test->left->local_binding() !== $init
			|| $advance::class !== ast_update_statement::class || $advance->operator !== update_operator::increment
			|| $advance->local_def() !== $init || !$this->simple_header($init->initializer) || !$this->simple_header($test->right)) return false;
		$this->begin_flow();
		$this->function->structured_control = true;
		$initial = $this->header_value($init->initializer);
		$aliases = $this->aliases;
		unset($this->aliases[$init->declaration_key()]);
		$index = $this->locals[spl_object_id($init)] = $this->function->place();
		$loop = new structured_for($this->label('advance'), $index, $initial, $this->header_value($test->right));
		$id = spl_object_id($s);
		$this->active_loops[$id] = $loop;
		$this->continues[$id] = $loop->update;
		$first = count($this->function->places);
		$loop->body = $this->structured_body($s->body);
		$window = append_window::prove($loop, $this->function->instructions, $this->function->places[$first] ?? null);
		if ($window) $this->function->instructions[] = $window;
		$this->function->instructions[] = $loop;
		if ($window) $this->function->instructions[] = new append_window($window->owner, $index, true);
		if (isset($this->breaks[$id])) $this->function->instructions[] = $this->breaks[$id];
		unset($this->breaks[$id], $this->active_loops[$id], $this->continues[$id]);
		$this->aliases = $aliases;
		return true;
	}

	private function simple_header(ast_expression $e): bool
	{
		return $e->type_def()->signed_word_scalar() && ($e instanceof ast_integer_expression || ($e::class === ast_name_expression::class && ($e->local_binding() !== null || $e->declaration() instanceof ast_global_declaration)));
	}

	/** Preserve an ordered control region through emission, including tests with effects. */
	private function part(string $role, \Closure $lower): void
	{
		$this->function->structured_control = true;
		$steps = $this->capture_steps($lower);
		$this->function->instructions[] = new structured_region($role, $steps);
	}

	/** Capture a lexical body independently of its parent's instruction buffer. @return object[] */
	private function structured_body(ast_block $block): array
	{
		return $this->capture_steps(fn() => $this->scoped(fn() => $this->block_statements($block)));
	}

	/** @return object[] Instructions emitted by this region alone. */
	private function capture_steps(\Closure $lower): array /** list<object> */
	{
		$parent = $this->function->instructions;
		$this->function->instructions = [];
		try {
			$lower();
			return $this->function->instructions;
		} finally {
			$this->function->instructions = $parent;
		}
	}

	/** Build the existing checked control edges within each operand, retaining lazy grouping for emission. @return object[] */
	private function predicate_steps(ast_expression $e, lowered_label $yes, lowered_label $no): array
	{
		if ($e instanceof ast_binary_expression && in_array($e->operator, [binary_operator::logical_and, binary_operator::logical_or], true)) {
			[$rhs, $left_yes, $left_no] = $this->lazy_edges($e->operator, $yes, $no);
			return [new structured_logical($left_yes === $rhs, $this->predicate_steps($e->left, $left_yes, $left_no),
				$this->predicate_steps($e->right, $yes, $no), $rhs, $yes, $no)];
		}
		return $this->capture_steps(fn() => $this->condition($e, $yes, $no));
	}

	/** Preserve a one-arm conditional when the comparison or lazy predicate has an explicit spelling. */
	private function structured_if(ast_if_statement $s): bool
	{
		$arm = $s->arms[0];
		$e = $arm->condition;
		if (count($s->arms) !== 1 || !$e instanceof ast_binary_expression) return false;
		if (in_array($e->operator, [binary_operator::logical_and, binary_operator::logical_or], true)) {
			$this->begin_flow();
			$this->function->structured_control = true;
			[$test] = $this->predicate_steps($e, $this->label('then'), $this->label('join'));
			$body = $this->structured_body($arm->body);
			$this->function->instructions[] = new structured_if($test, $body);
			return true;
		}
		if (($op = self::predicate($e->operator)) === null
			|| !$e->left->type_def()->signed_word_scalar() || !$e->right->type_def()->signed_word_scalar()) return false;
		$this->begin_flow();
		$this->function->structured_control = true;
		$branch = new lowered_branch($op, $this->value($e->left), $this->value($e->right), $this->label('then'), $this->label('join'));
		$body = $this->structured_body($arm->body);
		$this->function->instructions[] = new structured_if($branch, $body);
		return true;
	}

	/** Resolve the target and publish exactly which lexical regions the transfer leaves. */
	private function structured_transfer(ast_continue_statement $s): void
	{
		$id = spl_object_id($s->target);
		$loop = $this->active_loops[$id] ?? Scalar_Lowering::unsupported($s);
		if ($this->finalizers && $loop->update->depth < end($this->finalizers)->entry->depth) {
			$loop->needs_update_label = true;
			$this->route_transfer($loop->update);
			return;
		}
		$nearest = $id === array_key_last($this->continues);
		if (!$nearest) $loop->needs_update_label = true;
		$leaves = array_reverse(array_slice($this->regions, $loop->update->depth));
		$this->function->instructions[] = new structured_continue($loop->update, $nearest, $leaves);
	}
}
