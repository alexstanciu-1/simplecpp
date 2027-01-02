<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Read the weak control identity independent of its payload and live state.
 * Stage 3: preserve control identity when unifying direct and projected ownership.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::PROVIDERS)]
#[MigrationPending('M08')]
final class lowered_weak_control_word implements lowered_operation
{
	public function __construct(public private(set) scalar_place $slot, public private(set) scalar_place $result)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Route weak-key source operations through the installed authored policy.
 * Stage 3: preserve control identity when unifying direct and projected ownership.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::PROVIDERS)]
#[MigrationPending('M08')]
trait Lowered_Weak_Identity
{
	/** METHODS */
	/** Only a published instance method carries a prepared receiver in parameter zero. */
	private static function weak_lookup(ast_call_expression $site): ?weak_identity_provider
	{
		$method = $site->runtime_binding();
		if (!$method?->receiver_method || $method->name() !== 'get') return null;
		$map = $method->parameters[0];
		return $map instanceof weak_identity_provider ? $map : null;
	}

	/** A private immutable snapshot uses ordinary owned-layout initialization and cleanup.
	 * The table transports only the handle. Reads copy out before releasing that handle. */
	private function weak_payload_layout(weak_identity_provider $type): lowered_layout
	{
		$kind = $type->value_binding() === weak_value_binding::text ? 'string'
			: $this->declarations->layout($type->iteration_value_type(), $this->function, true)->name;
		$name = 'weak_payload_' . $kind;
		$layout = $this->function->layouts[$name] ??= new lowered_layout($name, ['value' => $kind], owned_member: true);
		$this->register_owned_layout($layout);
		return $layout;
	}

