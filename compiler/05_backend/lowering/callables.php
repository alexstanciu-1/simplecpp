<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Map a prepared function pointer to its return and positional value or borrow contracts. */
final class Lowered_Callables
{
	/** Read input modes and the reference-result origin before releasing preparation. */
	public static function signature(callback_type_definition $type, ast_node $site): scalar_signature
	{
		$void = $type->result === type_void::instance();
		if ((!$void && $type->result !== type_int64::instance()) || $type->variadic_slot !== null) Scalar_Lowering::unsupported($site);
		$inputs = [];
		foreach ($type->inputs as $i => $input) {
			if ($input !== type_int64::instance()) Scalar_Lowering::unsupported($site);
			$inputs[] = match ($type->input_mode($i)) {
				passing_mode::value => 'value',
				passing_mode::reference => 'place',
				passing_mode::readonly_reference => 'view',
			};
		}
		return new scalar_signature('callback', $inputs, $type->reference_origin, $void);
	}
}

/** A local closure selects a body and binds its hidden operands once at creation. */
final readonly class lowered_closure
{
	/** @param list<int|string|scalar_place> $captures */
	public function __construct(public scalar_signature $entry, public scalar_signature $contract, public array $captures)
	{
	}
}

/** Publish a closure body with explicit parameters for captured values and borrowed slots. */
trait Lowered_Closures
{
	/** Snapshot value captures and select the original slot for each lexical borrow. */
	private function closure(ast_lambda_expression $e): lowered_closure
	{
		$contract = Lowered_Callables::signature($e->type_def()->signature, $e);
		$inputs = $contract->inputs;
		$captures = [];
		foreach ($e->captures as $capture) {
			if ($capture->type_def() !== type_int64::instance()) Scalar_Lowering::unsupported($capture);
			$inputs[] = $capture->by_reference ? 'place' : 'value';
			$captures[] = $capture->by_reference ? $this->reference($capture->initializer) : $this->value($capture->initializer);
		}
		$name = 'Q_lambda_' . bin2hex($this->function->signature->name) . '_' . count($this->function->closures);
		$entry = new scalar_signature($name, $inputs, $contract->return_origin, $contract->void);
		$worker = new self($this->signatures, $this->declarations);
		$this->function->closures[] = $worker->closure_body($e, $entry);
		$this->function->signatures[$name] = $entry;
		return new lowered_closure($entry, $contract, $captures);
	}

	/** The public capture header is shared by every implementation of this callable signature. */
	private function callable_header(scalar_signature $contract): lowered_layout
	{
		$id = 'Q_callable_' . ($contract->void ? 'void' : 'i64') . '_' . implode('_', $contract->inputs);
		$call = new scalar_signature('invoke', [...$contract->inputs, 'place'], null, $contract->void, [count($contract->inputs) => $id]);
		return $this->function->layouts[$id] ??= new lowered_layout($id, ['@method_invoke' => 'method'], ['@method_invoke' => $call]);
	}

