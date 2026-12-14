<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/native_record_layout.php';

/** Supplies a native encoder visitor for an LLVM Result operand. */
final class Llvm_Result_Dump
{
	private lowered_dump $dump;
	/** @var array<string,lowered_layout> */
	private array $layouts;

	/** @param array<string,lowered_layout> $layouts */
	public function __construct(lowered_dump $dump, array $layouts)
	{
		$this->dump = $dump;
		$this->layouts = $layouts;
	}

	/** Reuse the visitor for operands with the same prepared storage and schema. */
	public function symbol(): string
	{
		return 'scpp_dump_result_' . hash('sha256', serialize([$this->dump->shape, $this->dump->records]));
	}

	public function adapter(string $symbol): string
	{
		require_once __DIR__ . '/../emit_cpp/unit.php';
		return (new Scalar_Cpp())->finish_result_dump_adapter($this->dump, $this->layouts, $symbol);
	}
}
