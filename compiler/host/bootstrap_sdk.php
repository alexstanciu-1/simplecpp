<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Closed physical service set of the migration SDK, independent of the string provider. */
final class Bootstrap_Sdk
{
	public const array FILES = ['module.json', 'native-layout/facts.json', 'provider.a',
		'libscpp_llvm_support.a', 'independent.a', 'scpp/entry.hpp', 'scpp/output.hpp',
		'scpp/detail/qualification_scalar.hpp'];
	public const array SERVICES = ['scpp_generic_integer_error'=>['support'],
		'scpp_scalar_exit'=>['support'], 'scpp_output_int'=>['support']];

	/** @param array<string,string> $files @return array<string,mixed> */
	public static function description(array $files): array
	{
		return ['schema'=>1, 'profile'=>'scalar-bootstrap', 'module'=>'runtime', 'target'=>library_package::target(),
			'supplies'=>['entry', 'integer-output', 'checked-word'], 'independent'=>self::SERVICES, 'files'=>$files];
	}

	/** Reject unsupported service requests in common IR before either emitter publishes a link input. */
	public static function validate(structured_unit $unit): void
	{
		if ($unit->algorithms || $unit->operations || $unit->descriptors) self::missing('generic storage');
		foreach ($unit->symbols as $symbol) {
			if ($symbol instanceof lowered_constant && $symbol->backing_bytes === null) continue;
			if (!$symbol instanceof structured_function_symbol || !isset($symbol->body)) self::missing($symbol::class);
			$body = $symbol->body;
			self::signature($body->signature);
			foreach ($body->signatures as $callee) self::signature($callee);
			if ($body->closures || $body->layouts || $body->globals || $body->owned_layouts) self::missing('managed storage');
			foreach ($body->places as $place) {
				if ($place->type !== 'i64') self::missing($place->type);
			}
			self::steps($body->instructions);
		}
	}

	/** An unused parameter can still require an unavailable header or physical ABI. */
	private static function signature(scalar_signature $signature): void
	{
		if ($signature->output !== 'i64') self::missing($signature->output);
		foreach ($signature->parameter_types as $storage) {
			if ($storage !== 'i64') self::missing($storage);
		}
		if ($signature->async || $signature->callbacks || $signature->native_headers || $signature->buffers
			|| $signature->variadic !== null || $signature->shared) self::missing("signature of $signature->name");
	}

	/** @param list<object> $steps */
	private static function steps(array $steps): void
	{
		foreach ($steps as $step) {
			if ($step instanceof structured_region) {
				self::steps($step->steps);
				continue;
			}
			if ($step instanceof structured_if || $step instanceof structured_for) {
				if ($step instanceof structured_if) self::steps([$step->test]);
				self::steps($step->body);
				continue;
			}
			if ($step instanceof structured_logical) {
				self::steps($step->left);
				self::steps($step->right);
				continue;
			}
			if ($step instanceof scalar_instruction) {
				if ($step->callee !== null) self::signature($step->callee);
				if (!in_array($step->op, [scalar_opcode::add, scalar_opcode::subtract, scalar_opcode::multiply,
					scalar_opcode::bit_and, scalar_opcode::bit_or, scalar_opcode::bit_xor, scalar_opcode::sign,
					scalar_opcode::is_zero, scalar_opcode::call, scalar_opcode::echo_int, scalar_opcode::exit_check], true)) {
					self::missing($step->op->value);
				}
				continue;
			}
			if ($step instanceof integer_quotient || $step instanceof scalar_load || $step instanceof scalar_store
				|| $step instanceof lowered_branch || $step instanceof lowered_jump || $step instanceof lowered_label
				|| $step instanceof lowered_exit || $step instanceof structured_continue || $step instanceof lowered_scope || $step instanceof lowered_region) continue;
			self::missing($step instanceof lowered_runtime_call ? $step->operation : $step::class);
		}
	}

	private static function missing(string $operation): never
	{
		throw new \RuntimeException("Unavailable in the scalar bootstrap SDK: $operation");
	}
}
