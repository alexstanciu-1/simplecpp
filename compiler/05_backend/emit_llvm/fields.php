<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Only the provider can operate on a live native value or begin its lifetime. */
final class Llvm_Field_Adapter
{
	public function __construct(public private(set) string $type, public private(set) string $operation)
	{
	}

	/** The destination of placement construction is raw, aligned storage. */
	public function body(string $symbol): string
	{
		$type = "scpp::$this->type";
		return match ($this->operation) {
			'range' => "extern \"C\" const scpp::detail::element_layout $symbol = scpp::detail::vector_element_layout<$type>;\n",
			'drop' => '', // Request the common native operations even in a cleanup-only unit.
			'deliver' => "extern \"C\" void $symbol(void* out, $type* source) noexcept { ::new (out) $type(static_cast<$type&&>(*source)); }\n",
			'acquire' => "extern \"C\" void $symbol(void* out, const $type* source) { ::new (out) $type(*source); }\n",
			'stage' => "extern \"C\" void $symbol($type* out, const $type* source) { *out = $type(*source); }\n",
		};
	}
}

/** LLVM owns the live byte. No native call receives the enclosing field wrapper. */
trait Llvm_Fields
{
	/** Address the byte immediately following the provider's published storage. */
	private static function field_flag(string $type, string $address, string $flag): string
	{
		$size = type_registry::NATIVE_STORAGE[$type]['size'];
		return "  $flag = getelementptr i8, ptr $address, i64 $size\n";
	}

	/** Reuse the same provider move constructor for direct returns and field construction. */
	private function field_binding(string $type, string $operation): string
	{
		$name = "scpp_{$type}_slot_$operation";
		$symbol = $operation === 'drop' ? "scpp_{$type}_drop" : $name;
		if (!isset($this->fixed[$symbol])) $this->runtime_calls[$name] ??= new Llvm_Field_Adapter($type, $operation);
		if ($operation !== 'drop') $this->scalar_helpers[$name] = "declare void @$name(ptr, ptr)\n";
		return $name;
	}

	/** Guard only operations whose destination can actually be in either state. */
	private function field_adapter(string $type, string $operation): string
	{
		$name = "scpp_{$type}_slot_$operation";
		if (isset($this->scalar_helpers[$name])) return $name;
		$drop = $operation === 'drop';
		$params = $drop ? 'ptr %out' : 'ptr %out, ptr %source';
		$body = "define internal void @$name($params) {\n"
			. self::field_flag($type, '%out', '%flag')
			. "  %state = load i8, ptr %flag\n  %live = icmp ne i8 %state, 0\n"
			. "  br i1 %live, label %active, label %empty\nactive:\n";
		if ($drop) {
			$this->field_binding($type, 'drop');
			$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr) nounwind\n";
			$body .= "  store i8 0, ptr %flag\n  call void @scpp_{$type}_drop(ptr %out)\n  br label %empty\nempty:\n";
		} else {
			$copy = $operation === 'copy';
			$replace = $copy ? $this->field_binding($type, 'stage') : $this->field_replace($type);
			$construct = $this->field_binding($type, $copy ? 'acquire' : 'deliver');
			$body .= "  call void @$replace(ptr %out, ptr %source)\n  ret void\nempty:\n"
				. "  call void @$construct(ptr %out, ptr %source)\n  store i8 1, ptr %flag\n";
		}
		$this->scalar_helpers[$name] = $body . "  ret void\n}\n";
		return $name;
	}

	/** Commit an already acquired value into a live destination. */
	private function field_replace(string $type): string
	{
		$this->field_binding($type, 'drop');
		$name = "scpp_{$type}_move_replace";
		$this->scalar_helpers[$name] = "declare void @$name(ptr, ptr) nounwind\n";
		return $name;
	}

	/** Publish only on the normal successor of a potentially throwing acquisition.
	 * @param lowered_cleanup_local[] $actions
	 */
	private function field_step(lowered_field_lifetime $step, Llvm_Control $flow, array $actions): string
	{
		$type = $step->slot->type;
		$out = self::operand($step->slot);
		$op = $step->operation;
		if ($op === field_lifetime::copy || $op === field_lifetime::move) {
			$live = $flow->field_live($step->slot->name);
			if ($live === false) $op = $op === field_lifetime::copy ? field_lifetime::copy_new : field_lifetime::move_new;
			elseif ($live && $op === field_lifetime::move) $op = field_lifetime::replace;
		}
		$args = "ptr $out";
		if ($step->source !== null) $args .= ', ptr ' . self::operand($step->source);
		if ($op === field_lifetime::replace) return "  call void @{$this->field_replace($type)}($args)\n";
		if ($op === field_lifetime::reserve || $op === field_lifetime::finish) {
			$flag = '%' . $flow->name('field.live');
			$clear = self::field_flag($type, $out, $flag) . "  store i8 0, ptr $flag\n";
			if ($op === field_lifetime::reserve) return $clear;
			$this->field_binding($type, 'drop');
			$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr) nounwind\n";
			return $clear . "  call void @scpp_{$type}_drop($args)\n";
		}
		$conditional = $op === field_lifetime::copy || $op === field_lifetime::move;
		$name = match ($op) {
			field_lifetime::start => $this->native_field_initializer($type),
			field_lifetime::copy_new => $this->field_binding($type, 'acquire'),
			field_lifetime::move_new => $this->field_binding($type, 'deliver'),
			default => $this->field_adapter($type, $op->name),
		};
		$call = "void @$name($args)";
		$text = $step->may_throw() ? $flow->call($call, '', $actions) : "  call $call nounwind\n";
		if ($step->standalone || $conditional) return $text;
		$flag = '%' . $flow->name('field.live');
		return $text . self::field_flag($type, $out, $flag) . "  store i8 1, ptr $flag\n";
	}
}
