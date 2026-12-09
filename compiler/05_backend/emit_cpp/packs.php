<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit Cpp operations for scalar variadic packs. */
trait Scalar_Cpp_Packs
{
	/** Render a scalar pack operation using the runtime vector. @param string[] $args */
	private static function pack_instruction(scalar_instruction $step, array $args): string
	{
		switch ($step->op) {
			case scalar_opcode::vector_init:
				$type = $step->arguments[0]->type === 'vector_string' ? 'vector_string' : 'vector_int64';
				return "    scpp::$type $args[0];\n";
			case scalar_opcode::vector_copy:
				$type = $step->arguments[0]->type === 'vector_string' ? 'vector_string' : 'vector_int64';
				return "    scpp::$type $args[0]($args[1]);\n";
			case scalar_opcode::vector_append:
				return "    $args[0].append($args[1]);\n";
			case scalar_opcode::vector_next:
				return "    const bool $step->result = $args[0].iteration_next($args[1], $args[2], $args[3]);\n";
			case scalar_opcode::pack:
				$text = "    scpp::vector_int64 $step->result;\n";
				foreach ($args as $arg) $text .= "    $step->result.append($arg);\n";
				return $text;
			case scalar_opcode::vector_pack:
			case scalar_opcode::pack_copy:
				return "    scpp::vector_int64 $step->result($args[0]);\n";
			case scalar_opcode::vector_read_string:
				return "    scpp::string $args[2] = $args[0].at($args[1]);\n";
			case scalar_opcode::vector_at:
			case scalar_opcode::pack_at:
				return "    [[maybe_unused]] const int64_t $step->result = $args[0].at($args[1]);\n";
			case scalar_opcode::vector_set:
			case scalar_opcode::pack_set:
				return "    $args[0].set($args[1], $args[2]);\n";
			case scalar_opcode::vector_size:
			case scalar_opcode::pack_size:
				return "    const int64_t $step->result = $args[0].size();\n";
		}
		throw new \LogicException('Expected a scalar pack operation');
	}
}
