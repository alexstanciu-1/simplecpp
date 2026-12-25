<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Closed physical service set of the migration SDK, independent of the string provider. */
final class Bootstrap_Sdk
{
	public const array FILES = ['module.json', 'native-layout/facts.json', 'provider.a',
		'libscpp_llvm_support.a', 'independent.a', 'scpp/entry.hpp', 'scpp/output.hpp',
		'scpp/detail/qualification_scalar.hpp', 'primitives.json', 'scpp/ownership.hpp', 'scpp/owned_record.hpp',
		'scpp/owner_access.hpp', 'scpp/owner_support.hpp', 'scpp/detail/buffer_boot.hpp',
		'scpp/detail/physical_storage.hpp', 'scpp/detail/element_layout.hpp'];
	public const array SERVICES = ['scpp_generic_integer_error'=>['support'],
		'scpp_scalar_exit'=>['support'], 'scpp_output_int'=>['support']];

	/** @param array<string,string> $files @return array<string,mixed> */
	public static function description(array $files): array
	{
		return ['schema'=>1, 'profile'=>'scalar-bootstrap', 'module'=>'runtime', 'target'=>library_package::target(),
			'supplies'=>['entry', 'integer-output', 'checked-word', 'exact-ownership', 'general-ownership', 'compact-buffers', 'destructor-call'], 'independent'=>self::SERVICES, 'files'=>$files];
	}

	/** Check the installed roles against the compiler's input contract. Visibility is a delivery choice.
	 * @return array<string,array>
	 */
	public static function primitives(string $sdk): array
	{
		$api = json_decode(file_get_contents("$sdk/primitives.json"), true, flags: JSON_THROW_ON_ERROR);
		$path = __DIR__ . '/ownership.json';
		$roles = json_decode(file_get_contents(is_file($path) ? $path : dirname(__DIR__, 2) . '/runtime_next/metadata/ownership.json'),
			true, flags: JSON_THROW_ON_ERROR);
		if (!is_array($api['roles'] ?? null) || !is_array($api['index'] ?? null)
			|| array_keys($roles) !== array_keys($api['roles'])) throw new \RuntimeException('Incompatible physical primitive inventory');
		foreach ($roles as $role => $contract) {
			$symbol = 'scpp_owner_' . $role;
			$entry = $api['index'][$symbol] ?? [];
			$contract['visible'] = isset($entry['body']);
			if ($api['roles'][$role] !== $contract || !is_string($entry['abi'] ?? null)
				|| !str_contains($entry['abi'], "@$symbol(")
				|| array_diff($entry['needs'] ?? [], array_keys($api['index']))) {
				throw new \RuntimeException("Incompatible physical primitive $role");
			}
		}
		return $api;
	}

	/** Reject unsupported service requests in common IR before either emitter publishes a link input. */
	public static function validate(structured_unit $unit): void
	{
		if ($unit->algorithms || $unit->operations || $unit->descriptors) self::missing('generic storage');
		foreach ($unit->symbols as $symbol) {
			if ($symbol instanceof lowered_constant && $symbol->backing_bytes === null) continue;
			if ($symbol instanceof structured_record_symbol) {
				self::layouts($symbol->layouts + [$symbol->layout->name => $symbol->layout]);
				continue;
			}
			if ($symbol instanceof lowered_destructor) {
				self::layouts($symbol->receiver_layouts);
				if ($symbol->callable) self::signature($symbol->callable, $symbol->receiver_layouts);
				if (array_any($symbol->outputs, static fn($out) => !$out instanceof lowered_drop_field)) self::missing('text output');
				continue;
			}
			if (!$symbol instanceof structured_function_symbol || !isset($symbol->body)) self::missing($symbol::class);
			$body = $symbol->body;
			self::signature($body->signature, $body->layouts);
			foreach ($body->signatures as $callee) self::signature($callee, $body->layouts);
			self::layouts($body->layouts);
			if ($body->closures || $body->globals || array_diff_key($body->owned_layouts, $body->layouts)) self::missing('managed storage');
			foreach ($body->places as $place) {
				if ($place->sparse) self::missing('sparse storage');
				self::storage($place->type, $body->layouts, $place->buffer);
			}
			self::steps($body->instructions, $body->layouts);
		}
	}

