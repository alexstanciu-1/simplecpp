<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Either partition state publishes its versioned manifest fields. */
interface cpp_partition
{
	/** @return array<string,mixed> */
	public function fields(): array;
}

/** Digest retained until an eligible translation unit changes. */
final readonly class cpp_unsplit_partition implements cpp_partition
{
	public string $digest;

	public function __construct(string $digest)
	{
		$this->digest = $digest;
	}

	/** @return string[] */
	public function fields(): array /** array<string,string> */
	{
		return ['digest' => $this->digest];
	}
}

/** Stable definition groups and output paths for one partitioned source. */
final readonly class cpp_split_partition implements cpp_partition
{
	/** PROPERTIES */
	public string $header;
	/** @var string[] */
	public array $files /** list<string> */;
	/** @var int[] */
	public array $groups /** array<string,uint8> */;
	public ?string $locations;

	/** CONSTRUCTOR */
	/**
	 * @param string[] $files
	 * @param int[] $groups
	 */
	public function __construct(string $header,
		array $files /** list<string> */,
		array $groups /** array<string,uint8> */,
		?string $locations)
	{
		$this->header = $header;
		$this->files = $files;
		$this->groups = $groups;
		$this->locations = $locations;
	}

	/** METHODS */
	/** Translate internal artifact keys for publication exactly once. @param string[] $names */
	public function published(array $names /** array<string,string> */): self
	{
		return new self($names[$this->header], array_map(static fn(string $key): string => $names[$key], $this->files),
			$this->groups, $this->locations === null ? null : $names[$this->locations]);
	}

	/** @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		$row = ['header' => $this->header, 'files' => $this->files, 'groups' => $this->groups];
		if ($this->locations !== null) $row['locations'] = $this->locations;
		return $row;
	}
}

/** Published C++ artifact inventory shared by manifest publication and build reuse. */
final readonly class cpp_published_inventory
{
	/** PROPERTIES */
	public string $format;
	public string $entry;
	/** @var string[] */
	public array $sources /** array<string,string> */;
	/** @var string[] */
	public array $translation_units /** list<string> */;
	/** @var string[] */
	public array $headers /** list<string> */;
	/** @var string[] */
	public array $artifact_names /** array<string,string> */;
	/** @var string[][] */
	public array $shared_preambles /** array<string,list<string>> */;
	/** @var cpp_partition[] */
	public array $partitions /** array<string,cpp_partition> */;
	public ?string $source_root;
	/** @var string[] */
	public array $link_inputs /** list<string> */;
	/** @var string[] */
	public array $native_sources /** list<string> */;

	/** CONSTRUCTOR */
	/**
	 * @param string[] $sources
	 * @param string[] $translation_units
	 * @param string[] $headers
	 * @param string[] $artifact_names
	 * @param string[][] $shared_preambles
	 * @param cpp_partition[] $partitions
	 * @param string[] $link_inputs
	 * @param string[] $native_sources
	 */
	public function __construct(string $format,
		string $entry,
		array $sources /** array<string,string> */,
		array $translation_units /** list<string> */,
		array $headers /** list<string> */,
		array $artifact_names /** array<string,string> */,
		array $shared_preambles /** array<string,list<string>> */,
		array $partitions /** array<string,cpp_partition> */,
		?string $source_root,
		array $link_inputs /** list<string> */,
		array $native_sources /** list<string> */)
	{
		$this->format = $format;
		$this->entry = $entry;
		$this->sources = $sources;
		$this->translation_units = $translation_units;
		$this->headers = $headers;
		$this->artifact_names = $artifact_names;
		$this->shared_preambles = $shared_preambles;
		$this->partitions = $partitions;
		$this->source_root = $source_root;
		$this->link_inputs = $link_inputs;
		$this->native_sources = $native_sources;
	}

	/** METHODS */
	/** @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		$row = ['format' => $this->format, 'entry' => $this->entry, 'sources' => (object)$this->sources,
			'translation_units' => $this->translation_units, 'headers' => $this->headers, 'artifact_names' => $this->artifact_names];
		if ($this->shared_preambles !== []) $row['shared_preambles'] = $this->shared_preambles;
		if ($this->partitions !== []) $row['partitions'] = array_map(
			static fn(cpp_partition $part): array => $part->fields(), $this->partitions);
		if ($this->source_root !== null) $row['source_root'] = $this->source_root;
		if ($this->link_inputs !== []) $row['link_inputs'] = $this->link_inputs;
		if ($this->native_sources !== []) $row['native_sources'] = $this->native_sources;
		return $row;
	}
}

/** Successful build inputs, inventory and artifact stamps used to verify reuse. */
final readonly class cpp_build_reuse_metadata
{
	/** PROPERTIES */
	public string $lowering;
	public project_input_snapshot $inputs;
	public cpp_published_inventory $metadata;
	/** @var file_stat[] */
	public array $artifacts /** array<string,file_stat> */;
	/** @var array[] */
	public array $provider_sites /** array<string,array> */;

	/** CONSTRUCTOR */
	/**
	 * @param file_stat[] $artifacts
	 * @param array[] $provider_sites
	 */
	public function __construct(string $lowering,
		project_input_snapshot $inputs,
		cpp_published_inventory $metadata,
		array $artifacts /** array<string,file_stat> */,
		array $provider_sites /** array<string,array> */)
	{
		$this->lowering = $lowering;
		$this->inputs = $inputs;
		$this->metadata = $metadata;
		$this->artifacts = $artifacts;
		$this->provider_sites = $provider_sites;
	}

	/** METHODS */
	/** @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		$row = ['lowering' => $this->lowering, 'inputs' => $this->inputs->fields(), 'metadata' => $this->metadata->fields(),
			'artifacts' => array_map(static fn(file_stat $stat): array => $stat->fields(), $this->artifacts)];
		if ($this->provider_sites !== []) $row['provider_sites'] = $this->provider_sites;
		return $row;
	}
}
