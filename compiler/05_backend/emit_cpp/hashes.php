<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit operations over the two native integer-value hash specializations. */
trait Cpp_Hashes
{
	private static function needs_hash_aliases(string $kind): bool
	{
		return !lowered_weak_hash::uses_storage($kind)
			&& in_array($kind, [...lowered_layout::APPLICATION_HASH_MEMBERS, 'hash_record', 'hash_record_string'], true);
	}

	/**
	 * Emit the runtime operation for the table's lowered key and value representation.
	 * @param string[] $args
	 */
	private function hash_instruction(scalar_instruction $step, array $args): string
	{
		$kind = $step->arguments[0]->type;
		$table = $this->record_tables[$kind] ?? null;
		$weak = lowered_weak_hash::tryFrom($kind);
		$optional_word = lowered_optional_word_table::tryFrom($kind);
		$storage = lowered_hash_storage::tryFrom($kind);
		$type = $table?->name ?? $optional_word?->native_type() ?? $storage?->native_optional_table() ?? ($weak !== null ? self::result_type($kind) : match ($kind) {
			'hash_integer_optional_text' => 'scpp_ir::integer_optional_text_hash',
			'hash_string_vector_string' => 'scpp_ir::string_text_vector_hash', 'hash_nested_string' => 'scpp_ir::string_keyed_hash_table', 'hash_nested_integer' => 'scpp_ir::integer_keyed_hash_table', 'hash_string_integer_table_map' => 'scpp_ir::string_integer_table_map', 'hash_string_text_table' => 'scpp_ir::string_text_table', 'hash_optional_text' => 'scpp_ir::optional_text_hash', 'hash_optional_text_table' => 'scpp_ir::optional_text_table', 'hash_string_observer_table' => 'scpp_ir::string_observer_table', 'hash_string_integer_owner_table' => 'scpp_ir::string_integer_owner_table', 'hash_integer_observer_table' => 'scpp_ir::integer_observer_table', 'hash_integer_grouped_owner_table' => 'scpp_ir::integer_grouped_owner_table', 'hash_integer_name_owner_table' => 'scpp_ir::integer_name_owner_table', 'hash_integer_flag_table' => 'scpp_ir::integer_flag_table', 'weak_identity_flags' => 'scpp_ir::weak_identity_flags', 'weak_identity_owners' => 'scpp_ir::weak_identity_owners', 'hash_string_owner_table' => 'scpp_ir::string_owner_table', 'hash_string_vector_table' => 'scpp_ir::string_vector_table', 'hash_integer_sequence' => 'scpp_ir::integer_sequence_hash', 'hash_string_sequence' => 'scpp_ir::string_sequence_hash', 'hash_string_vector' => 'scpp_ir::string_vector_hash', 'hash_identity_owner' => 'scpp_ir::identity_owner_hash', 'hash_integer_owner' => 'scpp_ir::integer_owner_hash', 'hash_callable' => 'scpp_ir::callable_hash', 'hash_nested' => 'scpp_ir::nested_hash', 'hash_owner' => 'scpp_ir::owner_hash', 'hash_record' => 'scpp_ir::record_hash', 'hash_record_string' => 'scpp_ir::string_record_hash', 'hash_vector' => 'scpp_ir::vector_hash',
			'hash_vector_string_string', 'hash_string_int64', 'hash_string_string' => 'scpp::' . $kind,
			'hash_byte' => 'scpp::hash_uint8_int64', 'hash_string' => 'scpp::hash_int64_string', 'hash_int64' => 'scpp::hash_int64_int64',
		});
		if (!lowered_weak_hash::uses_storage($kind)) {
			$this->uses_hashes = true;
			if ($step->op === scalar_opcode::hash_absent || str_starts_with($type, 'scpp_ir::')) $this->uses_application_hashes = true;
		}
		if ($optional_word !== null) {
			if ($step->op === scalar_opcode::hash_set) $args[2] = "{ $args[2].f_present, $args[2].f_payload }";
			if ($step->op === scalar_opcode::hash_append) $args[1] = "{ $args[1].f_present, $args[1].f_payload }";
			if ($step->op === scalar_opcode::hash_read) {
				return "    { const auto selected = $args[0].at($args[1]); $args[2] = { selected.present, selected.payload }; }\n";
			}
			if ($step->op === scalar_opcode::hash_probe) {
				$value = $step->result . '_value';
				return "    scpp_ir::optional_word $value{};\n"
					. "    [[maybe_unused]] const bool $step->result = $args[0].probe($args[1], &$value);\n"
					. "    $args[2] = { $value.present, $value.payload };\n";
			}
		}
		if (lowered_weak_hash::uses_storage($kind)) $this->uses_weak_hashes = true;
		if ($step->op === scalar_opcode::hash_begin_live) return "    auto $args[1] = scpp_ir::open_identity_cursor($args[0]);\n";
		if ($step->op === scalar_opcode::hash_next_live) {
			$key = isset($args[3]) ? "&$args[3]" : 'nullptr';
			return "    const bool $step->result = scpp_ir::next_identity($args[0], $args[1], $args[2], $key);\n";
		}
		if (in_array($kind, ['weak_identity_flags', 'weak_identity_owners'], true) && isset($args[1])) {
			$args[1] = "scpp_ir::strong_key($args[1])";
			if ($step->op === scalar_opcode::hash_read) return "    scpp_ir::publish_hash_key($args[2], $args[0].get($args[1]));\n";
			if ($step->op === scalar_opcode::hash_at) return "    const bool $step->result = $args[0].get($args[1]);\n";
			if ($step->op === scalar_opcode::hash_set) {
				if ($kind === 'weak_identity_owners') $args[2] = "scpp_ir::strong_key($args[2])";
				return "    $args[0].put($args[1], $args[2]);\n";
			}
		}
		if (($weak?->key_slot() === 'shared' || in_array($kind, ['hash_owner', 'hash_identity_owner'], true))
			&& in_array($step->op, [scalar_opcode::hash_lock, scalar_opcode::hash_absent, scalar_opcode::hash_read, scalar_opcode::hash_probe, scalar_opcode::hash_has, scalar_opcode::hash_at, scalar_opcode::hash_set, scalar_opcode::hash_remove], true))
			$args[1] = "scpp_ir::strong_key($args[1])";
		if ($weak !== null && $step->op === scalar_opcode::hash_read) return "    $args[0].read_value($args[1], $args[2]);\n";
		if ($kind === 'hash_byte' && $step->op === scalar_opcode::hash_set) $args[2] = "static_cast<scpp::uint8>($args[2])";
		if ($kind === 'hash_byte' && $step->op === scalar_opcode::hash_append) $args[1] = "static_cast<scpp::uint8>($args[1])";
		if ($kind === 'hash_record' && $step->op === scalar_opcode::hash_append) $args[1] = "scpp_ir::record_bytes(&$args[1], sizeof($args[1]))";
		if ($kind === 'hash_string_vector_table' && $step->op === scalar_opcode::hash_read) return "    $args[2] = scpp_ir::string_vector_hash($args[0].at($args[1]));\n";
		if (in_array($kind, ['hash_integer_sequence', 'hash_string_sequence'], true) && $step->op === scalar_opcode::hash_read) return "    $args[2] = scpp_ir::sequence($args[0].at($args[1]));\n";
		$entry_lifetime = $storage?->entry_lifetime();
		if ($entry_lifetime === builtin_drop::shared && $step->op === scalar_opcode::hash_read) return "    scpp_ir::publish_hash_key($args[2], $args[0].at($args[1]));\n";
		if ($entry_lifetime === builtin_drop::shared && $step->op === scalar_opcode::hash_set) $args[2] = "scpp_ir::strong_key($args[2])";
		if (in_array($kind, ['hash_record', 'hash_record_string'], true) && in_array($step->op, [scalar_opcode::hash_insert_record, scalar_opcode::hash_set], true)) {
			$drop = $step->record_drop === null ? 'nullptr' : 'cleanup_' . $step->record_drop->record . '::drop';
			if ($step->op === scalar_opcode::hash_insert_record) return "    $args[0].insert_record($args[1], &$args[2], sizeof($args[2]), $drop);\n";
			return "    $args[0].set_record($args[1], &$args[2], sizeof($args[2]), $drop);\n";
		}
		if ($table !== null && $step->op === scalar_opcode::hash_read) return $table->optional
			? "    $args[0].at($args[1]).copy_into($args[2]);\n" : "    $args[0].read_value($args[1], $args[2]);\n";
		if ($table?->optional && $step->op === scalar_opcode::hash_set) return "    $args[0].set_optional_value($args[1], $args[2]);\n";
		if ($table !== null && $table->authored_drop) {
			if ($step->op === scalar_opcode::hash_insert_record) return "    $args[0].insert_value($args[1], $args[2]);\n";
			if ($step->op === scalar_opcode::hash_set) return "    $args[0].set_value($args[1], $args[2]);\n";
		}
		$key_slot = $optional_word?->key_slot() ?? $storage?->native_optional_key()?->value ?? $weak?->key_slot() ?? $storage?->nested_key();
		if ($step->op === scalar_opcode::hash_select) {
			if ($table === null && !str_starts_with($type, 'scpp_ir::')) {
				return "    const bool $step->result = $args[0].iteration_next_key($args[1], $args[2], $args[3]);\n";
			}
			$key_type = $key_slot === 'string' ? 'scpp::string' : match ($table?->kind->value ?? $kind) {
				'hash_owner', 'hash_identity_owner', 'hash_weak_owner', 'hash_live_weak_owner' => 'scpp::application_control*', 'hash_callable', 'hash_optional_text', 'hash_record_string' => 'scpp::string', default => 'int64_t'
			};
			$key = isset($args[3]) ? "&$args[3]" : "static_cast<$key_type*>(nullptr)";
			return "    const bool $step->result = $args[0].select($args[1], $args[2], $key);\n";
		}
		if ((str_starts_with($type, 'scpp_ir::') || $table !== null) && in_array($step->op, [scalar_opcode::hash_next, scalar_opcode::hash_next_value], true)) {
			$key_type = $key_slot === 'string' ? 'scpp::string' : match ($table?->kind->value ?? $kind) {
				'hash_owner', 'hash_identity_owner', 'hash_weak_owner', 'hash_live_weak_owner' => 'scpp::application_control*', 'hash_callable', 'hash_optional_text', 'hash_record_string' => 'scpp::string', default => 'int64_t'
			};
			$key = $step->op === scalar_opcode::hash_next ? "&$args[3]" : "static_cast<$key_type*>(nullptr)";
			$out = end($args);
			return "    const bool $step->result = $args[0].advance($args[1], $args[2], $key, &$out);\n";
		}
		return match ($step->op) {
			scalar_opcode::hash_prune => "    [[maybe_unused]] const int64_t $step->result = $args[0].prune_expired();\n",
			scalar_opcode::hash_lock => "    $args[0].lock_entry($args[1], $args[2]);\n",
			scalar_opcode::hash_append => "    $args[0].append($args[1]);\n",
			scalar_opcode::hash_probe => "    [[maybe_unused]] const bool $step->result = $args[0].probe($args[1], &$args[2]);\n",
			scalar_opcode::hash_reserve => "    $args[0].reserve($args[1]);\n",
			scalar_opcode::hash_take => "    $args[0].take($args[1]);\n",
			scalar_opcode::hash_init => "    $type $args[0];\n",
			scalar_opcode::hash_copy => "    $type $args[0]($args[1]);\n",
			scalar_opcode::hash_absent => "    scpp_ir::require_absent($args[0], $args[1]);\n",
			scalar_opcode::hash_set, scalar_opcode::hash_insert_record => "    $args[0].set($args[1], $args[2]);\n",
			scalar_opcode::hash_has => "    const bool $step->result = $args[0].has($args[1]);\n",
			scalar_opcode::hash_has_value => "    const bool $step->result = $args[0].has_value($args[1]);\n",
			scalar_opcode::hash_at => "    [[maybe_unused]] const int64_t $step->result = $args[0].at($args[1]);\n",
			scalar_opcode::hash_remove => "    [[maybe_unused]] const bool $step->result = $args[0].remove($args[1]);\n",
			scalar_opcode::hash_size => "    const int64_t $step->result = $args[0].size();\n",
			scalar_opcode::hash_read => in_array($kind, ['hash_record', 'hash_record_string'], true)
				? "    __builtin_memcpy(&$args[2], $args[0].at($args[1]).data, sizeof($args[2]));\n"
				: "    $args[2] = $args[0].at($args[1]);\n",
			scalar_opcode::hash_limit => "    const int64_t $step->result = $args[0].iteration_limit();\n",
			scalar_opcode::hash_next_value => "    const bool $step->result = $args[0].iteration_next($args[1], $args[2], $args[3]);\n",
			scalar_opcode::hash_next => "    const bool $step->result = $args[0].iteration_next($args[1], $args[2], $args[3], $args[4]);\n",
		};
	}
}
