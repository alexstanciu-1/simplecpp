<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit checked result operations and native exception transfers. */
trait Cpp_Errors
{
	/**
	 * Emit construction, inspection or propagation of a lowered error value.
	 * @param string[] $a
	 */
	private function error_instruction(scalar_instruction $step, array $a): string
	{
		$type = $step->arguments[0]->type;
		if ($type === 'pending' && $step->op !== scalar_opcode::pending_matches) {
			$this->module_headers['pending'] = "#include <exception>\n";
		} elseif ($type === 'nullable_string' || ($step->op === scalar_opcode::result_copy_payload && $step->arguments[1]->type === 'nullable_string')) {
			$this->uses_carriers = true;
		} else $this->uses_errors = true;
		$optional = in_array($type, ['optional_sequence', 'optional_owner_hash'], true);
		if ($type === 'optional_sequence') $this->uses_sequences = true;
		if ($type === 'optional_owner_hash') $this->uses_application_hashes = true;
		if ($step->op === scalar_opcode::optional_collection_payload) return "    auto& $step->result = $a[0].value();\n";
		$text = match ($step->op) {
			scalar_opcode::pending_matches => "scpp_ir::matches($a[0], $a[1], $a[2])",
			scalar_opcode::pending_rethrow => "std::rethrow_exception($a[0])",
			scalar_opcode::error_init => $type === 'pending' ? "std::exception_ptr $a[0]{}" : ($optional ? 'scpp_ir::' : 'scpp::') . "$type $a[0]{}",
			scalar_opcode::error_assign => "$a[0] = $a[1]",
			scalar_opcode::error_make => "$a[0] = scpp_ir::make_error($a[1], $a[2], {$this->exception_line($step->arguments[3])}, $a[4])",
			scalar_opcode::error_same => "$a[0].same_identity($a[1])",
			scalar_opcode::error_owner_same => "$a[0].ptr == $a[1].ptr",
			scalar_opcode::error_throw => $this->exception_failure === null ? "scpp::throw_exception($a[0])" : "{$this->exception_failure}(&$a[0])",
			scalar_opcode::error_file => "scpp::string $a[1] = $a[0].get_file()",
			scalar_opcode::error_line => "$a[0].get_line()",
			scalar_opcode::error_present => "$a[0].has_error()",
			scalar_opcode::error_observe => "scpp_ir::observe_error($a[0], $a[1])",
			scalar_opcode::error_lock => "$a[0] = scpp_ir::lock_error($a[1])",
			scalar_opcode::error_message => "scpp::string $a[1] = $a[0].get_message()",
			scalar_opcode::result_success, scalar_opcode::result_failure => $optional ? "$a[0] = $a[1]" : "$a[0] = scpp::{$type}($a[1])",
			scalar_opcode::result_present => "$a[0].has_value()",
			scalar_opcode::result_copy_payload => "$a[0] = $a[1].value()",
			scalar_opcode::result_payload => "$a[0].value()",
			scalar_opcode::result_error => "$a[0] = $a[1].has_value() ? scpp::exception{} : $a[1].error()",
		};
		return '    ' . ($step->result === '' ? '' : "const int64_t $step->result = ") . "$text;\n";
	}
}
