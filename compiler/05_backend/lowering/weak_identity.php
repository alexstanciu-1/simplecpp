<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Read the weak control identity independent of its payload and live state. */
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

/** Route weak-key source operations through the installed authored policy. */
trait Lowered_Weak_Identity
{
	/** METHODS */
	/** Calls, iteration and field storage must agree on the installed value transport. */
	public static function weak_identity_storage(type_definition $value): ?builtin_drop
	{
		return match (true) {
			$value->scalar_kind() === value_kind::boolean => builtin_drop::weak_identity_flags,
			Lowered_Declarations::owner_kind($value) === builtin_drop::shared => builtin_drop::weak_identity_owners,
			default => null,
		};
	}

	/** Pin the selected receiver and evaluate arguments in written order before invoking the installed helper. */
	private function weak_identity_call(ast_call_expression $site, weak_key_map_type $type, ?scalar_place $destination = null): int|string
	{
		$owners = (self::weak_identity_storage($type->iteration_value_type()) ?? Scalar_Lowering::unsupported($site)) === builtin_drop::weak_identity_owners;
		$method = match ($binding = $site->runtime_binding()->name()) {
			'get' => $owners ? 'get_owner' : 'get_flag',
			'prune_expired' => 'prune',
			default => $binding,
		};
		$helper = $this->declarations->weak_identity[$method];
		$owner_get = $method === 'get_owner';
		$out = !$owner_get && !$helper->void ? $this->function->place() : null;
		$this->scoped(function () use ($site, $owners, $helper, $owner_get, $destination, $out, $method) {
			$table = $this->collection_place($site->receiver);
			$operands = [];
			foreach ($site->arguments as $written => $argument) {
				$position = $site->named->slots[$written] ?? $written;
				$operands[$position] = $position === 0 || $owners
					? $this->owner_snapshot(builtin_drop::shared, $argument, $site->conversion($position + 1))
					: $this->value($argument);
			}
			$args = [$table];
			if ($operands) $args[] = $operands[0];
			if ($method === 'put') {
				$args[] = $owners ? 0 : $operands[1];
				$args[] = $owners ? $operands[1] : $this->empty_shared_slot(guard: false);
				$args[] = (int)$owners;
			}
			if ($owner_get) {
				$selected = $this->empty_shared_slot();
				$this->function->define(scalar_opcode::call, $args, $helper, $selected);
				if ($destination !== null) {
					$this->function->instructions[] = new lowered_owner_write($destination, owner_opcode::take, $selected, null, false);
				}
			} else {
				$result = $this->function->define(scalar_opcode::call, $args, $helper);
				if ($out !== null) $this->function->store($out, $result);
			}
		});
		return $out === null ? 0 : $this->function->load($out);
	}

	/** Snapshot only weak keys, then deliver the current value and an optional locked key. */
	private function authored_weak_identity_loop(ast_foreach_statement $s, weak_key_map_type $type): void
	{
		$table = $this->collection_place($s->source_value);
		$provider = $this->declarations->weak_identity;
		$owners = (self::weak_identity_storage($type->iteration_value_type()) ?? Scalar_Lowering::unsupported($s)) === builtin_drop::weak_identity_owners;
		$keys = $this->empty_sequence_slot($this->declarations->weak_identity_cursor);
		$index = $this->function->place();
		$this->function->store($index, 0);
		$this->function->define(scalar_opcode::call, [$table, $keys], $provider['begin']);
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$this->scoped(function () use ($s, $table, $provider, $owners, $keys, $index, $end) {
			$key = $this->empty_shared_slot();
			$value = $this->empty_shared_slot();
			$flag = $this->function->place();
			$this->function->store($flag, 0);
			$ready = $this->function->define(scalar_opcode::call, [$table, $keys, $index, $key, $flag, $value, (int)$owners], $provider['next']);
			$body = $this->label('item');
			$miss = $this->label('miss');
			$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $miss);
			$this->function->instructions[] = $miss;
			$this->jump($end);
			$this->function->instructions[] = $body;
			if ($s->key !== null) $this->locals[spl_object_id($s->key)] = $key;
			else $this->function->instructions[] = new lowered_owner_write($key, owner_opcode::empty, null, null, false);
			$selected = $owners ? $value : $flag;
			$this->locals[spl_object_id($s->value)] = $selected;
			$this->publish_iteration_value($s, $selected);
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}
}
