<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * A native unwind edge captures its exception and enters this lowered destination.
 * Stage 3: route direct and projected failures through the same active handlers.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXCEPTIONS)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::CLEANUP)]
#[MigrationPending('M11')]
final readonly class lowered_protection implements lowered_operation
{
	public function __construct(public scalar_place $pending, public lowered_label $handler, public bool $enter)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Destinations crossing a single finally region. The caller resumes them after the finalizer.
 * Stage 3: route direct and projected failures through the same active handlers.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXCEPTIONS)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::CLEANUP)]
#[MigrationPending('M11')]
final class finalizer_exits
{
	/** PROPERTIES */
	/** @var array<int,lowered_label> */
	public private(set) array $jumps = [];
	public private(set) ?scalar_return $return_kind = null;
	/** @var list<scalar_place> One live flag per authored destructor on a pending record. */
	public private(set) array $pending_drops = [];

	public private(set) lowered_label $entry;
	public private(set) scalar_place $reason;
	public private(set) ?scalar_place $saved;

	/** CONSTRUCTOR */
	public function __construct(lowered_label $entry, scalar_place $reason, ?scalar_place $saved)
	{
		$this->entry = $entry;
		$this->reason = $reason;
		$this->saved = $saved;
	}

	/** METHODS */
	/** A jump crossing this finalizer resumes at the same target on every incoming edge. */
	public function jump_reason(lowered_label $target): int /** uint32 */
	{
		$key = array_search($target, $this->jumps, true);
		if ($key !== false) return $key;
		$key = 3 + count($this->jumps);
		$this->jumps[$key] = $target;
		return $key;
	}

	/** A checked exit has already passed its check before the finalizer starts. */
	public function save_return(scalar_return $kind): void
	{
		$this->return_kind = $kind === scalar_return::checked ? scalar_return::proven : $kind;
	}

	public function guard(scalar_place $live): void
	{
		$this->pending_drops[] = $live;
	}
}

