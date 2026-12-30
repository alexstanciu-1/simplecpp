<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Source spans use bytes; the handle belongs to the provider process which parsed the expression. */
final class pipe_syntax extends provider_syntax
{
	/** @param int[] $captures */
	public function __construct(int $end, array $captures /** list<int> */, public private(set) ?string $handle, public private(set) string $root_type, public private(set) ?string $property, public private(set) int $opening /** uint32 */, public private(set) ?string $block_id = null)
	{
		parent::__construct($end, $captures);
	}
}

/** Synchronous JSON-lines transport to one installed build tool. stderr is inherited separately. */
final class Pipe_Provider implements expression_provider
{
	/** CONSTANTS */
	/** Shortlist candidate lengths; the full block digest decides reuse. */
	private const PREFIX_BYTES = 12;

	/** PROPERTIES */
	private ?process_channel $channel = null;
	private int $sequence = 0;
	/** @var array<string,string> Uploaded sources by logical path. */
	private array $sources /** array<string,string> */ = [];
	/** @var array<string,provider_pending_generation|null> Sites awaiting body generation, keyed by assigned function name. */
	private array $pending_sites /** array<string,provider_pending_generation|null> */ = [];
	/**
	 * This provider retains a handle-free baseline by logical source.
	 *
	 * @var provider_source_cache[]
	 */
	private array $baseline /** array<string,provider_source_cache> */ = [];
	private ?provider_bundle_reader $published = null;
	/** @var array<string,provider_source_cache> Current source identities, syntax metadata and typed bodies. */
	public private(set) array $files /** array<string,provider_source_cache> */ = [];
	public bool $collecting = false;
	/** @var array<string,array<string,array<int,bool>>> Possible saved lengths by source and byte prefix. */
	private array $block_lengths /** array<string,array<string,array<int,bool>>> */ = [];
	/** @var array<string,array<string,array<int,int>>> Duplicate occurrence ranks by file, declaration and call token. */
	private array $block_ranks /** array<string,array<string,array<int,int>>> */ = [];

	/** CONSTRUCTOR */
	public function __construct(private string $executable, private string $provider_id, private string $module_root, public private(set) string $identity, private bool $site_units = false, private bool $block_cache = true, private int $reply_timeout_ms = 60000)
	{
	}

	/** DESTRUCTOR */
	public function __destruct()
	{
		$this->channel?->close();
	}

	/** METHODS */
	/** Send queued frames without waiting between writes. Drain stdout concurrently so large replies cannot block the provider.
	 * @param provider_exchange_request[] $requests */
	private function exchange(array $requests /** list<provider_exchange_request> */): void
	{
		$source = $requests[0]->source;
		$offset = $requests[0]->offset;
		try {
			$channel = $this->channel ??= new process_channel($this->executable, [], $this->module_root);
		} catch (\RuntimeException $error) {
			throw new diagnostic($source, $offset, 'Cannot start provider ' . $this->provider_id . ': ' . $error->getMessage());
		}
		$wire = '';
		$first_id = $this->sequence + 1;
		foreach ($requests as $request) {
			$fields = new provider_field_writer();
			$request->operation->write_fields($fields, $request);
			$wire .= json_encode(['version'=>1,'id'=>++$this->sequence,'op'=>$request->operation->name()] + $fields->fields,\JSON_THROW_ON_ERROR) . "\n";
		}
		$sent = 0;
		$pending = '';
		$received = 0;
		try {
			$channel->renew($this->reply_timeout_ms);
			while ($received < count($requests)) {
				$request = $requests[$received];
				$source = $request->source;
				$offset = $request->offset;
				$chunk = $channel->step($wire, $sent);
				if ($chunk === '') continue;
				if (!str_contains($chunk,"\n")) {
					$pending .= $chunk;
					continue;
				}
				$lines = explode("\n",$chunk);
				$lines[0] = $pending . $lines[0];
				$pending = array_pop($lines);
				foreach ($lines as $line) {
					if (!isset($requests[$received])) throw new diagnostic($source,$offset,'Unexpected extra provider response');
					$request = $requests[$received];
					$source = $request->source;
					$offset = $request->offset;
					$reply = json_decode($line,true);
					if (!is_array($reply) || ($reply['id'] ?? null) !== $first_id + $received || ($reply['version'] ?? null) !== 1) {
						throw new diagnostic($source,$offset,'Invalid provider response: ' . $this->provider_id);
					}
					if (isset($reply['error'])) {
						$error = $reply['error'];
						$position = $error['offset'] ?? $offset;
						throw new diagnostic($source,is_int($position) && $position >= 0 && $position <= strlen($source->content) ? $position : $offset,
							is_string($error['message'] ?? null) ? $error['message'] : 'Invalid provider error');
					}
					$request->operation->accept($reply, $request, $this->provider_id);
					++$received;
					$channel->renew($this->reply_timeout_ms);
				}
			}
			if ($pending !== '' || $sent !== strlen($wire)) throw new diagnostic($source,$offset,'Invalid provider response: ' . $this->provider_id);
		} catch (diagnostic $error) {
			$channel->close();
			throw $error;
		} catch (\RuntimeException $error) {
			$channel->close();
			$reason = $error->getMessage();
			$message = match ($reason) {
				'timed out' => 'Provider request timed out: ' . $this->provider_id . ' ' . $request->operation->name(),
				'worker closed its input' => 'Provider closed its input: ' . $this->provider_id,
				'worker closed its output' => 'Provider closed its output: ' . $this->provider_id,
				default => 'Provider ' . $this->provider_id . ': ' . $reason,
			};
			throw new diagnostic($source, $offset, $message);
		} catch (\Throwable $error) {
			$channel->close();
			throw $error;
		}
	}

