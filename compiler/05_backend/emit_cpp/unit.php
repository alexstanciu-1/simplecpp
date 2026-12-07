<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/function.php';
require_once __DIR__ . '/packs.php';

/** Render the scalar instruction stream as a standalone C++ unit against the existing runtime. */
final class Scalar_Cpp
{
	use Scalar_Cpp_Function, Scalar_Cpp_Packs;

	/** PROPERTIES */
	/** @var array<string,string> */
	private array $declarations = [];
	/** @var array<string,bool> */
	private array $defined_drops = [];
	private string $definitions = '';
	/** @var array<string,lowered_layout> */
	private array $layouts = [];
	/** @var array<string,scalar_place> */
	private array $imports = [];
	/** @var array<string,lowered_global> */
	private array $storage = [];
	private string $cleanup_types = '';
	private bool $uses_repeat = false;
	private bool $uses_output = false;
	private bool $throws = false;
	private bool $uses_pack = false;
	private bool $has_entry = false;
	private bool $uses_arguments = false;

	/** CONSTRUCTOR */
	public function __construct(private readonly bool $cross_unit = false)
	{
	}

	/** METHODS */
	public function destructor(lowered_destructor $drop): void
	{
		if (isset($this->defined_drops[$drop->record])) return;
		$this->defined_drops[$drop->record] = true;
		$this->cleanup_types .= "struct $drop->record {\n    ~$drop->record() noexcept {\n";
		foreach ($drop->outputs as $bytes) $this->cleanup_types .= '        scpp::echo_bytes(' . self::literal($bytes) . ', ' . strlen($bytes) . ");\n";
		$this->cleanup_types .= "    }\n};\n";
	}

	public function storage(lowered_global $global): void
	{
		$this->storage[$global->name] = $global;
	}

	/** Render one definition and record its direct dependencies. */
	public function function(scalar_function $fn): void
	{
		foreach ($fn->destructors as $drop) $this->destructor($drop);
		if (in_array('pack', $fn->signature->inputs, true)) $this->uses_pack = true;
		if ($fn->signature->name === '@entry') $this->has_entry = true;
		foreach ($fn->signatures as $name => $callee) $this->declarations[$name] = self::signature($callee) . ";\n";
		$this->layouts += $fn->layouts;
		$this->imports += $fn->globals;
		$this->definitions .= $this->definition($fn);
	}

	/** Emit the concrete layouts and addressable symbols needed by this unit. */
	private function declarations(): string
	{
		$text = '';
		foreach ($this->layouts as $layout) {
			$text .= "struct $layout->name {\n";
			foreach ($layout->fields as $field => $type) $text .= '    ' . ($type === 'i64' ? 'int64_t' : $type) . " f_$field;\n";
			$text .= "};\n";
		}
		foreach (array_diff_key($this->imports, $this->storage) as $place) $text .= "extern int64_t $place->name;\n";
		foreach ($this->storage as $global) $text .= "int64_t $global->name = " . self::operand($global->initial) . ";\n";
		return $text;
	}

	/** Assemble declarations and definitions for this source unit. */
	public function finish(): string
	{
		$scope = $this->cross_unit ? 'scpp_scalar' : '';
		$entry = $this->cross_unit ? 'scpp_scalar::entry' : 'entry';
		return "#include <scpp/entry.hpp>\n" . ($this->uses_pack ? "#include <scpp/vectors.hpp>\n" : '') . ($this->uses_arguments ? "#include <scpp/cli/argument_count.hpp>\n" : '')
			. ($this->uses_repeat ? "#include <scpp/string.hpp>\n" : '') . ($this->throws ? "#include <scpp/exception.hpp>\n" : '') . ($this->uses_output || $this->cleanup_types !== '' ? "#include <scpp/output.hpp>\n" : '')
			. "SCPP_REQUIRE_ENTRY_TARGET(31);\nnamespace $scope {\n" . $this->cleanup_types . $this->declarations() . implode('', $this->declarations) . $this->definitions
			. "}\n" . ($this->has_entry ? "int main(int argc, char** argv) { return scpp::run_entry_with_exceptions($entry, argc, argv); }\n" : '');
	}

	/** STATIC METHODS */
	/** Encode arbitrary prepared bytes as fixed-width octal escapes. */
	private static function literal(string $bytes): string
	{
		return '"' . preg_replace_callback('/[^a-zA-Z0-9 ._\/-]/s', static fn($m) => sprintf('\\%03o', ord($m[0])), $bytes) . '"';
	}
}
