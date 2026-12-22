<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../native/box_export.php';
require_once __DIR__ . '/native_record_layout.php';

/** Bind the synchronous structural export to LLVM's addresses and initialized result. */
final class Llvm_Structural_Export
{
	/** @param array<string,lowered_layout> $layouts */
	public function __construct(private lowered_structural_export $export, private array $layouts)
	{
	}

	public function uses_owners(): bool
	{
		return $this->export->uses_owners();
	}

	public function header(): string
	{
		return $this->export->header;
	}

	/** Generate the native bridge that publishes the result after the borrowed visit completes. */
	public function adapter(): string
	{
		$export = $this->export;
		$symbol = $export->symbol();
		$type = 'scpp::' . $export->destination->type;
		$names = array_keys($export->records);
		if (isset($this->layouts[$export->shape->storage])) $names[] = $export->shape->storage;
		return "namespace {$symbol}_abi {\n" . Llvm_Native_Record_Layout::declarations($names, $this->layouts)
			. Native_Structural_Export::visitors($export, static fn(string $name, string $field) => Llvm_Native_Record_Layout::field_name($field))
			. "extern \"C\" void $symbol($type* out, const void* input) { *out = {$export->encoder}(input, visit_root); }\n}\n";
	}
}
