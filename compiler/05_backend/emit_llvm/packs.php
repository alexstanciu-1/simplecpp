<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit Llvm operations for scalar variadic packs. */
trait Scalar_Llvm_Packs
{
	private const string PACK_DECLARATIONS = "%pack = type { ptr, i64 }\ndeclare ptr @scpp_scalar_element(ptr, i64, i64)\ndeclare void @llvm.memcpy.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
	private int $next_access = 0;

	/** Named pack values carry an address and count. The caller owns the temporary array through the call. @param lowered_cleanup_local[] $actions */
	private function pack_instruction(scalar_instruction $step, Llvm_Control $flow, array $actions): string
	{
		$id = $step->result;
		$args = array_map(self::operand(...), $step->arguments);
		if ($step->op === scalar_opcode::pack_size) return "  %$id = extractvalue %pack $args[0], 1\n";
		if ($step->op === scalar_opcode::pack_at || $step->op === scalar_opcode::pack_set) {
			$id = 'access' . $this->next_access++;
			$text = "  %$id.data = extractvalue %pack $args[0], 0\n  %$id.size = extractvalue %pack $args[0], 1\n"
				. $flow->call("ptr @scpp_scalar_element(ptr %$id.data, i64 %$id.size, i64 $args[1])", "$id.ptr", $actions);
			return $text . ($step->op === scalar_opcode::pack_set ? "  store i64 $args[2], ptr %$id.ptr\n" : "  %$step->result = load i64, ptr %$id.ptr\n");
		}
		if ($step->op === scalar_opcode::pack_copy) {
			$count = "%$id.size";
			$text = "  %$id.src = extractvalue %pack $args[0], 0\n  $count = extractvalue %pack $args[0], 1\n"
				. "  %$id.data = alloca i64, i64 $count\n  %$id.bytes = mul i64 $count, 8\n"
				. "  call void @llvm.memcpy.p0.p0.i64(ptr %$id.data, ptr %$id.src, i64 %$id.bytes, i1 false)\n";
		} else {
			$count = count($args);
			$text = "  %$id.data = alloca i64, i64 $count\n";
			foreach ($args as $i => $value) {
				$text .= "  %$id.$i = getelementptr i64, ptr %$id.data, i64 $i\n  store i64 $value, ptr %$id.$i\n";
			}
		}
		return $text . "  %$id.base = insertvalue %pack poison, ptr %$id.data, 0\n  %$id = insertvalue %pack %$id.base, i64 $count, 1\n";
	}
}
