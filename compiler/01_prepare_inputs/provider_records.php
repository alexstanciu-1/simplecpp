<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Ordered protocol-v1 object consumed by the JSON frame and the generation fingerprint. */
final class provider_field_writer
{
	/** PROPERTIES */
	public private(set) array $fields /** array<string,mixed> */ = [];

	/** METHODS */
	public function text(string $key, ?string $value): void
	{
		$this->fields[$key] = $value;
	}

	/** @param provider_capture_parameter[] $rows */
	public function captures(string $key, array $rows /** list<provider_capture_parameter> */): void
	{
		$list = [];
		foreach ($rows as $row) {
			$item = new self();
			$row->write_fields($item);
			$list[] = $item->fields;
		}
		$this->fields[$key] = $list;
	}
}

/** Stable identity and generated function assigned to one occurrence. */
final class provider_site_destination
{
	/** PROPERTIES */
	public readonly string $site;
	public readonly string $source;
	public readonly string $owner;
	public readonly string $companion;
	public readonly string $function;

	/** CONSTRUCTOR */
	public function __construct(string $site, string $source, string $owner, string $companion, string $function)
	{
		$this->site = $site;
		$this->source = $source;
		$this->owner = $owner;
		$this->companion = $companion;
		$this->function = $function;
	}

	/** METHODS */
	/** Emit fields in protocol and fingerprint order. */
	public function write_fields(provider_field_writer $out): void
	{
		$out->text('site', $this->site);
		$out->text('source', $this->source);
		$out->text('owner', $this->owner);
		$out->text('companion', $this->companion);
		$out->text('function', $this->function);
	}
}

/** One capture in provider protocol parameter order. */
final class provider_capture_parameter
{
	public readonly string $name;
	public readonly string $type;
	public readonly string $capture;

	public function __construct(string $name, string $type, string $capture)
	{
		$this->name = $name;
		$this->type = $type;
		$this->capture = $capture;
	}

	/** Emit fields in protocol and fingerprint order. */
	public function write_fields(provider_field_writer $out): void
	{
		$out->text('name', $this->name);
		$out->text('type', $this->type);
		$out->text('capture', $this->capture);
	}
}

/** Typed generation inputs shared by the cache fingerprint and wire request. */
final class provider_generation_payload
{
	/** PROPERTIES */
	public readonly provider_site_destination $destination;
	public readonly ?string $result_property;
	/** @var provider_capture_parameter[] */
	public readonly array $parameters /** list<provider_capture_parameter> */;
	public readonly string $return_type;

	/** CONSTRUCTOR */
	/** @param provider_capture_parameter[] $parameters */
	public function __construct(provider_site_destination $destination, ?string $result_property, array $parameters /** list<provider_capture_parameter> */, string $return_type)
	{
		$this->destination = $destination;
		$this->result_property = $result_property;
		$this->parameters = $parameters;
		$this->return_type = $return_type;
	}

	/** METHODS */
	/** Emit fields in protocol and fingerprint order. */
	public function write_fields(provider_field_writer $out): void
	{
		$this->destination->write_fields($out);
		$out->text('body_flavor', 'php');
		$out->text('result_property', $this->result_property);
		$out->captures('parameters', $this->parameters);
		$out->text('return_type', $this->return_type);
	}
}

/** One queued protocol frame and its host-side diagnostic location. */
final class provider_exchange_request
{
	public readonly source_file $source;
	public readonly int $offset /** uint32 */;
	public readonly string $op;
	/** @var mixed[] */
	public readonly array $fields /** array<string,mixed> */;

	/** @param mixed[] $fields */
	public function __construct(source_file $source, int $offset /** uint32 */, string $op, array $fields /** array<string,mixed> */)
	{
		$this->source = $source;
		$this->offset = $offset;
		$this->op = $op;
		$this->fields = $fields;
	}
}

/** A generation request awaiting an ordered response from the current process. */
final class provider_pending_generation
{
	public readonly provider_exchange_request $request;
	public readonly provider_site_destination $destination;
	public readonly string $signature;
	public readonly string $digest;

