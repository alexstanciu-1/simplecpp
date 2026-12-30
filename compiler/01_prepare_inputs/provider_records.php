<?php

declare(strict_types=1);
namespace scpp\compiler;

/** A handle-free provider record published in the bundle cache. */
interface provider_cache_record
{
	public function write_fields(provider_field_writer $out): void;
}

/** Ordered protocol-v1 object consumed by the JSON frame and the generation fingerprint. */
final class provider_field_writer
{
	/** PROPERTIES */
	/** @var mixed[] */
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

	public function offset(string $key, int $value /** uint32 */): void
	{
		$this->fields[$key] = $value;
	}

	/** @param int[] $values */
	public function offsets(string $key, array $values /** list<uint32> */): void
	{
		$this->fields[$key] = $values;
	}

	/** @param provider_saved_syntax[] $rows */
	public function syntax(string $key, array $rows /** array<uint32,provider_saved_syntax> */): void
	{
		$this->fields[$key] = array_map(self::record(...), $rows);
	}

	/** @param provider_saved_block[] $rows */
	public function blocks(string $key, array $rows /** array<string,provider_saved_block> */): void
	{
		$this->fields[$key] = array_map(self::record(...), $rows);
	}

	/** @param provider_generated_site[] $rows */
	public function sites(string $key, array $rows /** array<string,provider_generated_site> */): void
	{
		$this->fields[$key] = array_map(self::record(...), $rows);
	}

	/** STATIC METHODS */
	/** Preserve the same provider identity and source keys in either backend's disk cache.
	 * @param array<string,array<string,provider_source_cache>> $sites
	 * @return array<string,array<string,array<string,mixed>>>
	 */
	public static function sources(array $sites /** array<string,array<string,provider_source_cache>> */): array /** array<string,array<string,array<string,mixed>>> */
	{
		$rows = [];
		foreach ($sites as $identity => $files) {
			$rows[$identity] = array_map(self::record(...), $files);
		}
		return $rows;
	}

	/**
	 * Materialize one object at the bundle boundary.
	 *
	 * @return mixed[]
	 */
	public static function record(provider_cache_record $row): array /** array<string,mixed> */
	{
		$out = new self();
		$row->write_fields($out);
		return $out->fields;
	}
}

/** Stable identity and generated function assigned to one occurrence. */
final class provider_site_destination
{
	/** PROPERTIES */
	public private(set) string $site;
	public private(set) string $source;
	public private(set) string $owner;
	public private(set) string $companion;
	public private(set) string $function;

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
	public private(set) string $name;
	public private(set) string $type;
	public private(set) string $capture;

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
	public private(set) provider_site_destination $destination;
	public private(set) ?string $result_property;
	/** @var provider_capture_parameter[] */
	public private(set) array $parameters /** list<provider_capture_parameter> */;
	public private(set) string $return_type;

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

/** Operation-specific wire fields and validated reply at the transport boundary. */
interface provider_operation
{
	public function name(): string;
	public function write_fields(provider_field_writer $out, provider_exchange_request $request): void;
	public function accept(mixed $data, provider_exchange_request $request, string $provider_id): void;
}

/** Source location paired with the operation for one outgoing frame. */
final class provider_exchange_request
{
	public private(set) source_file $source;
	public private(set) int $offset /** uint32 */;
	public private(set) provider_operation $operation;

	public function __construct(source_file $source, int $offset /** uint32 */, provider_operation $operation)
	{
		$this->source = $source;
		$this->offset = $offset;
		$this->operation = $operation;
	}
}

/** Upload source bytes once and validate the acknowledgement envelope. */
final class provider_source_request implements provider_operation
{
	public function name(): string
	{
		return 'source';
	}

	public function write_fields(provider_field_writer $out, provider_exchange_request $request): void
	{
		$out->text('source', $request->source->logical_path ?? $request->source->path);
		$out->text('flavor', $request->source->flavor->value);
		$out->text('text', $request->source->content);
	}

	public function accept(mixed $data, provider_exchange_request $request, string $provider_id): void
	{
	}
}

/** A successful parse supplies the syntax and its process-local handle. */
final class provider_parse_request implements provider_operation
{
	public private(set) ?pipe_syntax $syntax = null;

	public function name(): string
	{
		return 'parse';
	}

	public function write_fields(provider_field_writer $out, provider_exchange_request $request): void
	{
		$out->text('source', $request->source->logical_path ?? $request->source->path);
		$out->offset('opening', $request->offset);
	}

