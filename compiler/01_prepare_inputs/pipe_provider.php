<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Source spans use bytes; the handle belongs to the provider process which parsed the expression. */
final readonly class pipe_syntax extends provider_syntax
{
	/** @param int[] $captures */
	public function __construct(int $end, array $captures /** list<int> */, ?string $handle, public string $root_type, public ?string $property, public int $opening /** uint32 */, public ?string $block_id = null)
	{
		parent::__construct($end,$captures,$handle);
	}
}

/** Synchronous JSON-lines transport to one installed build tool. stderr is inherited separately. */
final class Pipe_Provider implements expression_provider
{
	/** CONSTANTS */
	/** Shortlist candidate lengths; the full block digest decides reuse. */
	private const PREFIX_BYTES = 12;

	/** PROPERTIES */
	private mixed $process = null;
	/** @var resource[] */
	private array $pipes = [];
	private int $sequence = 0;
	/** @var array<string,string> Uploaded sources by logical path. */
	private array $sources /** array<string,string> */ = [];
	/** @var array<string,provider_pending_generation|null> Sites awaiting body generation, keyed by assigned function name. */
	private array $pending_sites /** array<string,provider_pending_generation|null> */ = [];
	/** Handle-free baseline by logical source. */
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
	public function __construct(private readonly string $executable, private readonly string $provider_id, private readonly string $module_root, public readonly string $identity, private readonly bool $site_units = false, private readonly bool $block_cache = true)
	{
	}

	/** DESTRUCTOR */
	public function __destruct()
	{
		foreach ($this->pipes as $pipe) fclose($pipe);
		if (is_resource($this->process)) {
			proc_terminate($this->process);
			proc_close($this->process);
		}
	}

	/** METHODS */
	/** Send queued frames without waiting between writes. Drain stdout concurrently so large replies cannot block the provider.
	 * @param provider_exchange_request[] $requests @return array[] */
	private function exchange(array $requests /** list<provider_exchange_request> */): array
	{
		$source = $requests[0]->source;
		$offset = $requests[0]->offset;
		if ($this->process === null) {
			$this->process = proc_open([$this->executable],[0 => ['pipe','r'],1 => ['pipe','w'],2 => STDERR],$this->pipes,$this->module_root);
			if (!is_resource($this->process)) throw new diagnostic($source,$offset,'Cannot start provider ' . $this->provider_id);
			foreach ($this->pipes as $pipe) stream_set_blocking($pipe,false);
		}
		$wire = '';
		$first_id = $this->sequence + 1;
		foreach ($requests as $request) {
			$wire .= json_encode(['version'=>1,'id'=>++$this->sequence,'op'=>$request->op] + $request->fields,\JSON_THROW_ON_ERROR) . "\n";
		}
		$sent = 0;
		$pending = '';
		$replies = [];
		$deadline = microtime(true) + 60;
		while (count($replies) < count($requests)) {
			$request = $requests[count($replies)];
			$source = $request->source;
			$offset = $request->offset;
			$read = [$this->pipes[1]];
			$write = $sent < strlen($wire) ? [$this->pipes[0]] : [];
			$except = [];
			$remaining = $deadline - microtime(true);
			if ($remaining <= 0 || !stream_select($read,$write,$except,(int)$remaining,(int)(fmod($remaining,1.0)*1000000))) {
				throw new diagnostic($source,$offset,'Provider request timed out: ' . $this->provider_id . ' ' . $request->op);
			}
			if ($write !== []) {
				$count = @fwrite($this->pipes[0],substr($wire,$sent,65536));
				if ($count === false || $count === 0) throw new diagnostic($source,$offset,'Provider closed its input: ' . $this->provider_id);
				$sent += $count;
			}
			if ($read === []) continue;
			$chunk = fread($this->pipes[1],65536);
			if ($chunk === false || $chunk === '') throw new diagnostic($source,$offset,'Provider closed its output: ' . $this->provider_id);
			if (!str_contains($chunk,"\n")) {
				$pending .= $chunk;
				continue;
			}
			$lines = explode("\n",$chunk);
			$lines[0] = $pending . $lines[0];
			$pending = array_pop($lines);
			foreach ($lines as $line) {
				$index = count($replies);
				if (!isset($requests[$index])) throw new diagnostic($source,$offset,'Unexpected extra provider response');
				$source = $requests[$index]->source;
				$offset = $requests[$index]->offset;
				$reply = json_decode($line,true);
				if (!is_array($reply) || ($reply['id'] ?? null) !== $first_id + $index || ($reply['version'] ?? null) !== 1) {
					throw new diagnostic($source,$offset,'Invalid provider response: ' . $this->provider_id);
				}
				if (isset($reply['error'])) {
					$error = $reply['error'];
					$position = $error['offset'] ?? $offset;
					throw new diagnostic($source,is_int($position) && $position >= 0 && $position <= strlen($source->content) ? $position : $offset,
						is_string($error['message'] ?? null) ? $error['message'] : 'Invalid provider error');
				}
				$replies[] = $reply;
				$deadline = microtime(true) + 60;
			}
		}
		if ($pending !== '' || $sent !== strlen($wire)) throw new diagnostic($source,$offset,'Invalid provider response: ' . $this->provider_id);
		return $replies;
	}

