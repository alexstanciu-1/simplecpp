<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the LLVM lowering before fingerprinting the compiler inputs. */
final class Llvm_Backend
{
	/** Keep backend selection stable across resident builds and reject misspellings. */
	public static function selected(): bool
	{
		static $fresh = null;
		if ($fresh !== null) return $fresh;
		$selected = match (getenv('SCPP_LLVM_BACKEND')) {
			false, '', 'llvm_try1' => false,
			'fresh' => true,
			default => throw new \RuntimeException('Unknown SCPP_LLVM_BACKEND. Choose llvm_try1 or fresh.'),
		};
		if ($selected) {
			foreach (['layout', 'native_layout', 'interfaces', 'strings', 'vectors', 'record_values', 'record_collection', 'bindings', 'instructions', 'abi', 'lifetime', 'owners', 'handles', 'plan', 'expressions', 'calls', 'control', 'verify', 'inline_owner', 'writer', 'module'] as $file) {
				require_once __DIR__ . '/../llvm/' . $file . '.php';
			}
		}
		return $fresh = $selected;
	}

	public static function unit(ast_file_node $file, Llvm_Module_Inputs $inputs): string
	{
		return self::selected() ? Llvm_Fresh_Module::emit($file, null, $inputs)
			: Llvm_Unit::definitions($file, module_inputs: $inputs);
	}
}

/** Common entry surface for single-file and incremental project clients. */
final class Llvm_Entry
{
	public static function emit(prepared_entry $entry, Llvm_Module_Inputs $inputs = new Llvm_Module_Inputs()): string
	{
		if (!Llvm_Backend::selected()) return Llvm_Try1_Entry::emit($entry, $inputs);
		if ($entry->target->digits !== 31) throw new \RuntimeException('LLVM entry requires a target with 32-bit signed native int');
		return Llvm_Fresh_Module::emit($entry->file, $entry->body()?->statements ?? [], $inputs);
	}
}