/**
 * Route exceptional and ordinary exits through active handlers and finalizers.
 * Stage 3: route direct and projected failures through the same active handlers.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXCEPTIONS)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::CLEANUP)]
#[MigrationPending('M11')]
trait Lowered_Handlers
{
	/** @var list<finalizer_exits> */
	private array $finalizers = [];
	/** @var list<scalar_place> Original exception of each lexically enclosing catch. */
	private array $caught = [];

	private function protected_body(scalar_place $pending, lowered_label $handler, \Closure $body): void
	{
		$this->function->instructions[] = new lowered_protection($pending, $handler, true);
		$this->scoped($body);
		$this->function->instructions[] = new lowered_protection($pending, $handler, false);
	}

	/** Run pending finalizers before transferring to the resolved label. */
	private function route_transfer(lowered_label $target): void
	{
		$frame = end($this->finalizers);
		if (!$frame || $target->depth >= $frame->entry->depth) {
			$this->jump($target);
			return;
		}
		$this->function->store($frame->reason, $frame->jump_reason($target));
		$this->jump($frame->entry);
	}

	/** Reserve the slot that holds a return value across finalization. */
	private function saved_result(): scalar_place
	{
		if ($this->function->signature->shared?->record?->initializes_owner()) return $this->fresh_owner($this->binders['result'], null);
		if ($this->optional_record_result && isset($this->projected_payloads[$this->optional_record_result->name])) return $this->saved_projected_carrier($this->optional_record_result);
		if ($this->optional_record_result !== null) return $this->new_optional_record($this->optional_record_result)->storage;
		if ($this->function->signature->constructs_native_result()) return $this->guarded_native_slot($this->function->signature->output);
		if ($this->native_return_storage !== null) return $this->opaque_slot($this->native_return_storage);
		$type = $this->function->signature->output;
		if (($table = $this->function->signature->record_table) !== null) {
			$slot = $this->function->place($table->name);
			$this->function->record_tables[$table->name] = $table;
			$this->function->define(scalar_opcode::hash_init, [$slot]);
			$this->function->instructions[] = new lowered_cleanup_local($table->kind, $slot);
			++$this->next_guard;
			return $slot;
		}
		// A finalizer can replace the pending return. Keep the saved collection live until that decision.
		$vector = in_array($type, lowered_layout::VECTOR_MEMBERS, true);
		if ($vector || in_array($type, lowered_layout::HASH_MEMBERS, true)
			|| lowered_hash_storage::tryFrom($type) !== null || lowered_weak_hash::tryFrom($type) !== null) {
			$slot = $this->function->place($type);
			$this->function->define($vector ? scalar_opcode::vector_init : scalar_opcode::hash_init, [$slot]);
			return $this->guard_native_slot($slot);
		}
		if ($this->function->signature->sequence_element !== null)
			return $this->empty_sequence_slot($this->sequence_return_storage);
		if ($this->function->signature->record_result && isset($this->function->layouts[$type]))
			return $this->record_layout_slot($this->function->layouts[$type]);
		if ($this->function->signature->boxed_result()) {
			$slot = $this->empty_box(builtin_drop::from($type));
			return $slot;
		}
		if ($type === 'string') return $this->string_literal_slot('');
		if ($this->authored_inline_result($type)
			|| lowered_word_result::tryFrom($type) !== null || in_array($type, ['exception', 'nullable_string'], true)) return $this->native_value_slot($type);
		$slot = $this->function->place($type);
		if ($this->function->signature->owner_result()) {
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($type), $slot);
			++$this->next_guard;
		}
		return $slot;
	}

	/** A pending success owns its compact header until delivery or cancellation. */
	private function saved_projected_carrier(lowered_layout $layout): scalar_place
	{
		$slot = $this->new_optional_record($layout);
		$payload = $this->projected_payloads[$layout->name];
		$descriptor = $this->descriptor_for($payload);
		if ($slot->present === null) {
			// The ordinary nullable guard must test the sentinel before retiring a vector.
			$this->function->forwarded_storage[$slot->storage->name] = $descriptor;
		} else {
			// The checked carrier already guards its error. Its inactive payload is an empty owner.
			$this->function->instructions[] = new lowered_owner_construct($slot->payload, owner: $payload);
			$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($descriptor), $slot->payload);
			++$this->next_guard;
		}
		return $slot->storage;
	}

	/** Transfer the pending owner into a fresh outer frame or the caller's guarded result. */
	private function resume_projected_carrier(scalar_place $saved, scalar_place $result): void
	{
		$from = $this->optional_record_parts($saved);
		$to = $this->optional_record_parts($result);
		// The reserved absent state travels with the header. The source becomes an empty vector.
		$this->function->instructions[] = new lowered_owner_construct($to->payload, $from->payload, $this->projected_payloads[$saved->type]);
		if ($from->present === null) return;
		$this->function->define(scalar_opcode::error_assign, [$to->error, $from->error]);
		$this->function->store($to->present, $this->function->load($from->present));
		$this->function->store($from->present, 0);
	}

	/** A finalizer can suspend or replace a completed return. Native members already have slot cleanup. */
	private function guard_saved_record(finalizer_exits $frame): void
	{
		$slot = $frame->saved;
		$layout = $this->function->layouts[$slot->type] ?? null;
		if ($layout === null || $this->optional_record_result !== null) return;
		foreach ($this->completed_subobjects($slot) as [$member, $drop]) {
			$this->guard_pending_drop($frame, $member, $drop);
		}
		if (isset($this->function->destructors[$slot->type])) {
			$this->guard_pending_drop($frame, $slot, $this->function->destructors[$slot->type]);
		}
	}

	/** Arm each authored drop only after the return expression finishes. */
	private function guard_pending_drop(finalizer_exits $frame, scalar_place $slot, lowered_destructor $drop): void
	{
		$frame->guard($this->pending_drop($slot, $drop));
	}

	/** A separate live word for each guard lets cleanup consume it independently. */
	private function pending_drop(scalar_place $slot, lowered_destructor $drop): scalar_place
	{
		$live = $this->function->place();
		$this->function->store($live, 0);
		$this->function->destructors[$drop->record] = $drop;
		$this->function->instructions[] = new lowered_cleanup_local($drop, $slot, present: $live);
		++$this->next_guard;
		return $live;
	}

	/** Preserve the selected return value while crossing active handlers. */
	private function route_return(scalar_return $kind, int|string|scalar_place $value): void
	{
		$frame = end($this->finalizers);
		if (!$frame) {
			$this->function->instructions[] = new lowered_exit($this->function->signature, $kind, $value);
			return;
		}
		if ($kind === scalar_return::string) {
			$binding = Physical_Resolver::resolve(physical_operation::replace, physical_target::member, 'string');
			$this->function->instructions[] = new lowered_string_transfer($binding->primitive, $frame->saved, $value);
		} elseif ($kind === scalar_return::owner) {
			$operation = physical_operation::write(false, $value->type === 'unique');
			$binding = Physical_Resolver::resolve($operation, physical_target::handle, $value->type);
			$this->function->instructions[] = new lowered_owner_write($frame->saved, $binding->primitive, $value, null, false);
		}
		elseif (($kind === scalar_return::result || $kind === scalar_return::sequence_transfer)
			&& ($element = $this->function->signature->sequence_element) !== null) {
			$operation = physical_operation::write(false, $kind === scalar_return::sequence_transfer);
			$binding = Physical_Resolver::resolve($operation, physical_target::member, 'sequence');
			$this->function->instructions[] = new lowered_sequence_assignment($binding->primitive, $element, $frame->saved, $value);
			// All incoming branches now own the saved slot, regardless of how it was acquired.
			$kind = scalar_return::sequence_transfer;
		}
		elseif ($kind === scalar_return::result && (carrier_storage::reserved_layout($frame->saved->type) !== null
			|| $this->authored_inline_result($frame->saved->type)
			|| $this->authored_word_result($frame->saved->type))) {
			$this->function->define(scalar_opcode::collection_move_replace, [$frame->saved, $value]);
		}
		elseif ($kind === scalar_return::result && (lowered_hash_storage::tryFrom($frame->saved->type) !== null || lowered_weak_hash::tryFrom($frame->saved->type) !== null)) $this->function->define(scalar_opcode::collection_assign, [$frame->saved, $value]);
		elseif ($kind === scalar_return::result && $this->function->signature->record_table !== null) $this->function->define(scalar_opcode::hash_take, [$frame->saved, $value]);
		elseif ($kind === scalar_return::result && $this->function->signature->constructs_native_result()) {
			$this->function->instructions[] = new lowered_field_lifetime($frame->saved, physical_operation::commit, $value);
		}
		elseif ($kind === scalar_return::result) $this->function->define($this->function->signature->boxed_result() ? scalar_opcode::box_assign : scalar_opcode::error_assign, [$frame->saved, $value]);
		elseif ($kind !== scalar_return::absent) {
			if ($kind === scalar_return::checked) $value = $this->function->define(scalar_opcode::exit_check, [$value]);
			$this->function->store($frame->saved, $value);
		}
		foreach ($frame->pending_drops as $live) $this->function->store($live, 1);
		$frame->save_return($kind);
		$this->function->store($frame->reason, 2);
		$this->jump($frame->entry);
	}

	/** Replay a saved return after the finalizer and its locals have finished. */
	private function resume_return(finalizer_exits $frame): void
	{
		if ($frame->saved?->type === 'element') {
			$outer = end($this->finalizers);
			$out = $outer ? $outer->saved : new scalar_place('out', 'element');
			$this->function->instructions[] = new lowered_owner_construct($out, $frame->saved, $this->binders['result']);
		} elseif ($this->optional_record_result !== null) $this->resume_optional_record($frame->saved);
		elseif ($this->function->signature->record_result && isset($this->function->layouts[$frame->saved->type])) {
			$outer = end($this->finalizers);
			$slot = $outer ? $outer->saved : new scalar_place('result', $frame->saved->type);
			$this->copy_record($slot, $frame->saved, physical_operation::commit, move_strings: true);
		}
		foreach ($frame->pending_drops as $live) $this->function->store($live, 0);
		$this->route_return($frame->return_kind, match ($frame->return_kind) {
			scalar_return::absent => 0,
			scalar_return::owner, scalar_return::string, scalar_return::result, scalar_return::sequence_transfer => $frame->saved,
			default => $this->function->load($frame->saved),
		});
	}

	/** Lower the catch dispatch and its enclosing cleanup boundaries. */
	private function handlers(ast_try_statement $s): void
	{
		$has_derived = array_any($s->handlers, static fn($handler) => Resolved_Value::shared_payload($handler->binding->type_def()) !== null);
		$tagged = $s->handlers && $this->requirements?->provides('authored-root-catch')
			&& (!$has_derived || $this->requirements->provides('authored-derived-exception'));
		$role = match (true) {
			$tagged && $has_derived => 'authored-derived-exception',
			$tagged => 'authored-root-catch',
			!$s->handlers && $this->requirements?->provides('protected-exits') => 'protected-exits',
			default => 'exceptions',
		};
		if ($tagged && $has_derived) $this->requirements->need('authored-root-catch');
		$this->requirements?->require_at($role, $s);
		if (!$s->handlers) {
			$this->scoped(fn() => $this->block_statements($s->body));
			return;
		}
		$pending = $this->native_value_slot('pending');
		$dispatch = $this->label('catch_dispatch');
		$done = $this->label('catch_done');
		$this->protected_body($pending, $dispatch, fn() => $this->block_statements($s->body));
		$this->jump($done);
		$this->function->instructions[] = $dispatch;
		foreach ($s->handlers as $handler) {
			$next = $this->label('next_catch');
			$this->scoped(function () use ($handler, $pending, $done, $next, $tagged) {
				$type = $handler->binding->type_def();
				if (self::error_type($type) !== 'exception') Scalar_Lowering::unsupported($handler);
				$payload = Resolved_Value::shared_payload($type);
				$slot = $this->locals[spl_object_id($handler->binding)] = $this->native_value_slot('exception');
				if (!$tagged) $args = [$pending, $this->string_literal_slot($payload?->declaration->name() ?? ''), $slot];
				elseif ($payload !== null) {
					$args = [$pending, $slot, Lowered_Declarations::symbol($payload->name)];
				} else $args = [$pending, $slot];
				$match = $this->function->define(scalar_opcode::pending_matches, $args);
				$arm = $this->label('catch_body');
				$this->function->instructions[] = new lowered_branch('ne', $match, 0, $arm, $next);
				$this->function->instructions[] = $arm;
				$this->caught[] = $pending;
				$this->scoped(fn() => $this->block_statements($handler->body));
				array_pop($this->caught);
				$this->jump($done);
			});
			$this->function->instructions[] = $next;
		}
		$this->function->define(scalar_opcode::pending_rethrow, [$pending]);
		$this->function->instructions[] = $done;
	}

	/**
	 * Construct the protected region and its catch or finally destinations.
	 * Stage 3: retain catch and finally targets across ordinary and shared unwinding.
	 */
	#[Migrated('M11')]
	#[Action('try_statement')]
	#[Consumes(Contract::SEMANTIC_CONTROL)]
	#[Produces(Contract::PHYSICAL_CONTROL)]
	private function try_statement(ast_try_statement $s): void
	{
		$this->begin_flow();
		$this->scoped(function () use ($s) {
			if ($s->finalizer === null) {
				$this->handlers($s);
				return;
			}
			$save = ($s->protected_completion & statement_completion::returns)
				&& (!$this->function->signature->void || $this->function->signature->shared?->record?->initializes_owner());
			$frame = new finalizer_exits($this->label('finally'), $this->function->place(), $save ? $this->saved_result() : null);
			if ($frame->saved !== null && ($this->function->signature->task_slot || $this->function->signature->record_result)) {
				$this->guard_saved_record($frame);
			}
			$pending = $this->native_value_slot('pending');
			$failed = $this->label('unwind_finally');
			$done = $this->label('finally_done');
			$this->finalizers[] = $frame;
			$this->protected_body($pending, $failed, fn() => $this->handlers($s));
			array_pop($this->finalizers);
			$this->function->store($frame->reason, 0);
			$this->jump($frame->entry);
			$this->function->instructions[] = $failed;
			$this->function->store($frame->reason, 1);
			$this->function->instructions[] = $frame->entry;
			$this->scoped(fn() => $this->block_statements($s->finalizer));
			$reason = $this->function->load($frame->reason);
			$routes = [1 => fn() => $this->function->define(scalar_opcode::pending_rethrow, [$pending])];
			if ($frame->return_kind !== null && ($s->completion & statement_completion::returns)) {
				$routes[2] = fn() => $this->resume_return($frame);
			}
			foreach ($frame->jumps as $i => $target) $routes[$i] = fn() => $this->route_transfer($target);
			foreach ($routes as $i => $resume) {
				$yes = $this->label('resume_exit');
				$no = $this->label('next_exit');
				$this->function->instructions[] = new lowered_branch('eq', $reason, $i, $yes, $no);
				$this->function->instructions[] = $yes;
				$this->scoped($resume);
				$this->function->instructions[] = $no;
			}
			$this->function->instructions[] = $done;
		});
	}
}
