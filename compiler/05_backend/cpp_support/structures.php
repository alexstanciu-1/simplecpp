<?php

declare(strict_types=1);
namespace scpp\compiler;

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

	/** @var Runtime_Requirements[] Dependencies of each retained source, including its private partitions. */
	public private(set) array $requirements /** array<string,Runtime_Requirements> */;

	/** CONSTRUCTOR */
	/**
	 * @param Runtime_Requirements[] $requirements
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
		array $files /** array<string,string> */, array $native_sources /** list<string> */ = [], array $link_inputs /** list<string> */ = [], array $emitted_sources /** list<string> */ = [], string $cpp_namespace = 'App', array $source_adapters /** array<string,list<string>> */ = [], bool $group_async_methods = false, ?string $source_root = null, public private(set) bool $reflection = false, array $partitions /** array<string,cpp_partition> */ = [], public private(set) array $source_namespaces /** array<string,string> */ = [], public private(set) array $native_models /** list<string> */ = [],
		array $requirements /** array<string,Runtime_Requirements> */ = [])
	{
		$this->requirements = $requirements;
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
