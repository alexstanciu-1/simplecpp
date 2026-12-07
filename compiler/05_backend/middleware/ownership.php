<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/arguments.php';
require_once __DIR__ . '/views.php';

/** Capture each prepared lexical origin in declaration order. The backend owns its storage. */
final class Closure_Captures
{
	public static function emit(ast_lambda_expression $lambda, \Closure $capture): void
	{
		foreach ($lambda->captures as $entry) $capture($entry, $entry->initializer->local_def(), $entry->by_reference);
	}
}

/** Values belong to the backend. A selection lives through invoke, including unwinding. */
interface Ownership_Backend
{
	public function read_operand(ast_expression $source): mixed;
	public function capture_owner(ast_name_expression $source): mixed;
	public function capture_argument(ast_expression $argument, int $slot, bool $reference): mixed;
	public function capture_field_reference(ast_field_expression $field, int $slot): mixed;
	/** @param list<mixed> $arguments */
	public function invoke_selected(ast_function_declaration $method, mixed $receiver, array $arguments): mixed;
	public function store_and_return(ast_field_expression $target, mixed $value): void;
}

/** Prepared receiver lifetime from selection through argument evaluation. */
enum Receiver_Lifetime
{
	case selected;
	case current_instance;
	case inline_place;
	case full_expression;
	case saved_owner;

	/** Select a receiver lifetime before evaluating written operands. */
	public static function for_call(ast_call_expression $call, bool $selected = false): self
	{
		if ($selected) return self::selected;
		if ($call->ancestor_dispatch) return self::current_instance;
		$source = $call->receiver;
		if ($source->member_borrow !== null && !$call->has_nonliteral_arguments()) return self::full_expression;
		if ($source instanceof ast_this_expression || ($source instanceof ast_name_expression && $source->type_def() instanceof record_type_definition)) return self::inline_place;
		return self::saved_owner;
	}
}

/** Prepared dispatch selection. Backends own receiver and method-table representations. */
enum Method_Dispatch
{
	case direct;
	case ancestor;
	case interface_slot;
	case virtual_slot;

	public static function for_call(ast_call_expression $call, ast_function_declaration $method): self
	{
		if (!$method->has_virtual_dispatch() && !$call->interface_dispatch) return self::direct;
		if ($call->ancestor_dispatch) return self::ancestor;
		return $method->parent->kind === record_kind::interface_type ? self::interface_slot : self::virtual_slot;
	}
}

/** Prepared early field stores keep the selected owner through conversion and publication. */
final class Selected_Field_Write
{
	/** A failing selection skips the RHS. A failing conversion leaves the selected field untouched. */
	public static function emit(ast_field_assignment $write, \Closure $select, \Closure $convert, \Closure $store): mixed
	{
		$target = $select($write->target);
		$value = $convert($write->value, $write->conversion, $write->target->type_def());
		return $store($target, $value);
	}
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

	/** Admit checked named receivers and identity-converted integer operands. */
	public static function supports_receiver(ast_call_expression $call, ast_function_declaration $method): bool
	{
		if (!$call->receiver instanceof ast_name_expression || !$call->receiver->type_def() instanceof shared_record_type_definition
			|| $call->receiver->member_borrow !== null || $call->ancestor_dispatch || $call->interface_dispatch
			|| $method->has_virtual_dispatch() || $method->returns_reference || $method->is_async || $call->suspending_operands
			|| $method->return_type_def() !== type_int64::instance() || ($call->unpacked ?? false)
			|| $method->variadic_slot() !== null) return false;
		foreach (Call_Arguments::evaluation($call, $method->parameters) as $i => $parameter) {
			$argument = Call_Arguments::operand($call, $i, $parameter, $conversion);
			if ($parameter->type_def() !== type_int64::instance() || $conversion !== value_conversion::identity
				|| ($parameter->mode !== passing_mode::value && $parameter->mode !== passing_mode::reference)) return false;
			if ($parameter->mode === passing_mode::reference && !$argument instanceof ast_name_expression
				&& !($argument instanceof ast_field_expression && !$argument->is_dynamic_key() && $argument->receiver instanceof ast_name_expression
					&& $argument->receiver->local_binding() !== null && $argument->receiver->member_borrow === null)) return false;
		}
		return true;
	}

	/** Keep the selected allocation live before the argument is evaluated. */
	public static function selected(ast_call_expression $call, ast_function_declaration $method, Ownership_Backend $backend): mixed
	{
		$receiver = $backend->capture_owner($call->receiver);
		$arguments = [];
		foreach (Call_Arguments::evaluation($call, $method->parameters) as $i => $parameter) {
			$argument = Call_Arguments::operand($call, $i, $parameter, $conversion);
			$reference = $parameter->mode === passing_mode::reference;
			// Bind the selected field storage before a later argument can replace its owner.
			$arguments[] = $reference && $argument instanceof ast_field_expression ? $backend->capture_field_reference($argument, $i)
				: $backend->capture_argument($argument, $i, $reference);
		}
		return $backend->invoke_selected($method, $receiver, Call_Arguments::ordered($call, $arguments));
	}
}
