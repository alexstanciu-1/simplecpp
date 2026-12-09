<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../native/box_export.php';
require_once __DIR__ . '/native_record_layout.php';

/** Bind the synchronous structural export to LLVM's addresses and initialized box result. */
final readonly class Llvm_Box_Export
{
	/** @param array<string,lowered_layout> $layouts */
	public function __construct(private lowered_box_export $export, private array $layouts)
	{
	}

	/** Generate the native bridge that publishes a box after the borrowed visit completes. */
	public function adapter(): string
	{
		$export = $this->export;
		$symbol = $export->symbol();
		$type = 'scpp::' . $export->destination->type;
		return "namespace {$symbol}_abi {\n" . Llvm_Native_Record_Layout::declarations(array_keys($export->records), $this->layouts)
			. Native_Box_Export::visitors($export, static fn(string $name, string $field) => 'f_' . $field)
			. "extern \"C\" void $symbol($type* out, const void* input) { *out = $type::from_record(input, visit_root); }\n}\n";
	}
}