	public function __construct(provider_exchange_request $request, provider_site_destination $destination, string $signature, string $digest)
	{
		$this->request = $request;
		$this->destination = $destination;
		$this->signature = $signature;
		$this->digest = $digest;
	}
}

/** File-mode parse result with absolute byte offsets. */
final class provider_saved_syntax
{
	/** PROPERTIES */
	public readonly int $end /** uint32 */;
	/** @var int[] */
	public readonly array $captures /** list<uint32> */;
	public readonly string $root_type;
	public readonly ?string $property;

	/** CONSTRUCTOR */
	/** @param int[] $captures */
	public function __construct(int $end /** uint32 */, array $captures /** list<uint32> */, string $root_type, ?string $property)
	{
		$this->end = $end;
		$this->captures = $captures;
		$this->root_type = $root_type;
		$this->property = $property;
	}

	/** METHODS */
	/** Protocol v1 field names and order. @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		return ['end' => $this->end, 'captures' => $this->captures, 'root_type' => $this->root_type, 'property' => $this->property];
	}
}

/** Block-mode parse result with capture offsets relative to the opening brace. */
final class provider_saved_block
{
	/** PROPERTIES */
	public readonly int $length /** uint32 */;
	public readonly string $prefix;
	/** @var int[] */
	public readonly array $captures /** list<uint32> */;
	public readonly string $root_type;
	public readonly ?string $property;

	/** CONSTRUCTOR */
	/** @param int[] $captures */
	public function __construct(int $length /** uint32 */, string $prefix, array $captures /** list<uint32> */, string $root_type, ?string $property)
	{
		$this->length = $length;
		$this->prefix = $prefix;
		$this->captures = $captures;
		$this->root_type = $root_type;
		$this->property = $property;
	}

	/** METHODS */
	/** Protocol v1 field names and order. @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		return ['length' => $this->length, 'prefix' => $this->prefix, 'captures' => $this->captures, 'root_type' => $this->root_type, 'property' => $this->property];
	}
}

/** Handle-free companion text verified by the generation request digest. */
final class provider_generated_site
{
	public readonly string $digest;
	public readonly string $code;

	public function __construct(string $digest, string $code)
	{
		$this->digest = $digest;
		$this->code = $code;
	}

	/** Protocol v1 field names and order. @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		return ['digest' => $this->digest, 'code' => $this->code];
	}
}

/** Common generation state of one cached provider source. */
abstract class provider_source_cache
{
	/** @var provider_generated_site[] */
	public array $sites /** array<string,provider_generated_site> */ = [];

	/** @return array<string,mixed> Published bundle fields. */
	abstract public function fields(): array;
}

/** Published file-mode parse and generation records for one source. */
final class provider_file_cache extends provider_source_cache
{
	public readonly string $digest;
	/** @var provider_saved_syntax[] */
	public array $syntax /** array<uint32,provider_saved_syntax> */ = [];

	public function __construct(string $digest)
	{
		$this->digest = $digest;
	}

	/** Export the existing bundle layout, including empty maps. @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		return ['digest' => $this->digest, 'syntax' => array_map(static fn(provider_saved_syntax $row): array => $row->fields(), $this->syntax),
			'sites' => array_map(static fn(provider_generated_site $row): array => $row->fields(), $this->sites)];
	}
}

/** Published block-mode parse and generation records for one source. */
final class provider_block_cache extends provider_source_cache
{
	public readonly string $flavor;
	/** @var provider_saved_block[] */
	public array $blocks /** array<string,provider_saved_block> */ = [];

	public function __construct(string $flavor)
	{
		$this->flavor = $flavor;
	}

	/** Export the existing bundle layout, including empty maps. @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		return ['flavor' => $this->flavor, 'blocks' => array_map(static fn(provider_saved_block $row): array => $row->fields(), $this->blocks),
			'sites' => array_map(static fn(provider_generated_site $row): array => $row->fields(), $this->sites)];
	}
}
