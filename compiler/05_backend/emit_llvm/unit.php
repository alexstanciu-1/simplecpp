<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/function.php';
require_once __DIR__ . '/control.php';
require_once __DIR__ . '/packs.php';
require_once __DIR__ . '/sequences.php';
require_once __DIR__ . '/hashes.php';
require_once __DIR__ . '/owners.php';
require_once __DIR__ . '/generators.php';
require_once __DIR__ . '/tasks.php';

/** Render scalar functions directly as LLVM IR. The native entry bridge supplies the runtime ABI. */
final class Scalar_Llvm
{
	use Llvm_Sequences, Llvm_Hashes;
	use Scalar_Llvm_Function, Scalar_Llvm_Packs, Llvm_Cleanup_Unit, Llvm_Owners, Llvm_Generators, Llvm_Tasks;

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
	/** @var array<string,bool> */
	private array $type_ids = [];
	/** @var array<string,list<string>> */
	private array $type_sets = [];
	/** @var array<string,bool> */
	private array $interface_ids = [];
	/** @var array<string,array<string,scalar_signature>> */
	private array $implementations = [];
	/** @var array<string,lowered_layout> */
	private array $owned_layouts = [];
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
		foreach ($fn->closures as $closure) $this->function($closure);
		foreach ($fn->destructors as $drop) $this->destructor($drop);
		$this->defined[$fn->signature->name] = true;
		if (in_array('pack', $fn->signature->inputs, true)) $this->uses_pack = true;
		$this->called += $fn->signatures;
		$this->layouts += $fn->layouts;
		$this->type_ids += $fn->type_ids;
		$this->type_sets += $fn->type_sets;
		$this->interface_ids += $fn->interface_ids;
		$this->implementations += $fn->implementations;
		$this->owned_layouts += $fn->owned_layouts;
		$this->imports += $fn->globals;
		$this->definitions .= $this->definition($fn);
	}

	/** Emit the concrete layouts and addressable symbols needed by this unit. */
	private function declarations(): string
	{
		$text = '';
		foreach ($this->interface_ids as $name => $_) $text .= "@slot_$name = linkonce_odr constant i8 0\n";
		foreach ($this->implementations as $id => $methods) {
			$entries = [];
			foreach ($methods as $name => $sig) $entries[] = "{ ptr, ptr } { ptr @slot_$name, ptr @fn_$sig->name }";
			$entries[] = '{ ptr, ptr } zeroinitializer';
			$text .= "@methods_$id = linkonce_odr constant [" . count($entries) . ' x { ptr, ptr }] [' . implode(', ', $entries) . "]\n";
		}
		foreach ($this->type_ids as $id => $_) $text .= "@type_$id = linkonce_odr constant i8 0\n";
		foreach ($this->type_sets as $id => $ids) {
			$text .= "@members_$id = linkonce_odr constant [" . (count($ids) + 1) . ' x ptr] [' . implode(', ', array_map(static fn($v) => "ptr @type_$v", $ids)) . ", ptr null]\n";
		}
		foreach ($this->layouts as $layout) {
			$members = array_map(static fn($type) => $type === 'i64' ? 'i64' : (in_array($type, ['shared', 'method'], true) ? 'ptr' : '%' . $type), $layout->fields);
			$text .= "%$layout->name = type { " . implode(', ', $members) . " }\n";
		}
		foreach ($this->owned_layouts as $layout) {
			$text .= "define internal void @destroy_$layout->name(ptr %raw) nounwind {\n";
			if (isset($this->defined_drops[$layout->name])) $text .= "  call void @drop_$layout->name(ptr %raw)\n";
			foreach (array_reverse($layout->fields, true) as $field => $type) {
				if ($type !== 'shared') continue;
				$i = $layout->indices[$field];
				$text .= "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n  call void @scpp_owner_drop_shared(ptr %f$i)\n";
			}
			$text .= "  ret void\n}\n";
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
			$args = self::parameters($callee);
			$imports .= "declare $type @fn_{$callee->name}($args)\n";
		}
		$pack = $this->uses_pack ? self::PACK_DECLARATIONS : '';
		$stack = $this->uses_stack_scopes ? "declare ptr @llvm.stacksave()\ndeclare void @llvm.stackrestore(ptr)\n" : '';
		return $this->task_declarations() . $this->cursor_declarations() . $this->owner_declarations() . $this->declarations() . $this->cleanup_declarations() . $stack . $pack . "declare i64 @scpp_scalar_argc()\ndeclare i32 @scpp_scalar_exit(i64)\n" . $imports . $this->definitions;
	}
}