	/** Snapshot the argument while its source and all preceding operands are still live. */
	private function weak_snapshot(weak_identity_provider $type, ast_expression $argument, int $conversion): scalar_place
	{
		$layout = $this->weak_payload_layout($type);
		$owner = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($owner, owner_opcode::allocate, null, null, true, default_layout: $layout);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $owner);
		++$this->next_guard;
		$field = $this->function->field($this->function->require_owner($owner, $layout), 'value');
		if ($type->value_binding() === weak_value_binding::text) {
			$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $field, $this->string_operand($argument, $conversion));
		} else $this->initialize_record_value($field, $argument);
		return $owner;
	}

	private function weak_output(weak_identity_provider $type): scalar_place
	{
		return $type->value_binding() === weak_value_binding::text ? $this->string_literal_slot('')
			: $this->record_slot($type->iteration_value_type());
	}

	private function weak_copy_out(weak_identity_provider $type, scalar_place $owner, scalar_place $out): void
	{
		$field = $this->function->field($this->function->require_owner($owner, $this->weak_payload_layout($type)), 'value');
		if ($type->value_binding() === weak_value_binding::text) {
			$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $out, $field);
		} else $this->copy_record($out, $field);
	}

	private function weak_iteration_value(weak_identity_provider $type, scalar_place $value): scalar_place
	{
		if (!$type->value_binding()->wrapped()) return $value;
		$out = $this->weak_output($type);
		$this->weak_copy_out($type, $value, $out);
		return $out;
	}

	/** Pin the receiver and snapshot arguments in written order for both providers. */
	private function weak_identity_call(ast_call_expression $site, weak_identity_provider $type, ?scalar_place $destination = null): int|string|scalar_place
	{
		$owners = $type->value_binding() !== weak_value_binding::word;
		$operation = $site->runtime_binding()->name();
		$owner_get = $operation === 'get' && $owners;
		$out = $owner_get || $operation === 'put' ? null : $this->function->place();
		if ($owner_get && $type->value_binding()->wrapped()) $destination ??= $this->weak_output($type);
		$this->scoped(function () use ($site, $type, $operation, $owners, $owner_get, $destination, $out) {
			$table = $this->collection_place($site->receiver);
			$operands = [];
			foreach ($site->arguments as $written => $argument) {
				$position = $site->named->slots[$written] ?? $written;
				$conversion = $site->conversion($position + 1);
				$operands[$position] = match (true) {
					$position === 0, $type->value_binding() === weak_value_binding::owner => $this->owner_snapshot(builtin_drop::shared, $argument, $conversion),
					$type->value_binding()->wrapped() => $this->weak_snapshot($type, $argument, $conversion),
					default => $this->value($argument),
				};
			}
			$args = [$table];
			if ($operands) $args[] = $operands[0];
			$selected = $owner_get ? $this->empty_shared_slot() : null;
			if ($this->declarations->weak_identity !== []) {
				$method = match ($operation) {
					'get' => $owners ? 'get_owner' : 'get_word',
					'prune_expired' => 'prune',
					default => $operation,
				};
				if ($operation === 'put') {
					$args[] = $owners ? 0 : $operands[1];
					$args[] = $owners ? $operands[1] : $this->empty_shared_slot(guard: false);
					$args[] = (int)$owners;
				}
				$result = $this->function->define(scalar_opcode::call, $args, $this->declarations->weak_identity[$method], $selected);
			} else {
				if ($selected !== null) $args[] = $selected;
				if ($operation === 'put') $args[] = $operands[1];
				$op = match ($operation) {
					'get' => $owners ? scalar_opcode::hash_read : scalar_opcode::hash_at,
					'put' => scalar_opcode::hash_set, 'has' => scalar_opcode::hash_has,
					'remove' => scalar_opcode::hash_remove, 'prune_expired' => scalar_opcode::hash_prune,
				};
				$result = $this->function->define($op, $args);
			}
			if ($out !== null) $this->function->store($out, $result);
			if ($selected === null || $destination === null) return;
			if ($type->value_binding() === weak_value_binding::owner) {
				$this->function->instructions[] = new lowered_owner_write($destination, owner_opcode::take, $selected, null, false);
				return;
			}
			$this->short_selection($this->function->define(scalar_opcode::owner_present, [$selected]),
				fn() => $this->weak_copy_out($type, $selected, $destination),
				function () use ($type, $destination) {
					if ($type->value_binding() !== weak_value_binding::product) return;
					$product = $type->iteration_value_type();
					if (($ctor = $product->constructor()) === null) $this->initialize_fields($destination, $product, []);
					else $this->invoke_constructor($product, $destination, $this->signatures[spl_object_id($ctor)], []);
				});
		});
		if ($owner_get && $type->value_binding()->wrapped()) return $destination;
		return $out === null ? 0 : $this->function->load($out);
	}

	/** Snapshot only weak keys, then deliver the current value and an optional locked key. */
	private function authored_weak_identity_loop(ast_foreach_statement $s, weak_identity_provider $type): void
	{
		$table = $this->collection_place($s->source_value);
		$provider = $this->declarations->weak_identity;
		$owners = $type->value_binding() !== weak_value_binding::word;
		$keys = $this->empty_sequence_slot($this->declarations->weak_identity_cursor);
		$index = $this->function->place();
		$this->function->store($index, 0);
		$this->function->define(scalar_opcode::call, [$table, $keys], $provider['begin']);
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$this->scoped(function () use ($s, $type, $table, $provider, $owners, $keys, $index, $end) {
			$key = $this->empty_shared_slot();
			$value = $this->empty_shared_slot();
			$word = $this->function->place();
			$this->function->store($word, 0);
			$ready = $this->function->define(scalar_opcode::call, [$table, $keys, $index, $key, $word, $value, (int)$owners], $provider['next']);
			$body = $this->label('item');
			$miss = $this->label('miss');
			$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $miss);
			$this->function->instructions[] = $miss;
			$this->jump($end);
			$this->function->instructions[] = $body;
			if ($s->key !== null) $this->locals[spl_object_id($s->key)] = $key;
			else $this->function->instructions[] = new lowered_owner_write($key, owner_opcode::empty, null, null, false);
			$selected = $this->weak_iteration_value($type, $owners ? $value : $word);
			$this->locals[spl_object_id($s->value)] = $selected;
			$this->publish_iteration_value($s, $selected);
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}
}
