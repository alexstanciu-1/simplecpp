<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Closed physical service set of the migration SDK, including optional canonical text. */
final class Bootstrap_Sdk
{
	public const array FILES = ['module.json', 'native-layout/facts.json', 'provider.a',
		'libscpp_llvm_support.a', 'independent.a', 'scpp/entry.hpp', 'scpp/output.hpp',
		'scpp/detail/qualification_scalar.hpp', 'primitives.json', 'scpp/ownership.hpp', 'scpp/owned_record.hpp',
		'scpp/owner_access.hpp', 'scpp/owner_support.hpp', 'scpp/detail/buffer_boot.hpp',
		'scpp/detail/physical_storage.hpp', 'scpp/detail/element_layout.hpp'];
	public const array SERVICES = ['scpp_generic_integer_error'=>['support'],
		'scpp_scalar_exit'=>['support'], 'scpp_output_int'=>['support']];

	public function __construct(private bool $text)
	{
	}

	/** @return list<string> */
	public static function files(bool $text): array
	{
		return $text ? [...self::FILES, 'sdk_text.h', 'string.hpp', 'scpp/string.hpp', 'scpp/string/type.hpp', 'scpp/conversions.hpp'] : self::FILES;
	}

	/** @param array<string,string> $files @return array<string,mixed> */
	public static function description(array $files, bool $text = false): array
	{
		$api = ['schema'=>1, 'profile'=>'scalar-bootstrap', 'module'=>'runtime', 'target'=>library_package::target(),
			'supplies'=>['entry', 'integer-output', 'checked-word', 'exact-ownership', 'general-ownership', 'compact-buffers', 'destructor-call'], 'independent'=>self::SERVICES, 'files'=>$files];
		if ($text) {
			$api['supplies'][] = 'canonical-string';
			$api['string'] = Installed_Sdk::contract();
		}
		return $api;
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
	public function validate(structured_unit $unit): void
	{
		if ($unit->algorithms || $unit->operations || $unit->descriptors) self::missing('generic storage');
		foreach ($unit->symbols as $symbol) {
			if ($symbol instanceof lowered_constant && $symbol->backing_bytes === null) continue;
			if ($symbol instanceof structured_record_symbol) {
				$this->layouts($symbol->layouts + [$symbol->layout->name => $symbol->layout]);
				continue;
			}
			if ($symbol instanceof lowered_destructor) {
				$this->layouts($symbol->receiver_layouts);
				if ($symbol->callable) $this->signature($symbol->callable, $symbol->receiver_layouts);
				if (!$this->text && array_any($symbol->outputs, static fn($out) => !$out instanceof lowered_drop_field)) self::missing('text output');
				continue;
			}
			if (!$symbol instanceof structured_function_symbol || !isset($symbol->body)) self::missing($symbol::class);
			$body = $symbol->body;
			$this->signature($body->signature, $body->layouts);
			foreach ($body->signatures as $callee) $this->signature($callee, $body->layouts);
			$this->layouts($body->layouts);
			if ($body->closures || $body->globals || array_diff_key($body->owned_layouts, $body->layouts)) self::missing('managed storage');
			foreach ($body->places as $place) {
				if ($place->sparse) self::missing('sparse storage');
				$this->storage($place->type, $body->layouts, $place->buffer);
			}
			$this->steps($body->instructions, $body->layouts);
		}
	}

	/** The lowered layout table already contains the transitive inline closure.
	 * Indirect owner references terminate traversal, including recursive records.
	 * @param array<string,lowered_layout> $layouts
	 */
	private function layouts(array $layouts): void
	{
		foreach ($layouts as $layout) {
			if ($layout->provider || $layout->union_words || $layout->optional_payload !== null) self::missing($layout->name);
			foreach ($layout->fields as $field => $kind) {
				if ($layout->sparse_field($field)) self::missing('sparse storage');
				$this->storage($kind, $layouts, $layout->buffer_slot($field), "$layout->name.$field");
			}
		}
	}

	/** Check the physical slot, including member-only operations with no explicit load. */
	private function storage(string $kind, array $layouts, ?string $buffer, string $field = ''): void
	{
		if ($buffer !== null) {
			$element = compact_buffer::child($buffer);
			if ($kind === 'sequence' && (compact_buffer::trivial($element) || in_array($element, ['shared', 'weak'], true) || isset($layouts[$element]))) return;
			$kind = "buffer<$element>";
		} elseif (($this->text && $kind === 'string') || isset($layouts[$kind]) || in_array($kind, ['i64', 'u8', 'shared', 'weak', 'unique'], true)) return;
		self::missing($field === '' ? $kind : "managed record fields ($field requires $kind)");
	}

	/** An unused parameter can still require an unavailable header or physical ABI. */
	private function signature(scalar_signature $signature, array $layouts): void
	{
		$this->storage($signature->output, $layouts, $signature->buffers['result'] ?? null);
		foreach ($signature->parameter_types as $index => $storage) {
			$this->storage($storage, $layouts, $signature->buffers[$index] ?? null);
		}
		if ($signature->async || $signature->callbacks || $signature->native_headers
			|| $signature->variadic !== null || $signature->shared) self::missing("signature of $signature->name");
	}

	/** @param list<object> $steps */
	private function steps(array $steps, array $layouts): void
	{
		foreach ($steps as $step) {
			if ($step instanceof lowered_cleanup_edge) {
				if ($step->unwind) self::missing('exception handler');
				$step = $step->step;
			}
			if ($this->text && ($step instanceof lowered_string_init || $step instanceof lowered_string_result
				|| $step instanceof lowered_string_bytes || $step instanceof lowered_string_transfer
				|| $step instanceof lowered_string_echo || $step instanceof lowered_output || $step instanceof lowered_literal_comparison)) continue;
			if ($step instanceof lowered_projection) {
				$this->storage($step->result->type, $layouts, $step->layout->buffer_slot($step->field));
				continue;
			}
			if ($step instanceof lowered_owner_write || $step instanceof lowered_owner_require || $step instanceof lowered_owner_constructed
				|| $step instanceof lowered_record_begin || $step instanceof lowered_member_init || $step instanceof lowered_empty_field) continue;
			if ($step instanceof lowered_cleanup_local) {
				$drop = $step->destructor;
				if ($this->text && ($drop === inline_member_reset::text || ($drop instanceof native_destructor && $step->receiver->type === 'string'))) continue;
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
				$this->storage($place->type, $layouts, $place->buffer);
				continue;
			}
			if ($step instanceof structured_region) {
				$this->steps($step->steps, $layouts);
				continue;
			}
			if ($step instanceof structured_if || $step instanceof structured_for) {
				if ($step instanceof structured_if) $this->steps([$step->test], $layouts);
				$this->steps($step->body, $layouts);
				continue;
			}
			if ($step instanceof structured_logical) {
				$this->steps($step->left, $layouts);
				$this->steps($step->right, $layouts);
				continue;
			}
			if ($step instanceof scalar_instruction) {
				if ($step->callee !== null) $this->signature($step->callee, $layouts);
				if ($this->text && in_array($step->op, [scalar_opcode::string_at, scalar_opcode::string_set,
					scalar_opcode::string_size, scalar_opcode::string_compare], true)) continue;
				if ($this->text && $step->op === scalar_opcode::checked_integer
					&& $step->arguments[1] === 8 && !$step->arguments[2]) continue;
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
