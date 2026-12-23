<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Either partition state publishes its versioned manifest fields. */
interface cpp_partition extends bundle_record
{
}

/** Digest retained until an eligible translation unit changes. */
final class cpp_unsplit_partition implements cpp_partition
{
	public private(set) string $digest;

	public function __construct(string $digest)
	{
		$this->digest = $digest;
	}

	public function fields(bundle_field_writer $out): void
	{
		$out->field('digest', $this->digest);
	}
}

/** Stable definition groups and output paths for one partitioned source. */
final class cpp_split_partition implements cpp_partition
{
	/** PROPERTIES */
	public private(set) string $header;
	/** @var string[] */
	public private(set) array $files /** list<string> */;
	/** @var int[] */
	public private(set) array $groups /** array<string,uint8> */;
	public private(set) ?string $locations;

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

	public function fields(bundle_field_writer $out): void
	{
		$out->field('header', $this->header);
		$out->field('files', $this->files);
		$out->field('groups', $this->groups);
		if ($this->locations !== null) $out->field('locations', $this->locations);
	}
}

/** Published C++ artifact inventory shared by manifest publication and build reuse. */
final class cpp_published_inventory implements bundle_record
{
	/** PROPERTIES */
	public private(set) string $format;
	public private(set) string $entry;
	/** @var string[] */
	public private(set) array $sources /** array<string,string> */;
	/** @var string[] */
	public private(set) array $translation_units /** list<string> */;
	/** @var string[] */
	public private(set) array $headers /** list<string> */;
	/** @var string[] */
	public private(set) array $artifact_names /** array<string,string> */;
	/** @var string[][] */
	public private(set) array $shared_preambles /** array<string,list<string>> */;
	/** @var cpp_partition[] */
	public private(set) array $partitions /** array<string,cpp_partition> */;
	public private(set) ?string $source_root;
	/** @var string[] */
	public private(set) array $link_inputs /** list<string> */;
	/** @var string[] */
	public private(set) array $native_sources /** list<string> */;

	/** CONSTRUCTOR */
	/**
	 * @param string[] $sources
	 * @param string[] $translation_units
	 * @param string[] $headers
	 * @param string[] $artifact_names
	 * @param string[][] $shared_preambles
	 * @param cpp_partition[] $partitions
	 * @param string[] $link_inputs
	 * @param string[] $native_models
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
		array $native_sources /** list<string> */, public private(set) array $native_models /** list<string> */ = [], public private(set) ?string $partition_lowering = null)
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
	/** Publish the partition and artifact inventory for the generated C++ units. */
	public function fields(bundle_field_writer $out): void
	{
		$out->field('format', $this->format);
		$out->field('entry', $this->entry);
		$out->field('sources', (object)$this->sources);
		$out->field('translation_units', $this->translation_units);
		$out->field('headers', $this->headers);
		$out->field('artifact_names', $this->artifact_names);
		if ($this->shared_preambles !== []) $out->field('shared_preambles', $this->shared_preambles);
		if ($this->partitions !== []) $out->field('partitions', array_map(bundle_field_writer::record(...), $this->partitions));
		if ($this->partition_lowering !== null) $out->field('partition_lowering', $this->partition_lowering);
		if ($this->native_models !== []) $out->field('native_models', $this->native_models);
		if ($this->source_root !== null) $out->field('source_root', $this->source_root);
		if ($this->link_inputs !== []) $out->field('link_inputs', $this->link_inputs);
		if ($this->native_sources !== []) $out->field('native_sources', $this->native_sources);
	}
}

/** Successful build inputs, inventory and artifact stamps used to verify reuse. */
final class cpp_build_reuse_metadata implements bundle_record
{
	/** PROPERTIES */
	public private(set) string $lowering;
	public private(set) project_input_snapshot $inputs;
	public private(set) cpp_published_inventory $metadata;
	/** @var file_stat[] */
	public private(set) array $artifacts /** array<string,file_stat> */;
	/** @var array<string,array<string,provider_source_cache>> */
	public private(set) array $provider_sites /** array<string,array<string,provider_source_cache>> */;

	/** CONSTRUCTOR */
	/**
	 * @param file_stat[] $artifacts
	 * @param array<string,array<string,provider_source_cache>> $provider_sites
	 */
	public function __construct(string $lowering,
		project_input_snapshot $inputs,
		cpp_published_inventory $metadata,
		array $artifacts /** array<string,file_stat> */,
		array $provider_sites /** array<string,array<string,provider_source_cache>> */)
	{
		$this->lowering = $lowering;
		$this->inputs = $inputs;
		$this->metadata = $metadata;
		$this->artifacts = $artifacts;
		$this->provider_sites = $provider_sites;
	}

	/** METHODS */
	/** Record the build inputs and artifact stamps required for native reuse. */
	public function fields(bundle_field_writer $out): void
	{
		$out->field('lowering', $this->lowering);
		$out->field('inputs', bundle_field_writer::record($this->inputs));
		$out->field('metadata', bundle_field_writer::record($this->metadata));
		$out->field('artifacts', array_map(static fn(file_stat $stat): array => $stat->fields(), $this->artifacts));
		if ($this->provider_sites !== []) {
			$rows = [];
			foreach ($this->provider_sites as $identity => $files) {
				$rows[$identity] = array_map(provider_field_writer::record(...), $files);
			}
			$out->field('provider_sites', $rows);
		}
	}
}
