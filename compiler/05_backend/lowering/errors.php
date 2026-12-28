<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Borrow the field storage of a source-defined exception through its owning runtime view. */
final readonly class lowered_exception_fields implements lowered_operation
{
	public function __construct(public scalar_place $exception, public scalar_place $result)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Construct one exception allocation with initialized source fields and cleanup owned by the exception. */
final readonly class lowered_field_exception implements lowered_operation
{
	public function __construct(public scalar_place $out, public lowered_layout $layout, public scalar_place $message,
		public scalar_place $file, public int $line, public scalar_place $ancestry)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}

	public function has_managed_fields(): bool
	{
		return $this->layout->has_native_fields() || in_array('shared', $this->layout->fields, true);
	}
}

/** Checks on the exact-root owner stored by a checked aggregate. */
enum root_result_error_operation
{
	case validate;
	case read;
	case extract;
}

final class lowered_root_result_error implements lowered_operation
{
	public function __construct(public private(set) root_result_error_operation $operation,
		public private(set) scalar_place $error, public private(set) ?scalar_place $destination = null,
		public private(set) ?scalar_place $present = null)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Value operations over the published result and exception contracts. */
trait Lowered_Errors
{
	public static function string_result_carrier(type_definition $type): bool
	{
		return carrier_storage::of($type) === carrier_storage::result_text;
	}

	public static function error_type(type_definition $type): ?string
	{
		return carrier_storage::of($type)?->error_slot($type);
	}

	/** A selected throw carries the same exact-root owner as a statement throw. */
	private function write_authored_root_throw(ast_expression $operand): bool
	{
		$requirements = $this->requirements ?? $this->shared_throw_requirements;
		if (!$requirements?->provides('authored-root-throw') || !$requirements->provides('canonical-string')
			|| !$operand->type_def() instanceof type_exception || $operand->lexical_root()->type_availability->catalog_failures) return false;
		// Shared bodies can construct a literal root error independently of their binder.
		if ($this->shared_throw_requirements !== null
			&& ((!($operand instanceof ast_new_expression) && self::datetime_utc_error($operand) === null)
				|| ($operand->arguments && !$operand->arguments[0] instanceof ast_string_expression))) return false;
		$requirements->need('authored-root-throw');
		$requirements->need('canonical-string');
		$this->scoped(function () use ($operand, $requirements) {
			$owner = $this->error_value($operand, 'exception', requirements: $requirements, snapshot: true);
			$this->function->instructions[] = new lowered_root_throw($owner);
		});
		return true;
	}

	private function throw_selected_expression(ast_throw_expression $operation): void
	{
		$operand = $operation->operand;
		if (!$this->write_authored_root_throw($operand)) {
			$this->function->define(scalar_opcode::error_throw, [$this->error_value($operand, 'exception')]);
		}
	}

	private function authored_text_result(): bool
	{
		return $this->requirements?->provides('authored-result-string') ?? false;
	}

	private function authored_word_result(?string $slot): bool
	{
		$kind = $slot === null ? null : lowered_word_result::tryFrom($slot);
		return $kind !== null && ($this->requirements?->provides($kind->service()) ?? false);
	}

	private function exception_operand(ast_expression $operand): bool
	{
		return self::error_type($operand->type_def()) === 'exception' || ($operand instanceof ast_this_expression && $this->exception_receiver !== null);
	}

	private function native_value_slot(string $type): scalar_place
	{
		$place = $this->function->place($type);
		$this->function->define(scalar_opcode::error_init, [$place]);
		return $this->guard_native_slot($place);
	}

	/** Register only after construction succeeds, before any potentially throwing payload write. */
	private function guard_native_slot(scalar_place $place): scalar_place
	{
		$this->function->instructions[] = lowered_cleanup_local::owned_storage($place);
		++$this->next_guard;
		return $place;
	}

	/** Only the observed word escapes the lifetime of a temporary result. */
	private function observe_result(ast_expression $source, bool $payload = false): string
	{
		$out = $this->function->place();
		$this->scoped(function () use ($out, $source, $payload) {
			$operand = $this->evaluate_carrier($source);
			$this->function->store($out, $payload ? $this->carrier_word($operand, false) : $this->carrier_success($operand));
		});
		return $this->function->load($out);
	}