	/** @param mixed[] $fields @return mixed[] */
	private function request(source_file $source, int $offset, string $op, array $fields): array
	{
		return $this->exchange([new provider_exchange_request($source, $offset, $op, $fields)])[0];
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
			if (!is_int($at) || $at <= $opening || $at >= $fresh->end - 1) {
				throw new diagnostic($source,$opening,'Expected ordered local capture offsets inside provider expression');
			}
			$relative[] = $at - $opening;
		}
		$file->blocks[$id] = new provider_saved_block($length, $length < self::PREFIX_BYTES ? '' : $prefix,
			$relative, $fresh->root_type, $fresh->property);
		return new pipe_syntax($fresh->end,$fresh->captures,$fresh->payload,$fresh->root_type,$fresh->property,$opening,$id);
	}

	/** Upload a source once, then delegate query boundaries and captures to the remote grammar. */
	private function parse_remote(source_file $source, int $opening_brace): pipe_syntax
	{
		$key = $source->logical_path ?? $source->path;
		if (!isset($this->sources[$key])) {
			$this->request($source,$opening_brace,'source',['source'=>$key,'flavor'=>$source->flavor->value,'text'=>$source->content]);
			$this->sources[$key] = $key;
		}
		$data = $this->request($source,$opening_brace,'parse',['source'=>$key,'opening'=>$opening_brace]);
		$property = $data['result_property'] ?? null;
		if (!is_int($data['end'] ?? null) || !is_array($data['captures'] ?? null) || !array_is_list($data['captures'])
			|| !is_string($data['handle'] ?? null) || !is_string($data['root_type'] ?? null)
			|| !preg_match('/^[A-Za-z_]\w*(?:\\\\[A-Za-z_]\w*)*$/D',$data['root_type'])
			|| ($property !== null && (!is_string($property) || !preg_match('/^[A-Za-z_]\w*$/D',$property)))) {
			throw new diagnostic($source,$opening_brace,'Invalid parse result from ' . $this->provider_id);
		}
		if ($data['end'] <= $opening_brace || $data['end'] > strlen($source->content) || $source->content[$data['end'] - 1] !== '}') {
			throw new diagnostic($source,$opening_brace,'Provider must consume through its closing brace');
		}
		return new pipe_syntax($data['end'],$data['captures'],$data['handle'],$data['root_type'],$property,$opening_brace);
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
		$handle = $syntax->payload;
		if ($handle === null) {
			$fresh = $this->parse_remote($site->source(),$syntax->opening);
			if ($fresh->end !== $syntax->end || $fresh->captures !== $syntax->captures ||
				$fresh->root_type !== $syntax->root_type || $fresh->property !== $syntax->property) {
				throw new diagnostic($site->source(),$syntax->opening,'Provider parse metadata changed for unchanged inputs');
			}
			$handle = $fresh->payload;
		}
		$writer->text('handle', $handle);
		$this->pending_sites[$name] = new provider_pending_generation(
			new provider_exchange_request($site->source(), $site->byte_start(), 'generate', $writer->fields), $slot, $signature, $digest);
	}

	/** @param array<string,array<string,string>> $companions */
	private function generate_bodies(array &$companions /** array<string,array<string,string>> */): void
	{
		$pending = array_values(array_filter($this->pending_sites));
		$requests = array_map(static fn(provider_pending_generation $site): provider_exchange_request => $site->request, $pending);
		$replies = $requests === [] ? [] : $this->exchange($requests);
		foreach ($pending as $i => $site) {
			$body = $replies[$i]['body'] ?? null;
			if (!is_string($body)) throw new diagnostic($site->request->source, $site->request->offset, 'Expected generated function body');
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

	/** Discover signatures with ordinary host inference, then parse each companion as one ordinary source. @return array<string,ast_file_node> */
	public static function companions(compilation_session $session, entry_target $target): array /** array<string,ast_file_node> */
	{
		$providers = array_filter($session->entry->expressions->providers,static fn($p): bool => $p instanceof self);
		if ($providers === []) return [];
		$files = $session->files();
		if (!array_any($files,static fn(ast_file_node $file): bool => array_any($file->tokens->expression_blocks,static fn($syntax): bool => $syntax instanceof pipe_syntax))) return [];
		foreach ($providers as $provider) {
			$provider->pending_sites = [];
			$provider->collecting = true;
		}
		try {
			/** @var array<string,ast_file_node> $discovery */
			$discovery = [];
			foreach ($files as $key => $file) $discovery[$key] = (new Parser($file->tokens,availability:$session->type_availability))->parse();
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
