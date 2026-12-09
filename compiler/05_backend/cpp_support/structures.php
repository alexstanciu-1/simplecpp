<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Borrowed syntax and canonical types needed by one unit. Both families share the output key namespace. */
final class cpp_declaration_requirements
{
	/** @var array<string,ast_declaration_interface> */
	public private(set) array $syntax = [];
	/** @var array<string,type_definition> */
	public private(set) array $types = [];

	public function syntax(string $key, ast_declaration_interface $declaration): void
	{
		unset($this->types[$key]);
		$this->syntax[$key] = $declaration;
	}

	public function type(string $key, type_definition $type): void
	{
		unset($this->syntax[$key]);
		$this->types[$key] = $type;
	}

	/** @return list<string> Preserve unit-wide lexical ordering across both families. */
	public function ordered_keys(): array
	{
		$keys = array_merge(array_keys($this->syntax), array_keys($this->types));
		sort($keys, \SORT_STRING);
		return $keys;
	}
}

/** Lexical cleanup boundary and optional continue label for a suspended generator loop. */
final class cpp_resume_loop
{
	public private(set) int $scope_depth /** uint32 */;
	public private(set) ?string $update_label;

	public function __construct(int $scope_depth /** uint32 */, ?string $update_label)
	{
		$this->scope_depth = $scope_depth;
		$this->update_label = $update_label;
	}
}

/** A private C++ layout fragment and the namespace used to assemble its preamble. */
final class cpp_scoped_declaration
{
	public private(set) string $scope;
	public private(set) string $declaration;

	public function __construct(string $scope, string $declaration)
	{
		$this->scope = $scope;
		$this->declaration = $declaration;
	}
}

/** Complete candidate bundle; logical source membership is independent of physical output spelling. */
final class cpp_program_output
{
	/** PROPERTIES */
	public private(set) string $entry_path;
	public private(set) string $cpp_namespace;
	public private(set) bool $group_async_methods;
	/** Build-time source root used to calculate the executable-relative installation layout. */
	public private(set) ?string $source_root;
	/** @var string[] Sources rendered during this emission pass, excluding reused text. */
	public private(set) array $emitted_sources /** list<string> */;
	/** @var string[] Prebuilt dependency artifacts, unchecked. */
	public private(set) array $link_inputs /** list<string> */;
	/** @var string[] External native inputs, never generated-output cleanup ownership. */
	public private(set) array $native_sources /** list<string> */;
	/** @var string[] Logical source -> relative C++ path. */
	public private(set) array $source_units /** array<string,string> */;
	/** @var string[] Relative artifact path -> complete text. */
	public private(set) array $files /** array<string,string> */;

	/** @var string[][] Native owning source -> requested adapter header paths; retained text lives in files. */
	public private(set) array $source_adapters /** array<string,list<string>> */;
	/** @var cpp_partition[] Logical sources eligible for promotion or already assigned to native parts. */
	public private(set) array $partitions /** array<string,cpp_partition> */;

	/** CONSTRUCTOR */
	/**
	 * @param string[] $native_models
	 * @param string[] $source_namespaces
	 * @param cpp_partition[] $partitions
	 * @param string[][] $source_adapters
	 * @param string[] $source_units
	 * @param string[] $files
	 * @param string[] $native_sources
	 * @param string[] $emitted_sources
	 * @param string[] $link_inputs
	 */
	public function __construct(string $entry_path, array $source_units /** array<string,string> */,
		array $files /** array<string,string> */, array $native_sources /** list<string> */ = [], array $link_inputs /** list<string> */ = [], array $emitted_sources /** list<string> */ = [], string $cpp_namespace = 'App', array $source_adapters /** array<string,list<string>> */ = [], bool $group_async_methods = false, ?string $source_root = null, public private(set) bool $reflection = false, array $partitions /** array<string,cpp_partition> */ = [], public private(set) array $source_namespaces /** array<string,string> */ = [], public private(set) array $native_models /** list<string> */ = [])
	{
		$this->source_root = $source_root;
		$this->entry_path = $entry_path;
		$this->cpp_namespace = $cpp_namespace;
		$this->group_async_methods = $group_async_methods;
		$this->emitted_sources = $emitted_sources;
		$this->link_inputs = $link_inputs;
		$this->native_sources = $native_sources;
		$this->source_units = $source_units;
		$this->files = $files;
		$this->source_adapters = $source_adapters;
		$this->partitions = $partitions;
	}

	/** METHODS */
	/** Native build inputs exclude generated headers; depfiles track includes. @return string[] */
	public function translation_units(): array /** list<string> */
	{
		return array_values(array_filter(array_keys($this->files), static fn(string $path): bool => str_ends_with($path, '.cpp')));
	}

	/** @return string[] */
	public function headers(): array /** list<string> */
	{
		return array_values(array_filter(array_keys($this->files), static fn(string $path): bool => str_ends_with($path, '.hpp')));
	}
}

/** Source-owned cursor layout published after private lowering; no executable AST retained. */
final class cpp_generator_layout
{
	public private(set) generator_type_definition $cursor;
	public private(set) string $text;
	/** @var bool[] Required public headers. */
	public private(set) array $headers /** array<string,bool> */;
	/** @var type_definition[] Non-owning application type dependencies. */
	public private(set) array $types /** list<type_definition> */;

	/** @param bool[] $headers @param type_definition[] $types */
	public function __construct(generator_type_definition $cursor, string $text, array $headers /** array<string,bool> */, array $types /** list<type_definition> */)
	{
		$this->cursor = $cursor;
		$this->text = $text;
		$this->headers = $headers;
		$this->types = $types;
	}
}

/** Private resume emission state; scope links are non-owning and disappear after one function is lowered. */
final class cpp_resume_context
{
	public int $state /** uint32 */ = 0;
	public int $loop_id /** uint32 */ = 0;
	/** @var ast_resume_scope[] Lexical scopes and suspended traversal resources. */
	public array $scopes /** list<ast_resume_scope> */ = [];
	/** @var cpp_resume_loop[] Nearest loop supplies the scopes to leave and an optional for-update label. */
	public array $loops /** list<cpp_resume_loop> */ = [];
}