	/** Validate the provider response and capture order before accepting the parsed expression. */
	public function accept(mixed $data, provider_exchange_request $request, string $provider_id): void
	{
		$property = $data['result_property'] ?? null;
		if (!is_int($data['end'] ?? null) || !is_array($data['captures'] ?? null) || !array_is_list($data['captures'])
			|| !is_string($data['handle'] ?? null) || !is_string($data['root_type'] ?? null)
			|| !preg_match('/^[A-Za-z_]\w*(?:\\\\[A-Za-z_]\w*)*$/D',$data['root_type'])
			|| ($property !== null && (!is_string($property) || !preg_match('/^[A-Za-z_]\w*$/D',$property)))) {
			throw new diagnostic($request->source,$request->offset,'Invalid parse result from ' . $provider_id);
		}
		if ($data['end'] <= $request->offset || $data['end'] > strlen($request->source->content) || $request->source->content[$data['end'] - 1] !== '}') {
			throw new diagnostic($request->source,$request->offset,'Provider must consume through its closing brace');
		}
		$previous = $request->offset;
		foreach ($data['captures'] as $at) {
			if (!is_int($at) || $at <= $previous || $at >= $data['end'] - 1 || $at > 0xffffffff) {
				throw new diagnostic($request->source, $request->offset, 'Expected ordered local capture offsets inside provider expression');
			}
			$previous = $at;
		}
		$this->syntax = new pipe_syntax($data['end'],$data['captures'],$data['handle'],$data['root_type'],$property,$request->offset);
	}
}

/** One queued typed generation request and its validated companion body. */
final class provider_generate_request implements provider_operation
{
	/** PROPERTIES */
	private provider_generation_payload $payload;
	private string $handle;
	public private(set) string $body = "";

	/** CONSTRUCTOR */
	public function __construct(provider_generation_payload $payload, string $handle)
	{
		$this->payload = $payload;
		$this->handle = $handle;
	}

	/** METHODS */
	public function name(): string
	{
		return 'generate';
	}

	public function write_fields(provider_field_writer $out, provider_exchange_request $request): void
	{
		$this->payload->write_fields($out);
		$out->text('handle', $this->handle);
	}

	public function accept(mixed $data, provider_exchange_request $request, string $provider_id): void
	{
		if (!is_string($data['body'] ?? null)) throw new diagnostic($request->source, $request->offset, 'Expected generated function body');
		$this->body = $data['body'];
	}
}

/** A generation request awaiting an ordered response from the current process. */
final class provider_pending_generation
{
	public private(set) source_file $source;
	public private(set) int $offset /** uint32 */;
	public private(set) provider_generate_request $request;
	public private(set) provider_site_destination $destination;
	public private(set) string $signature;
	public private(set) string $digest;

	/** Associate an outstanding request with its source location and eventual publication site. */
	public function __construct(source_file $source, int $offset /** uint32 */, provider_generate_request $request, provider_site_destination $destination, string $signature, string $digest)
	{
		$this->source = $source;
		$this->offset = $offset;
		$this->request = $request;
		$this->destination = $destination;
		$this->signature = $signature;
		$this->digest = $digest;
	}
}

/** File-mode parse result with absolute byte offsets. */
final class provider_saved_syntax implements provider_cache_record
{
	/** PROPERTIES */
	public private(set) int $end /** uint32 */;
	/** @var int[] */
	public private(set) array $captures /** list<uint32> */;
	public private(set) string $root_type;
	public private(set) ?string $property;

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
	public function write_fields(provider_field_writer $out): void
	{
		$out->offset('end', $this->end);
		$out->offsets('captures', $this->captures);
		$out->text('root_type', $this->root_type);
		$out->text('property', $this->property);
	}
}

/** Block-mode parse result with capture offsets relative to the opening brace. */
final class provider_saved_block implements provider_cache_record
{
	/** PROPERTIES */
	public private(set) int $length /** uint32 */;
	public private(set) string $prefix;
	/** @var int[] */
	public private(set) array $captures /** list<uint32> */;
	public private(set) string $root_type;
	public private(set) ?string $property;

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
	public function write_fields(provider_field_writer $out): void
	{
		$out->offset('length', $this->length);
		$out->text('prefix', $this->prefix);
		$out->offsets('captures', $this->captures);
		$out->text('root_type', $this->root_type);
		$out->text('property', $this->property);
	}
}

/** Handle-free companion text verified by the generation request digest. */
final class provider_generated_site implements provider_cache_record
{
	public private(set) string $digest;
	public private(set) string $code;

	public function __construct(string $digest, string $code)
	{
		$this->digest = $digest;
		$this->code = $code;
	}