	/** Read the native Result or the prepared error slot of an inline record Result. */
	private function checked_result_error(ast_expression $source, ?scalar_place $destination): lowered_runtime_call|lowered_root_result_error
	{
		$type = $source->type_def();
		$operand = $this->evaluate_carrier($source);
		if ($operand->slot instanceof lowered_optional_record) {
			$slot = $operand->slot;
			$error = $slot->error ?? Scalar_Lowering::unsupported($source);
			if ($this->function->layouts[$slot->storage->type]->checked_result_service !== null) {
				return new lowered_root_result_error(root_result_error_operation::read, $error, $destination);
			}
			return Native_Carrier_Recipes::error(null, $error, $destination);
		}
		return Native_Carrier_Recipes::error($type, $operand->place(), $destination);
	}

	/** Materialize the selected exception or result in an addressable slot. */
	private function error_value(ast_expression $e, string $type, int $conversion = value_conversion::identity,
		?Runtime_Requirements $requirements = null, bool $snapshot = false): scalar_place
	{
		$e = $this->awaited_operand($e);
		$source = $e->type_def();
		$requirements ??= $this->requirements;
		$exact = $requirements?->provides('authored-result-string') && ($source instanceof type_exception || $source === type_null::instance());
		if ($type === 'exception' && !$exact) $requirements?->require_at('exceptions', $e);
		if ($type === 'exception' && $conversion === value_conversion::require_owner) {
			$slot = $this->error_value($e, $type, requirements: $requirements, snapshot: $snapshot);
			if ($exact) $this->function->define(scalar_opcode::error_require, [$slot]);
			else $this->function->instructions[] = lowered_runtime_call::require_exception($slot);
			return $slot;
		}
		$word = lowered_word_result::tryFrom($type);
		$same = self::error_type($source) === $type || ($type === 'result_string' && self::string_result_carrier($source));
		$borrowed = match (true) {
			$e instanceof ast_this_expression && $type === 'exception' => $this->exception_receiver,
			$e instanceof ast_name_expression && $same,
			$type === 'exception' && $source instanceof type_exception && $e instanceof ast_field_expression => $this->reference($e),
			default => null,
		};
		if ($borrowed !== null) {
			if (!$snapshot) return $borrowed;
			$slot = $this->native_value_slot($type);
			$this->function->define(scalar_opcode::error_assign, [$slot, $borrowed]);
			return $slot;
		}
		$slot = $this->native_value_slot($type);
		if ($type === 'exception' && $source === type_null::instance()) {
			$this->value($e);
			return $slot;
		}
		if ($same && self::buffer_read($e)) {
			$this->buffer_operation($e, $slot);
		} elseif ($type === 'exception' && $e instanceof ast_ownership_expression && $e->operation === 'lock') {
			$this->function->define(scalar_opcode::error_lock, [$slot, $this->reference($e->operand)]);
		} elseif (($e instanceof ast_ternary_expression || $e instanceof ast_match_expression) && $same && $conversion === value_conversion::identity) {
			if ($e instanceof ast_ternary_expression && $e->when_true === null) $this->write_result_elvis($slot, $e);
			else $this->write_conditional($e, function (ast_expression $arm, int $convert) use ($slot, $type) {
				if ($arm instanceof ast_throw_expression) $this->write_selected_value($slot, $arm);
				else $this->function->define(scalar_opcode::error_assign, [$slot, $this->error_value($arm, $type, $convert)]);
			});
		} elseif ($type === 'exception' && $exact && ($binding = self::datetime_utc_error($e)) !== null) {
			$message = $this->string_operand($e->runtime_operands($binding)[0]);
			$this->function->define(scalar_opcode::error_make, [$slot, $message, $this->string_literal_slot(''), 0]);
		} elseif ($type === 'exception' && $e instanceof ast_call_expression && ($binding = $e->runtime_binding()) instanceof result_error_function) {
			if ($exact && self::string_result_carrier($e->receiver->type_def())) {
				$this->scoped(fn() => $this->function->define(scalar_opcode::result_error, [$slot, $this->runtime_carrier_operand($e->receiver), 1]));
			} elseif ($this->authored_word_result($receiver_slot = self::error_type($e->receiver->type_def()))) {
				$this->scoped(fn() => $this->function->define(scalar_opcode::result_error, [$slot, $this->error_value($e->receiver, $receiver_slot), 1]));
			} else $this->scoped(fn() => $this->function->instructions[] = $this->runtime_call($binding, $e, $slot));
		} elseif ($same && $e instanceof ast_call_expression && $e->has_direct_signature()
			&& ($e->implementation() instanceof ast_function_declaration || $e->implementation() instanceof generic_call_binding
				|| ($e->implementation() instanceof library_function
					&& (($type === 'result_string' && $this->authored_text_result())
						|| $this->authored_word_result($type))))) {
			$this->call($e, $slot);
		} elseif ($type === 'result_string' || $word !== null) {
			if ($e instanceof ast_call_expression && $same && ($binding = $this->runtime_binding($e, $source)) !== null) {
				$this->function->instructions[] = $this->runtime_call($binding, $e, $slot);
			} elseif (self::error_type($source) === 'exception') $this->function->define(scalar_opcode::result_failure, [$slot, $this->error_value($e, 'exception')]);
			elseif ($type === 'result_string' && $source === type_string::instance() && $conversion === (value_conversion::WRAP | value_conversion::identity)) {
				if ($this->authored_text_result()) $this->function->define(scalar_opcode::result_success, [$slot, $this->string_operand($e), (int)!$this->borrowed_string($e)]);
				else $this->function->define(scalar_opcode::result_success, [$slot, $this->string_operand($e)]);
			} elseif ($word !== null && ($conversion & value_conversion::WRAP)) $this->function->define(scalar_opcode::result_success, [$slot, $this->word_operand($word->payload(), $e, $conversion & ~value_conversion::WRAP)]);
			elseif ($type === 'result_int64' && $source === type_int64::instance()) $this->function->define(scalar_opcode::result_success, [$slot, $this->value($e)]);
			else Scalar_Lowering::unsupported($e);
		} elseif ($e instanceof ast_new_expression || ($e instanceof ast_call_expression && ($e->constructed_record() !== null || $e->runtime_binding() === type_registry::exception()->factory))) {
			$record = $e->type_def() instanceof shared_record_type_definition ? $e->type_def()->payload : null;
			$types = [];
			for ($t = $record; $t !== null; $t = $t->base()) {
				if ($t !== $record) {
					if ($t->declaration->fields) Scalar_Lowering::unsupported($e);
					foreach ($t->declaration->methods as $method) if (!$method->is_abstract) Scalar_Lowering::unsupported($e);
				}
				$types[] = $t->declaration->name();
			}
			$file = $this->string_literal_slot($e->source()->logical_path ?? $e->source()->path);
			$line = $e->source()->location($e->byte_start())->line;
			$ancestry = $exact ? null : $this->string_literal_slot(implode('|', $types));
			if ($record !== null && ($record->declaration->methods || $record->declaration->fields)) {
				$layout = $this->declarations->layout($record, $this->function, true);
				$fields = $layout->fields;
				unset($fields[lowered_layout::BASE]);
				if ($record->declaration->method('__destruct') !== null) Scalar_Lowering::unsupported($e);
				if (!$layout->scalar_fields_only($this->function->layouts)) {
					$word_fields = ['i64', 'u64', 'f64', ...lowered_layout::NARROW_WORDS, 'string', 'shared'];
					foreach ($fields as $field) {
						if (!in_array($field, $word_fields, true) && !lowered_layout::carrier_layout_name($field)) Scalar_Lowering::unsupported($e);
					}
				}
				$constructor = $record->constructor();
				if ($constructor === null && $e->arguments) Scalar_Lowering::unsupported($e);
				$signature = $constructor === null ? null : ($this->signatures[spl_object_id($constructor)] ?? Scalar_Lowering::unsupported($e));
				$args = $signature === null ? [] : $this->arguments($e, $signature, true, $constructor);
				$allocation = new lowered_field_exception($slot, $layout, $this->string_literal_slot('Exception'), $file, $line, $ancestry);
				if ($allocation->has_managed_fields()) $this->register_owned_layout($layout);
				$this->function->instructions[] = $allocation;
				if ($signature !== null) $this->function->define(scalar_opcode::call, [...$args, $slot], $signature);
				else $this->initialize_fields($this->function->require_owner($slot, $layout), $record, []);
			} else {
				if ($e->arguments && (count($e->arguments) !== 1 || $record !== null || $e->arguments[0]->type_def() !== type_string::instance())) Scalar_Lowering::unsupported($e);
				$msg = $e->arguments ? $this->string_operand($e->arguments[0]) : $this->string_literal_slot('Exception');
				$args = [$slot, $msg, $file, $line];
				if ($ancestry !== null) $args[] = $ancestry;
				$this->function->define(scalar_opcode::error_make, $args);
			}
		} else Scalar_Lowering::unsupported($e);
		return $slot;
	}

	/** Only a call prepared by the UTC publisher can supply an originless root error. */
	private static function datetime_utc_error(ast_expression $source): ?runtime_function
	{
		$binding = $source instanceof ast_call_expression ? $source->runtime_binding() : null;
		return $binding instanceof runtime_function && $binding->symbol === 'datetime.utc_error' ? $binding : null;
	}
}
