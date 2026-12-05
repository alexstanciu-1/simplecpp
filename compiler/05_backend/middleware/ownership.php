<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Values belong to the backend. A selection lives through invoke, including unwinding. */
interface Ownership_Backend
{
	public function read_operand(ast_expression $source): mixed;
	public function capture_owner(ast_name_expression $source): mixed;
	public function invoke_selected(ast_function_declaration $method, mixed $receiver, mixed $argument): mixed;
	public function store_and_return(ast_field_expression $target, mixed $value): void;
}

/** Streaming operations on prepared nodes. No code, layouts or instruction lists live here. */
final class Ownership_Walk
{
	/** Restrict forwarding to disjoint private arguments and an immediately repeated concrete field. */
	public static function forwards(ast_function_declaration $function): bool
	{
		if ($function->has_receiver() || $function->is_async || $function->returns_reference
			|| $function->return_type_def() !== type_int64::instance() || count($function->body()->statements) !== 2) return false;
		[$write, $exit] = $function->body()->statements;
		if (!$write instanceof ast_field_assignment || !$exit instanceof ast_return_statement
			|| $write->conversion !== value_conversion::identity || $exit->conversion() !== value_conversion::identity) return false;
		foreach ([$write->target, $write->value, $exit->value] as $field) {
			if (!$field instanceof ast_field_expression || $field->is_dynamic_key() || $field->type_def() !== type_int64::instance()
				|| !$field->receiver instanceof ast_name_expression || $field->receiver->member_borrow !== null
				|| !($parameter = $field->receiver->local_binding()) instanceof ast_parameter_declaration
				|| $parameter->mode !== passing_mode::value) return false;
		}
		return $write->target->receiver->type_def() instanceof shared_record_type_definition
			&& $write->value->receiver->type_def() instanceof record_type_definition
			&& $write->target->receiver->local_binding() === $exit->value->receiver->local_binding()
			&& $write->target->field === $exit->value->field;
	}

	public static function forward(ast_function_declaration $function, Ownership_Backend $backend): void
	{
		$write = $function->body()->statements[0];
		$backend->store_and_return($write->target, $backend->read_operand($write->value));
	}

	/** The first direct-call slice uses one identity-converted scalar argument. */
	public static function supports_receiver(ast_call_expression $call, ast_function_declaration $method): bool
	{
		return $call->receiver instanceof ast_name_expression && $call->receiver->type_def() instanceof shared_record_type_definition
			&& $call->receiver->member_borrow === null && !$call->ancestor_dispatch && !$call->interface_dispatch
			&& !$method->has_virtual_dispatch() && !$method->returns_reference && !$method->is_async && !$call->suspending_operands
			&& $method->return_type_def() === type_int64::instance() && count($method->parameters) === 1
			&& $method->parameters[0]->mode === passing_mode::value && $method->parameters[0]->type_def() === type_int64::instance()
			&& count($call->arguments) === 1 && !$call->unpacked && $call->conversion(0) === value_conversion::identity;
	}

	/** Keep the selected allocation live before the argument is evaluated. */
	public static function selected(ast_call_expression $call, ast_function_declaration $method, Ownership_Backend $backend): mixed
	{
		$receiver = $backend->capture_owner($call->receiver);
		$argument = $backend->read_operand($call->arguments[0]);
		return $backend->invoke_selected($method, $receiver, $argument);
	}
}