	/** @param array<string,provider_source_cache> $files */
	public function restore(array $files /** array<string,provider_source_cache> */, ?provider_bundle_reader $published = null): void
	{
		$this->baseline = $files;
		$this->published = $published;
	}

	/** Match exact source bytes and host flavor before reusing offsets. */
	public function parse(source_file $source, int $opening_brace): provider_syntax
	{
		$key = $source->logical_path ?? $source->path;
		if ($this->block_cache) return $this->parse_block($source,$key,$opening_brace);
		$file = $this->files[$key] ?? null;
		if ($file === null) {
			$digest = self::file_fingerprint($source);
			$this->files[$key] = $file = new provider_file_cache($digest);
			$prior = $this->baseline[$key] ?? $this->published?->file($key, $digest);
			if ($prior instanceof provider_file_cache && $prior->digest === $digest) $this->baseline[$key] = $prior;
			else unset($this->baseline[$key]);
		} elseif (!($file instanceof provider_file_cache)) {
			throw new \LogicException('Provider cache mode changed within one source');
		}
		$saved = $this->baseline[$key]->syntax[$opening_brace] ?? null;
		if ($saved !== null) {
			$file->syntax[$opening_brace] = $saved;
			return new pipe_syntax($saved->end, $saved->captures, null, $saved->root_type, $saved->property, $opening_brace);
		}
		$syntax = $this->parse_remote($source,$opening_brace);
		$file->syntax[$opening_brace] = new provider_saved_syntax($syntax->end, $syntax->captures, $syntax->root_type, $syntax->property);
		return $syntax;
	}

	/** Reuse only a provider-certified complete block. The lexer has already located the current introducer. */
	private function parse_block(source_file $source, string $key, int $opening): pipe_syntax
	{
		$file = $this->files[$key] ?? null;
		if ($file === null) {
			$this->files[$key] = $file = new provider_block_cache($source->flavor->value);
			$prior = $this->baseline[$key] ?? $this->published?->block($key, $source->flavor->value);
			if ($prior instanceof provider_block_cache && $prior->flavor === $source->flavor->value) $this->baseline[$key] = $prior;
			else unset($this->baseline[$key]);
			foreach ($this->baseline[$key]->blocks ?? [] as $saved) {
				$this->block_lengths[$key][$saved->prefix][$saved->length] = true;
			}
		} elseif (!($file instanceof provider_block_cache)) {
			throw new \LogicException('Provider cache mode changed within one source');
		}
		$prefix = bin2hex(substr($source->content,$opening,self::PREFIX_BYTES));
		$lengths = ($this->block_lengths[$key][$prefix] ?? []) + ($this->block_lengths[$key][''] ?? []);
		foreach ($lengths as $length => $_) {
			if ($length > strlen($source->content) - $opening) continue;
			$id = self::block_fingerprint($source, $opening, $length);
			$saved = $this->baseline[$key]->blocks[$id] ?? null;
			if ($saved === null) continue;
			$block = $file->blocks[$id] ??= $saved;
			$captures = array_map(static fn(int $relative): int => $opening + $relative, $block->captures);
			return new pipe_syntax($opening + $block->length, $captures, null, $block->root_type, $block->property, $opening, $id);
		}
		$fresh = $this->parse_remote($source,$opening);
		$length = $fresh->end - $opening;
		$id = self::block_fingerprint($source, $opening, $length);
		$relative = [];
		foreach ($fresh->captures as $at) {
			$relative[] = $at - $opening;
		}
		$file->blocks[$id] = new provider_saved_block($length, $length < self::PREFIX_BYTES ? '' : $prefix,
			$relative, $fresh->root_type, $fresh->property);
		return new pipe_syntax($fresh->end,$fresh->captures,$fresh->handle,$fresh->root_type,$fresh->property,$opening,$id);
	}

