<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/fields.php';

/** Fixed native operations shared by a collection SDK's LLVM clients.
 * Only publication renders bodies. The private contract contains no application identity.
 */
final class Fixed_Operations
{
	/** The publisher and consumer compute the same entry without consulting native recipe text.
	 * @return array{array<mixed>,array<mixed>}
	 */
	public static function service(lowered_runtime_call $step): array
	{
		$access = $step->access;
		$operation = match (true) {
			$step->declaration !== null => ['function', ...$step->declaration],
			$step->adapter !== null => ['intrinsic', ...$step->adapter->signature],
			$access === native_access::construct => ['construct', $step->result->type],
			default => ['member', $step->operation],
		};
		$inputs = [];
		foreach ($step->arguments as $arg) {
			$captures = [];
			foreach ($arg->captures as $capture) {
				$captures[] = $capture instanceof scalar_place ? ['ptr', $capture->type] : ['i64'];
			}
			$inputs[] = [$arg->kind, $arg->value instanceof scalar_place ? 'ptr' : 'i64', $captures];
		}
		$delivery = match (true) {
			$access === native_access::borrow => 'borrow',
			$step->result === null => 'void',
			$access === native_access::construct, $step->result->type === 'string' => 'fresh',
			default => 'write',
		};
		return [$operation, [$access->name, $inputs, $delivery, $step->result?->type, $step->float_result_bits, $step->may_throw()]];
	}

	/** @param array<mixed> $service */
	public static function symbol(array $service): string
	{
		return 'scpp_runtime_' . $service[1][0] . '_' . hash('sha256', json_encode($service, \JSON_THROW_ON_ERROR));
	}

	public static function runtime_symbol(lowered_runtime_call $step): string
	{
		return self::symbol(self::service($step));
	}

	/** Private reference-only C++ units can still contain arbitrary unpublished expressions. */
	public static function private_symbol(lowered_runtime_call $step): string
	{
		$symbol = 'scpp_runtime_' . $step->access->name . '_' . ($step->result?->type ?? 'void') . '_' . implode('_', array_column($step->arguments, 'kind')) . '_' . bin2hex($step->operation);
		if ($step->policy_argument !== null) $symbol .= '_' . hash('sha256', $step->policy_argument);
		if ($step->adapter !== null) $symbol .= '_' . hash('sha256', $step->header . "\0" . $step->adapter->lambda);
		foreach ($step->arguments as $arg) {
			foreach ($arg->captures as $capture) $symbol .= '_capture_' . ($capture instanceof scalar_place ? 'ptr_' . $capture->type : 'i64');
		}
		return $symbol;
	}

	/** @return array<string,lowered_runtime_call|Llvm_Field_Adapter> */
	public static function bindings(): array
	{
		$guard = lowered_runtime_call::require_exception(new scalar_place('error', 'exception'));
		$calls = [self::runtime_symbol($guard) => $guard,
			'g_buffer_exception' => new Llvm_Field_Adapter('exception', 'range')];
		foreach (type_registry::BUILDER_HEADERS as $type => $header) {
			$calls["g_buffer_$type"] = new Llvm_Field_Adapter($type, 'range');
			$calls["scpp_{$type}_default_field"] = new lowered_runtime_call("scpp::$type", $header, [],
				new scalar_place('field', $type), native_access::construct);
			foreach (['acquire', 'deliver', 'stage'] as $operation) {
				$calls["scpp_{$type}_slot_$operation"] = new Llvm_Field_Adapter($type, $operation);
			}
			foreach (type_registry::BUILDER_OPERATIONS[$type] as $method) {
				$call = self::method(runtime_functions::resolve("general:func:{$type}_$method"));
				$calls[self::runtime_symbol($call)] = $call;
			}
		}
		return $calls;
	}

	/** Use the generated signature and the ordinary argument modes. Only the publisher needs placeholder operands. */
	private static function method(runtime_function $binding): lowered_runtime_call
	{
		$arguments = [];
		foreach ($binding->parameters as $slot => $type) {
			if ($type instanceof text_builder_type || $type->scalar_kind() === value_kind::string) {
				$kind = $type->name . ($binding->is_reference($slot) ? '_ref' : '');
				$arguments[] = new lowered_runtime_argument($kind, new scalar_place('input', $type->name));
			} elseif ($type->integer_fits_int64() || $type->scalar_kind() === value_kind::boolean) {
				$arguments[] = new lowered_runtime_argument(lowered_runtime_argument::word_kind($type, $binding, $slot), 0);
			} else throw new \LogicException('Unqualified builder input');
		}
		$result = $binding->return_type_def();
		$out = $result === type_void::instance() ? null : new scalar_place('out', $result->integer_fits_int64() ? 'i64' : $result->name);
		return new lowered_runtime_call(ltrim($binding->symbol, ':'), $binding->header, $arguments, $out,
			$binding->receiver_method ? native_access::method : native_access::function_call, binding: $binding);
	}

	/** Include the finalizer's implicit lifetime operations in the archive inventory.
	 * @return array<string,mixed>
	 */
	public static function contract(): array
	{
		$symbols = [];
		foreach (self::bindings() as $name => $call) {
			$symbols[$name] = $call instanceof Llvm_Field_Adapter ? [$call->operation, $call->type]
				: [$call->access->name, $call->result?->type, array_column($call->arguments, 'kind')];
		}
		foreach (type_registry::BUILDER_HEADERS as $type => $_) {
			foreach (['move_replace', 'drop', 'assign'] as $op) $symbols["scpp_{$type}_$op"] = [$op, $type];
		}
		$symbols['scpp_exception_init'] = ['construct', 'exception', []];
		$symbols['scpp_result_string_init'] = ['construct', 'result_string', []];
		return ['provider.a'=>$symbols, 'libscpp_llvm_support.a'=>['scpp_generic_integer_error'=>['noreturn', 'i32']],
			'storage'=>array_intersect_key(type_registry::NATIVE_STORAGE, type_registry::BUILDER_HEADERS + ['exception'=>true])];
	}
}
