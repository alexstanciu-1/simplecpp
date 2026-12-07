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
			case scalar_opcode::pack:
				$text = "    scpp::vector_int64 $step->result;\n";
				foreach ($args as $arg) $text .= "    $step->result.append($arg);\n";
				return $text;
			case scalar_opcode::pack_copy:
				return "    scpp::vector_int64 $step->result($args[0]);\n";
			case scalar_opcode::pack_at:
				return "    const int64_t $step->result = $args[0].at($args[1]);\n";
			case scalar_opcode::pack_set:
				return "    $args[0].set($args[1], $args[2]);\n";
			case scalar_opcode::pack_size:
				return "    const int64_t $step->result = $args[0].size();\n";
		}
		throw new \LogicException('Expected a scalar pack operation');
	}
}