	public function write_fields(provider_field_writer $out): void
	{
		$out->text('digest', $this->digest);
		$out->text('code', $this->code);
	}
}

/** Common generation state of one cached provider source. */
abstract class provider_source_cache implements provider_cache_record
{
	/** @var provider_generated_site[] */
	public array $sites /** array<string,provider_generated_site> */ = [];

	abstract public function write_fields(provider_field_writer $out): void;
}

/** Published file-mode parse and generation records for one source. */
final class provider_file_cache extends provider_source_cache
{
	public private(set) string $digest;
	/** @var provider_saved_syntax[] */
	public array $syntax /** array<uint32,provider_saved_syntax> */ = [];

	public function __construct(string $digest)
	{
		$this->digest = $digest;
	}

	public function write_fields(provider_field_writer $out): void
	{
		$out->text('digest', $this->digest);
		$out->syntax('syntax', $this->syntax);
		$out->sites('sites', $this->sites);
	}
}

/** Published block-mode parse and generation records for one source. */
final class provider_block_cache extends provider_source_cache
{
	public private(set) string $flavor;
	/** @var provider_saved_block[] */
	public array $blocks /** array<string,provider_saved_block> */ = [];

	public function __construct(string $flavor)
	{
		$this->flavor = $flavor;
	}

	public function write_fields(provider_field_writer $out): void
	{
		$out->text('flavor', $this->flavor);
		$out->blocks('blocks', $this->blocks);
		$out->sites('sites', $this->sites);
	}
}

/** Decode handle-free bundle data only for a selected source with a matching digest or flavor. */
final class provider_bundle_reader
{
	/** PROPERTIES */
	/** @var mixed[] */
	private array $sources /** array<string,mixed> */;

	/** CONSTRUCTOR */
	/** @param mixed[] $sources */
	public function __construct(array $sources /** array<string,mixed> */)
	{
		$this->sources = $sources;
	}

	/** METHODS */
	/** Restore valid syntax and generated sites only for a matching file digest. */
	public function file(string $key, string $digest): ?provider_file_cache
	{
		$row = $this->sources[$key] ?? null;
		if (($row['digest'] ?? null) !== $digest || !is_array($row['syntax'] ?? null)) return null;
		$file = new provider_file_cache($digest);
		foreach ($row['syntax'] as $opening => $syntax) {
			if (!is_int($opening) || !is_int($syntax['end'] ?? null) || $syntax['end'] <= $opening
				|| !self::valid_syntax($syntax)) continue;
			$file->syntax[$opening] = new provider_saved_syntax($syntax['end'], $syntax['captures'], $syntax['root_type'], $syntax['property']);
		}
		self::read_sites($file, $row['sites'] ?? null);
		return $file;
	}

	/** Restore block metadata and generated sites for the requested syntax flavor. */
	public function block(string $key, string $flavor): ?provider_block_cache
	{
		$row = $this->sources[$key] ?? null;
		if (($row['flavor'] ?? null) !== $flavor || !is_array($row['blocks'] ?? null)) return null;
		$file = new provider_block_cache($flavor);
		foreach ($row['blocks'] as $id => $block) {
			if (!is_string($id) || !is_int($block['length'] ?? null) || $block['length'] <= 0
				|| !is_string($block['prefix'] ?? null) || !self::valid_syntax($block)) continue;
			$file->blocks[$id] = new provider_saved_block($block['length'], $block['prefix'], $block['captures'], $block['root_type'], $block['property']);
		}
		self::read_sites($file, $row['sites'] ?? null);
		return $file;
	}

	/** STATIC METHODS */
	/** Accept cached syntax only when its types and capture offsets match the wire format. */
	private static function valid_syntax(mixed $row): bool
	{
		if (!is_string($row['root_type'] ?? null) || !array_key_exists('property', $row)
			|| ($row['property'] !== null && !is_string($row['property']))) return false;
		$captures = $row['captures'] ?? null;
		if (!is_array($captures) || !array_is_list($captures)) return false;
		foreach ($captures as $offset) {
			if (!is_int($offset) || $offset < 0 || $offset > 0xffffffff) return false;
		}
		return true;
	}

	/** Retain only cache entries with a named site, digest and generated body. */
	private static function read_sites(provider_source_cache $file, mixed $rows): void
	{
		if (!is_array($rows)) return;
		foreach ($rows as $name => $site) {
			if (is_string($name) && is_string($site['digest'] ?? null) && is_string($site['code'] ?? null)) {
				$file->sites[$name] = new provider_generated_site($site['digest'], $site['code']);
			}
		}
	}
}