	/** The lowered layout table already contains the transitive inline closure.
	 * Indirect owner references terminate traversal, including recursive records.
	 * @param array<string,lowered_layout> $layouts
	 */
	private static function layouts(array $layouts): void
	{
		foreach ($layouts as $layout) {
			if ($layout->provider || $layout->union_words || $layout->optional_payload !== null) self::missing($layout->name);
			foreach ($layout->fields as $field => $kind) {
				if ($layout->sparse_field($field)) self::missing('sparse storage');
				self::storage($kind, $layouts, $layout->buffer_slot($field), "$layout->name.$field");
			}
		}
	}

	/** Check the physical slot, including member-only operations with no explicit load. */
	private static function storage(string $kind, array $layouts, ?string $buffer, string $field = ''): void
	{
		if ($buffer !== null) {
			$element = compact_buffer::child($buffer);
			if ($kind === 'sequence' && (compact_buffer::trivial($element) || in_array($element, ['shared', 'weak'], true) || isset($layouts[$element]))) return;
			$kind = "buffer<$element>";
		} elseif (isset($layouts[$kind]) || in_array($kind, ['i64', 'u8', 'shared', 'weak', 'unique'], true)) return;
		self::missing($field === '' ? $kind : "managed record fields ($field requires $kind)");
	}

	/** An unused parameter can still require an unavailable header or physical ABI. */
	private static function signature(scalar_signature $signature, array $layouts): void
	{
		self::storage($signature->output, $layouts, $signature->buffers['result'] ?? null);
		foreach ($signature->parameter_types as $index => $storage) {
			self::storage($storage, $layouts, $signature->buffers[$index] ?? null);
		}
		if ($signature->async || $signature->callbacks || $signature->native_headers
			|| $signature->variadic !== null || $signature->shared) self::missing("signature of $signature->name");
	}

	/** @param list<object> $steps */
	private static function steps(array $steps, array $layouts): void
	{
		foreach ($steps as $step) {
			if ($step instanceof lowered_cleanup_edge) {
				if ($step->unwind) self::missing('exception handler');
				$step = $step->step;
			}
			if ($step instanceof lowered_projection) {
				self::storage($step->result->type, $layouts, $step->layout->buffer_slot($step->field));
				continue;
			}
			if ($step instanceof lowered_owner_write || $step instanceof lowered_owner_require || $step instanceof lowered_owner_constructed
				|| $step instanceof lowered_record_begin || $step instanceof lowered_member_init || $step instanceof lowered_empty_field) continue;
			if ($step instanceof lowered_cleanup_local) {
				$drop = $step->destructor;
				if ($drop instanceof lowered_destructor || ($drop instanceof builtin_drop &&
					($drop->is_owner() || $drop === builtin_drop::construction || ($drop === builtin_drop::sequence && $step->receiver->buffer !== null)))) continue;
			}
			if ($step instanceof lowered_sequence_op || $step instanceof lowered_sequence_assignment || $step instanceof collection_leaf) {
				$place = match (true) {
					$step instanceof lowered_sequence_op => $step->container,
					$step instanceof lowered_sequence_assignment => $step->destination,
					default => $step->receiver,
				};
				if ($place->sparse || $place->buffer === null) self::missing('collection provider');
				self::storage($place->type, $layouts, $place->buffer);
				continue;
			}
			if ($step instanceof structured_region) {
				self::steps($step->steps, $layouts);
				continue;
			}
			if ($step instanceof structured_if || $step instanceof structured_for) {
				if ($step instanceof structured_if) self::steps([$step->test], $layouts);
				self::steps($step->body, $layouts);
				continue;
			}
			if ($step instanceof structured_logical) {
				self::steps($step->left, $layouts);
				self::steps($step->right, $layouts);
				continue;
			}
			if ($step instanceof scalar_instruction) {
				if ($step->callee !== null) self::signature($step->callee, $layouts);
				if (!in_array($step->op, [scalar_opcode::add, scalar_opcode::subtract, scalar_opcode::multiply,
					scalar_opcode::bit_and, scalar_opcode::bit_or, scalar_opcode::bit_xor, scalar_opcode::sign,
					scalar_opcode::is_zero, scalar_opcode::call, scalar_opcode::owner_present, scalar_opcode::echo_int, scalar_opcode::exit_check], true)) {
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