	/** Place immutable scalar captures and the entry point together in the returned allocation. */
	private function owned_closure(scalar_place $slot, ast_lambda_expression $e, bool $initialize): void
	{
		$contract = Lowered_Callables::signature($e->type_def()->signature, $e);
		if ($contract->return_origin !== null) Scalar_Lowering::unsupported($e);
		$name = 'Q_lambda_' . bin2hex($this->function->signature->name) . '_' . count($this->function->closures);
		$header = $this->callable_header($contract);
		$fields = [lowered_layout::BASE => $header->name];
		foreach ($e->captures as $i => $capture) {
			if ($capture->by_reference) Scalar_Lowering::unsupported($capture);
			$fields['capture_' . $i] = match (true) {
				$capture->type_def() === type_int64::instance() => 'i64',
				$capture->type_def() instanceof shared_record_type_definition => 'shared',
				default => Scalar_Lowering::unsupported($capture),
			};
		}
		$env = $this->function->layouts[$name . '_env'] = new lowered_layout($name . '_env', $fields);
		$entry = new scalar_signature($name, [...$contract->inputs, 'place'], null, $contract->void, [count($contract->inputs) => $env->name]);
		$worker = new self($this->signatures, $this->declarations);
		$this->function->closures[] = $worker->closure_body($e, $entry, $env, $header);
		$this->function->signatures[$name] = $entry;
		$payload = $this->function->place($env->name);
		$held = [];
		foreach ($e->captures as $i => $capture) {
			$field = $this->function->field($payload, 'capture_' . $i);
			if ($field->type === 'shared') {
				$this->function->instructions[] = new lowered_empty_field($field);
				$held[$i] = $this->owner_snapshot(builtin_drop::shared, $capture->initializer);
			} else $this->function->store($field, $this->value($capture->initializer));
		}
		$this->function->instructions[] = new lowered_method_binding($this->function->field($payload, '@method_invoke'), $entry);
		if (!$held) {
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::allocate, null, null, $initialize, $payload);
			return;
		}
		$this->function->owned_layouts[$env->name] = $env;
		$tmp = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($tmp, owner_opcode::allocate, null, null, true, $payload);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $tmp->name);
		++$this->next_guard;
		$allocated = $this->function->require_owner($tmp, $env);
		foreach ($held as $i => $owner) {
			$field = $this->function->field($allocated, 'capture_' . $i);
			$this->function->instructions[] = new lowered_owner_write($field, owner_opcode::take, $owner, null, false);
		}
		$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $tmp, null, $initialize);
	}

	/** Keep the originally selected environment live while evaluating arguments and invoking user code. */
	private function invoke_owned(ast_call_expression $site, ast_local_binding $binding): string
	{
		$contract = Lowered_Callables::signature($binding->type_def()->signature, $site);
		if ($contract->return_origin !== null) Scalar_Lowering::unsupported($site);
		$result = $contract->void ? null : $this->function->place();
		$this->scoped(function () use ($binding, $contract, $site, $result) {
			$source = $this->aliases[$binding->declaration_key()] ?? $this->locals[spl_object_id($binding)];
			$selected = $this->function->place('shared');
			$this->function->instructions[] = new lowered_owner_write($selected, owner_opcode::retain, $source, null, true);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $selected->name);
			++$this->next_guard;
			$args = $this->arguments($site, $contract, false);
			$header = $this->callable_header($contract);
			$payload = $this->function->require_owner($selected, $header, true);
			$method = $this->function->field($payload, '@method_invoke');
			$value = $this->function->define(scalar_opcode::call, [...$args, $payload], $header->slots['@method_invoke'], null, $method);
			if ($result !== null) $this->function->store($result, $value);
		});
		return $result === null ? '' : $this->function->load($result);
	}

	/** Ordinary operations and the cleanup planner are shared with named bodies. */
	private function closure_body(ast_lambda_expression $e, scalar_signature $entry, ?lowered_layout $env = null, ?lowered_layout $header = null): scalar_function
	{
		$this->function = new scalar_function($entry);
		$this->begin_flow();
		if ($env !== null) {
			$this->function->layouts = [$header->name => $header, $env->name => $env];
			$payload = new scalar_place('p' . count($e->parameters), $env->name);
			foreach ($e->captures as $i => $capture) $this->locals[spl_object_id($capture)] = $this->function->field($payload, 'capture_' . $i);
		}
		foreach (($env === null ? [...$e->parameters, ...$e->captures] : $e->parameters) as $i => $binding) {
			if ($entry->inputs[$i] === 'value') $this->initialize($binding, "p$i");
			else $this->locals[spl_object_id($binding)] = new scalar_place("p$i");
		}
		if ($e->body instanceof ast_block) {
			$this->scoped(fn() => $this->statements($e->body->statements));
			$this->function->return_kind = $entry->void ? scalar_return::absent : scalar_return::unreachable;
		} else {
			if ($e->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($e);
			$this->function->return_value = $entry->return_origin !== null ? $this->reference($e->body) : $this->value($e->body);
			$this->function->return_kind = $entry->return_origin !== null ? scalar_return::reference : scalar_return::integer;
		}
		if ($this->next_guard > 0) $this->function->instructions = (new Cleanup_Planner())->body($this->function->instructions);
		return $this->function;
	}
}