	/** Upload a source once, then delegate query boundaries and captures to the remote grammar. */
	private function parse_remote(source_file $source, int $opening_brace): pipe_syntax
	{
		$key = $source->logical_path ?? $source->path;
		if (!isset($this->sources[$key])) {
			$this->exchange([new provider_exchange_request($source, $opening_brace, new provider_source_request())]);
			$this->sources[$key] = $key;
		}
		$request = new provider_parse_request();
		$this->exchange([new provider_exchange_request($source, $opening_brace, $request)]);
		return $request->syntax;
	}

	/** Assign the occurrence within its containing declaration; offsets only order sibling sites. */
	private function destination(ast_provider_call $site): provider_site_destination
	{
		$owner = $site;
		while ($owner->parent !== null && !($owner instanceof ast_function_declaration)) $owner = $owner->parent;
		$declaration = $owner instanceof ast_function_declaration ? $owner->name() : '<entry>';
		$root = $site->lexical_root();
		$key = $site->source()->logical_path ?? $site->source()->path;
		$block = $site->syntax->block_id;
		if ($block !== null) {
			if (!isset($this->block_ranks[$key][$declaration])) {
				$counts = $ranks = [];
				// The implicit entry spans the file; named functions between its statements own their sites.
				$spans = $owner instanceof ast_function_declaration && $owner->is_implicit_entry ? $owner->body()->statements : [$owner];
				foreach ($spans as $span) {
					for ($i = $span->start; $i < $span->end; ++$i) {
						$peer = $root->tokens->expression_blocks[$i] ?? null;
						if (!$peer instanceof pipe_syntax || $peer->block_id === null) continue;
						$group = $root->tokens->text_at($i) . ':' . $peer->block_id;
						$ranks[$i] = $counts[$group] ?? 0;
						$counts[$group] = $ranks[$i] + 1;
					}
				}
				$this->block_ranks[$key][$declaration] = $ranks;
			}
			$ordinal = $this->block_ranks[$key][$declaration][$site->start];
		} else {
			$ordinal = 0;
			foreach ($root->tokens->expression_blocks as $position => $_) {
				if ($position >= $site->start) break;
				if ($position >= $owner->start && $root->tokens->text_at($position) === $site->name) ++$ordinal;
			}
		}
		$id = $this->site_id($key, $declaration, $site->name, $block, $ordinal);
		return new provider_site_destination($id, $key, $declaration, $key . '#generated.phs', 'scpp_expr_' . $id);
	}

	private function site_id(string $source, string $declaration, string $introducer, ?string $block, int $ordinal): string
	{
		$parts = [$source, $declaration, $this->provider_id, $introducer];
		if ($block !== null) $parts[] = $block;
		$parts[] = $ordinal;
		return hash('sha256', serialize($parts));
	}

	public function bind(provider_syntax $syntax, scope $symbols, ast_call_expression $site): string
	{
		return $this->destination($site)->function;
	}

	/** Infer parameters in the host scope. Publish a signature for the discovery pass only. @param string[] $types */
	public function generate(ast_provider_call $site, array $types /** list<string> */, scope $symbols): void
	{
		$slot = $this->destination($site);
		$name = $slot->function;
		$key = 'func:' . $name;
		$existing = $symbols->resolve($key);
		if ($existing !== null && array_key_exists($name,$this->pending_sites)) return;
		if ($existing !== null) throw new diagnostic($site->source(),$site->byte_start(),'Generated function name collision');
		$params = $written = [];
		foreach ($types as $i => $type) {
			$params[] = new provider_capture_parameter('arg' . $i, $type, $site->arguments[$i]->name);
			$written[] = type_registry::scalar_source_spelling($type) . ' $arg' . $i;
		}
		$syntax = $site->syntax;
		$payload = new provider_generation_payload($slot, $syntax->property, $params, $syntax->root_type);
		$writer = new provider_field_writer();
		$payload->write_fields($writer);
		$signature = 'function ' . $name . '(' . implode(',',$written) . '): ' . $syntax->root_type;
		$code = $signature . ' {}';
		$file = (new Source_Frontend())->collect(new source_file($slot->companion,$code,flavor::php),availability:$site->root()->type_availability);
		$decl = $file->declarations[$key] ?? null;
		if (!$decl instanceof ast_function_declaration || count($file->declaration_nodes) !== 1 || $file->main() !== null || $file->diagnostics !== []) {
			throw new diagnostic($site->source(),$site->byte_start(),'Provider must supply one function body');
		}
		$file->scope->parent = $symbols;
		$symbols->publish_entry($key,$decl,true);
		Function_Preparation::signature($decl,$symbols,$decl,null);
		$digest = self::generation_fingerprint($writer->fields, $signature);
		$saved = $this->baseline[$slot->source]->sites[$name] ?? null;
		if ($saved?->digest === $digest) {
			$this->files[$slot->source]->sites[$name] = $saved;
			$this->pending_sites[$name] = null;
			return;
		}
		$handle = $syntax->handle;
		if ($handle === null) {
			$fresh = $this->parse_remote($site->source(),$syntax->opening);
			if ($fresh->end !== $syntax->end || $fresh->captures !== $syntax->captures ||
				$fresh->root_type !== $syntax->root_type || $fresh->property !== $syntax->property) {
				throw new diagnostic($site->source(),$syntax->opening,'Provider parse metadata changed for unchanged inputs');
			}
			$handle = $fresh->handle;
		}
		$this->pending_sites[$name] = new provider_pending_generation(
			$site->source(), $site->byte_start(), new provider_generate_request($payload, $handle), $slot, $signature, $digest);
	}

