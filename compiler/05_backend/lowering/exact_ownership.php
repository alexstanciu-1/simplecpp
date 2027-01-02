<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Static release evidence for one exact slot. The factory guard owns rollback until
 * the completed payload moves to a slot with an ordinary destruction obligation.
 * Stage 3: keep exact ownership proofs local to each concrete or shared body.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M08')]
final class exact_owner
{
	public function __construct(public private(set) lowered_layout $layout, public private(set) ?string $drop,
		public private(set) bool $direct, public private(set) bool $rollback = false)
	{
	}
}

/**
 * Certify whole connected sets of private slots before cleanup edges are published.
 * Reject a set if an owner can enter or leave through a boundary without its evidence.
 * All aliases of a surviving set use the same physical layout on either backend.
 * Stage 3: keep exact ownership proofs local to each concrete or shared body.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M08')]
final class Exact_Ownership
{
	/** PROPERTIES */
	/** @var array<string,scalar_place> */
	private array $slots = [];
	/** @var array<string,string[]> */
	private array $edges = [];
	/** @var array<string,string> */
	private array $allocations = [];
	/** @var array<string,true> */
	private array $blocked = [];
	/** @var array<string,true> */
	private array $factory = [];
	/** @var array<string,true> */
	private array $initialized = [];
	/** @var lowered_owner_write[] Non-owning references to guarded allocations still current across nested scans. */
	private array $guarded_allocations /** array<string,lowered_owner_write> */ = [];

	/** CONSTRUCTOR */
	private function __construct(private scalar_function $function, private bool $private_unique)
	{
		foreach ($function->places as $place) {
			if (!$place->global && !$place->aggregate && builtin_drop::tryFrom($place->type)?->is_owner()) {
				$this->slots[$place->name] = $place;
			}
		}
	}

	/** METHODS */
	private function boundary(int|string|scalar_place|null $operand): void
	{
		if ($operand instanceof scalar_place) $operand = $operand->name;
		if (is_string($operand) && isset($this->slots[$operand])) $this->blocked[$operand] = true;
	}

	/** All alias-producing writes join the same ownership group, including weak handles. */
	private function write(lowered_owner_write $op): void
	{
		$id = $op->slot->name;
		// A nested replacement invalidates the enclosing guard even if it constructs the same type.
		unset($this->guarded_allocations[$id]);
		if (isset($this->factory[$id]) || ($this->slots[$id] ?? null) !== $op->slot) {
			$this->boundary($op->source);
			$this->boundary($id);
			return;
		}
		// Only moves may connect two direct payload slots. An erased or
		// converted source disqualifies both ends of a transfer.
		if ($op->slot->type === 'unique' && !in_array($op->op, [owner_opcode::empty, owner_opcode::allocate, owner_opcode::take], true)
			|| $op->source && ($op->source->type === 'unique') !== ($op->slot->type === 'unique')) {
			$this->boundary($op->source);
			$this->boundary($id);
			return;
		}
		if ($op->initialize) $this->initialized[$id] = true;
		if ($op->source) {
			$other = $op->source->name;
			if (($this->slots[$other] ?? null) !== $op->source) {
				$this->boundary($other);
				$this->blocked[$id] = true;
				return;
			}
			$this->edges[$id][] = $other;
			$this->edges[$other][] = $id;
		}
		if ($op->op !== owner_opcode::allocate) return;
		$name = $op->default_layout?->name ?? $op->initial_value?->type;
		$type = $op->allocated_type;
		if (!$type || ($this->function->type_sets[$type] ?? null) !== [$type] || !isset($this->function->layouts[$name])
			|| ($this->allocations[$id] ?? $name) !== $name) {
			$this->blocked[$id] = true;
			return;
		}
		$this->allocations[$id] = $name;
	}

	/** Unknown operations are deliberately outside the closed proof.
	 * @param list<object> $steps */
	private function scan(array $steps): bool
	{
		$guarded /** array<uint32,array<string,lowered_owner_write>> */ = [];
		$depth = 0;
		foreach ($steps as $i => $step) {
			if ($step instanceof lowered_region) ++$depth;
			elseif ($step === lowered_scope::leave) {
				unset($guarded[$depth]);
				--$depth;
			} elseif ($step instanceof lowered_owner_write) {
				$this->write($step);
			} elseif ($step instanceof lowered_owner_require) {
				if ($step->callable) $this->boundary($step->owner);
			} elseif ($step instanceof lowered_owner_constructed) {
				$next = $steps[$i + 1] ?? null;
				$id = $step->owner->name;
				$allocation = $guarded[$depth][$id] ?? null;
				// Rollback is valid only for the guarded factory slot. Completion must move
				// the payload immediately to a distinct slot with ordinary destruction.
				if (($allocation === null) || (($this->guarded_allocations[$id] ?? null) !== $allocation)
					|| ($allocation->allocated_type !== $step->allocated_type) || isset($this->factory[$id]) || isset($this->edges[$id])
					|| !$next instanceof lowered_owner_write || $next->op !== owner_opcode::take
					|| $next->source !== $step->owner || $next->slot === $step->owner) return false;
				$this->factory[$id] = true;
			} elseif ($step instanceof lowered_cleanup_local) {
				$allocation = $steps[$i - 1] ?? null;
				if (!$step->destructor instanceof builtin_drop || !$step->destructor->is_owner()
					|| $step->destructor->value !== $step->receiver->type) $this->boundary($step->receiver);
				elseif ($allocation instanceof lowered_owner_write && $allocation->op === owner_opcode::allocate
					&& $allocation->initialize && $allocation->slot === $step->receiver && !$step->present
					&& $allocation->allocated_type !== null) {
					$guarded[$depth][$step->name] = $allocation;
					$this->guarded_allocations[$step->name] = $allocation;
				}
			} elseif ($step instanceof scalar_instruction) {
				if ($step->op === scalar_opcode::owner_present) continue;
				$this->boundary($step->result);
				$this->boundary($step->indirect);
				foreach ($step->arguments as $arg) $this->boundary($arg);
			} elseif ($step instanceof lowered_protection && $this->private_unique && $step->pending->type === 'pending') {
				// This marker routes a failure word only. Scan the operations inside the region as usual.
				continue;
			} elseif ($this->private_unique && ($step instanceof lowered_record_begin || $step instanceof lowered_member_init)) {
				$this->boundary($step->slot);
			} elseif ($this->private_unique && $step instanceof lowered_sequence_assignment) {
				$this->boundary($step->destination);
				$this->boundary($step->source);
			} elseif ($step instanceof lowered_cursor_open && ($step->contract->owned_word_capture || $step->contract->packed_typed_capture)) {
				// The frame only owns controlled handles. Other local groups remain private.
				$this->boundary($step->capture);
				foreach ($step->arguments as $capture) $this->boundary($capture);
			} elseif ($step instanceof lowered_cursor_move) {
				// Owner storage inside the frame is already outside the local proof.
				continue;
			} elseif ($step instanceof lowered_root_throw) {
				$this->boundary($step->owner);
			} elseif ($step instanceof lowered_exit) $this->boundary($step->value);
			elseif ($step instanceof structured_region) {
				if (!$this->scan($step->steps)) return false;
			} elseif ($step instanceof structured_for) {
				if (!$this->scan($step->body)) return false;
			} elseif ($step instanceof structured_if) {
				if (!$this->scan([$step->test]) || !$this->scan($step->body)) return false;
			} elseif ($step instanceof structured_logical) {
				if (!$this->scan($step->left) || !$this->scan($step->right)) return false;
			} elseif ($step instanceof scalar_load || $step instanceof scalar_store) {
				$this->boundary($step->place);
				// An address passed through a reference join uses the public handle representation.
				if ($step instanceof scalar_store && str_starts_with($step->place->type, 'ref_')) $this->boundary($step->value);
			} elseif (!$step instanceof lowered_projection
				&& !$step instanceof lowered_label && !$step instanceof lowered_jump && !$step instanceof lowered_branch
				&& !$step instanceof lowered_literal_comparison && !$step instanceof lowered_output
				&& !$step instanceof lowered_string_init && !$step instanceof lowered_string_transfer
				&& !$step instanceof lowered_string_result && !$step instanceof lowered_string_echo
				&& !$step instanceof lowered_string_format && !$step instanceof integer_quotient) return false;
		}
		return true;
	}

	/** Publish only after every alias is accounted for and the payload layout agrees. */
	private function certify(string $start, string $type): void
	{
		$pending = [$start];
		$closed = [];
		while ($pending) {
			$id = array_pop($pending);
			if (isset($closed[$id])) continue;
			if (isset($this->blocked[$id]) || !isset($this->initialized[$id]) || ($this->allocations[$id] ?? $type) !== $type) return;
			$closed[$id] = true;
			foreach ($this->edges[$id] ?? [] as $next) $pending[] = $next;
		}
		$layout = $this->function->layouts[$type];
		$completed = array_intersect_key($closed, $this->factory);
		$drop = isset($this->function->owned_layouts[$type]) ? 'destroy_' . $type : null;
		$direct = $this->slots[$start]->type === 'unique';
		$ordinary = new exact_owner($layout, $completed ? 'destroy_completed_' . $type : $drop, $direct);
		$rollback = $completed ? new exact_owner($layout, 'destroy_fields_' . $type, $direct, rollback: true) : null;
		foreach ($closed as $id => $_) {
			$this->slots[$id]->bind_exact_owner(isset($completed[$id]) ? $rollback : $ordinary);
		}
	}

	/** STATIC METHODS */
	/**
	 * Restrict this proof to closed local lifetimes without suspension or erased transport.
	 * Stage 3: qualify direct and projected owner transfers before cleanup planning.
	 */
	#[Migrated('M08')]
	#[Action('exact_ownership')]
	#[Consumes(Contract::PHYSICAL_PLAN)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	public static function settle(scalar_function $body, bool $private_unique = false): void
	{
		if (!$body->type_sets || $body->signature->async || $body->signature->shared) return;
		$proof = new self($body, $private_unique);
		if (!$proof->slots || !$proof->scan($body->instructions)) return;
		$proof->boundary($body->return_value ?? null);
		foreach ($proof->allocations as $id => $type) {
			if (!$proof->slots[$id]->exact_owner) $proof->certify($id, $type);
		}
	}
}
