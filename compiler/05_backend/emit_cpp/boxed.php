<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit operations over the runtime's concrete mixed and dynamic storage. */
trait Cpp_Boxes
{
	/**
	 * Emit the runtime operation for a boxed operand, retaining its concrete value kind.
	 * @param string[] $args
	 */
	private function box_instruction(scalar_instruction $step, array $args): string
	{
		$type = $step->arguments[0]->type;
		$this->box_types[$type] = true;
		$rhs = match ($step->op) {
			scalar_opcode::box_append => "$args[0].append(scpp::$type::from_integer($args[1]))",
			scalar_opcode::box_size => "const int64_t $step->result = $args[0].container_size()",
			scalar_opcode::box_has_index => "const int64_t $step->result = $args[0].source_has($args[1])",
			scalar_opcode::box_floating => "scpp::$type $args[0] = scpp::$type::from_floating(__builtin_bit_cast(double, static_cast<int64_t>($args[1])))",
			scalar_opcode::box_lookup, scalar_opcode::box_lookup_index => "scpp::$type $args[2] = $args[0].source_read(scpp::boxed_key($args[1]))",
			scalar_opcode::box_to_string => "scpp::string $args[1] = scpp::boxed_{$type}_explicit_cast_string($args[0])",
			scalar_opcode::box_assign => "$args[0] = $args[1]",
			scalar_opcode::box_null => "scpp::$type $args[0]{}",
			scalar_opcode::box_boolean => "scpp::$type $args[0] = scpp::$type::from_boolean($args[1] != 0)",
			scalar_opcode::box_string => "scpp::$type $args[0] = scpp::$type::from_string($args[1])",
			scalar_opcode::box_set_index => "$args[0].source_set(scpp::boxed_key($args[1]), scpp::$type::from_integer($args[2]))",
			scalar_opcode::box_read_index => "const int64_t $step->result = scpp::boxed_{$type}_explicit_cast_int64($args[0].source_read(scpp::boxed_key($args[1])))",
			scalar_opcode::box_container => "scpp::$type $args[0] = scpp::$type::container()",
			scalar_opcode::box_integer => "scpp::$type $args[0] = scpp::$type::from_integer($args[1])",
			scalar_opcode::box_copy => "scpp::$type $args[0] = $args[1]",
			scalar_opcode::box_set => "$args[0].source_set(scpp::boxed_key($args[1]), scpp::$type::from_integer($args[2]))",
			scalar_opcode::box_read => "const int64_t $step->result = scpp::boxed_{$type}_explicit_cast_int64($args[0].source_read(scpp::boxed_key($args[1])))",
			scalar_opcode::box_extract => "const int64_t $step->result = scpp::boxed_{$type}_explicit_cast_int64($args[0])",
		};
		return "    $rhs;\n";
	}
}