	/** @param array<string,array<string,string>> $companions */
	private function generate_bodies(array &$companions /** array<string,array<string,string>> */): void
	{
		$pending = array_values(array_filter($this->pending_sites));
		$requests = array_map(static fn(provider_pending_generation $site): provider_exchange_request => new provider_exchange_request($site->source, $site->offset, $site->request), $pending);
		if ($requests !== []) $this->exchange($requests);
		foreach ($pending as $site) {
			$body = $site->request->body;
			$slot = $site->destination;
			$this->files[$slot->source]->sites[$slot->function] = new provider_generated_site($site->digest, $site->signature . " {\n" . $body . "\n}\n");
		}
		foreach ($this->files as $key => $file) {
			foreach ($file->sites as $name => $record) {
				$unit = $this->site_units ? "$key#$name.phs" : $key . '#generated.phs';
				$companions[$unit][$name] = $record->code;
			}
		}
	}

	/** STATIC METHODS */
	private static function file_fingerprint(source_file $source): string
	{
		return hash('sha256', $source->flavor->value . "\0" . $source->content);
	}

	private static function block_fingerprint(source_file $source, int $opening, int $length): string
	{
		return hash('sha256', substr($source->content, $opening, $length));
	}

	/** The provider process handle is assigned after the reusable generation inputs are identified. @param array<string,mixed> $request */
	private static function generation_fingerprint(array $request /** array<string,mixed> */, string $signature): string
	{
		return hash('sha256', serialize([$request, $signature]));
	}

	/** Find a pipe expression without opening the provider or scanning later blocks. */
	public static function has_sites(ast_file_node $file): bool
	{
		foreach ($file->tokens->expression_blocks as $syntax) {
			if ($syntax instanceof pipe_syntax) return true;
		}
		return false;
	}

	/** Discover signatures with ordinary host inference, then parse each companion as one ordinary source. @return array<string,ast_file_node> */
	public static function companions(compilation_session $session, entry_target $target): array /** array<string,ast_file_node> */
	{
		$providers = array_filter($session->entry->expressions->providers,static fn($p): bool => $p instanceof self);
		if ($providers === []) return [];
		$files = $session->files();
		$has_sites = false;
		foreach ($files as $file) {
			if (!self::has_sites($file)) continue;
			$has_sites = true;
			break;
		}
		if (!$has_sites) return [];
		foreach ($providers as $provider) {
			$provider->pending_sites = [];
			$provider->collecting = true;
		}
		try {
			/** @var array<string,ast_file_node> $discovery */
			// Recollect installed declarations with their physical plans. Parsing their
			// signature stubs as source would turn them into empty method bodies.
			$discovery = $session->library_headers ? Library_Record::collect($session) : [];
			foreach (array_diff_key($files, $discovery) as $key => $file) {
				$discovery[$key] = (new Parser($file->tokens,availability:$file->type_availability))->parse();
			}
			Program_Preparation::prepare($session->entry_key(),$discovery,$target);
			$companions = [];
			foreach ($providers as $provider) $provider->generate_bodies($companions);
			$result = [];
			foreach ($companions as $key => $functions) {
				if (isset($files[$key])) throw new \RuntimeException('Companion path collides with authored source: ' . $key);
				ksort($functions);
				$file = (new Source_Frontend())->collect(new source_file($key,implode("\n",$functions),flavor::php,$key),availability:$session->type_availability);
				$offset = 0;
				foreach ($functions as $name => $code) {
					$decl = $file->declarations['func:' . $name] ?? null;
					if (!$decl instanceof ast_function_declaration || $decl->byte_start() !== $offset || $decl->byte_end() !== $offset + strlen($code) - 1) {
						throw new diagnostic($file->source(),$offset,'Provider must supply one function body');
					}
					$offset += strlen($code) + 1;
				}
				if ($file->diagnostics !== []) throw $file->diagnostics[0];
				$result[$key] = $file;
			}
			return $result;
		}
		finally {
			foreach ($providers as $provider) {
				$provider->collecting = false;
				$provider->pending_sites = [];
			}
		}
	}
}
