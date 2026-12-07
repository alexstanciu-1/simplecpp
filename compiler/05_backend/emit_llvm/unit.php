<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/function.php';
require_once __DIR__ . '/control.php';
require_once __DIR__ . '/packs.php';

/** Render scalar functions directly as LLVM IR. The native entry bridge supplies the runtime ABI. */
final class Scalar_Llvm
{
	use Scalar_Llvm_Function, Scalar_Llvm_Packs, Llvm_Cleanup_Unit;

	/** PROPERTIES */
	/** @var array<string,bool> */
	private array $defined = [];
	/** @var array<string,scalar_signature> */
	private array $called = [];
	private bool $uses_stack_scopes = false;
	private bool $uses_pack = false;
	/** @var array<string,bool> */
	private array $defined_drops = [];
	private string $definitions = '';
	/** @var array<string,lowered_layout> */
	private array $layouts = [];
	/** @var array<string,scalar_place> */
	private array $imports = [];
	/** @var array<string,lowered_global> */
	private array $storage = [];

	/** CONSTRUCTOR */
	public function __construct(private readonly bool $cross_unit = false)
	{
	}

	/** METHODS */
	public function storage(lowered_global $global): void
	{
		$this->storage[$global->name] = $global;
	}

	/** Render one definition and record its direct dependencies. */
	public function function(scalar_function $fn): void
	{
		foreach ($fn->destructors as $drop) $this->destructor($drop);
		$this->defined[$fn->signature->name] = true;
		if (in_array('pack', $fn->signature->inputs, true)) $this->uses_pack = true;
		$this->called += $fn->signatures;
		$this->layouts += $fn->layouts;
		$this->imports += $fn->globals;
		$this->definitions .= $this->definition($fn);
	}

	/** Emit the concrete layouts and addressable symbols needed by this unit. */
	private function declarations(): string
	{
		$text = '';
		foreach ($this->layouts as $layout) {
			$members = array_map(static fn($type) => $type === 'i64' ? 'i64' : '%' . $type, $layout->fields);
			$text .= "%$layout->name = type { " . implode(', ', $members) . " }\n";
		}
		foreach (array_diff_key($this->imports, $this->storage) as $place) $text .= "@$place->name = external global i64\n";
		foreach ($this->storage as $global) $text .= "@$global->name = global i64 $global->initial\n";
		return $text;
	}

	/** Assemble declarations and definitions for this source unit. */
	public function finish(): string
	{
		$imports = '';
		foreach (array_diff_key($this->called, $this->defined) as $callee) {
			$type = self::result_type($callee);
			if (in_array('pack', $callee->inputs, true)) $this->uses_pack = true;
			$args = implode(', ', $callee->parameters('i64 %', 'ptr %', 'ptr %', '%pack %', self::record_parameter(...)));
			$imports .= "declare $type @fn_{$callee->name}($args)\n";
		}
		$pack = $this->uses_pack ? self::PACK_DECLARATIONS : '';
		$stack = $this->uses_stack_scopes ? "declare ptr @llvm.stacksave()\ndeclare void @llvm.stackrestore(ptr)\n" : '';
		return $this->cleanup_declarations() . $this->declarations() . $stack . $pack . "declare i64 @scpp_scalar_argc()\ndeclare i32 @scpp_scalar_exit(i64)\n" . $imports . $this->definitions;
	}
}
