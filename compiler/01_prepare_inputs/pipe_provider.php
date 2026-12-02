<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Source spans use bytes; the handle belongs to the provider process which parsed the expression. */
final readonly class pipe_syntax extends provider_syntax
{
	/** @param int[] $captures */
	public function __construct(int $end, array $captures, string $handle, public string $root_type, public ?string $property)
	{
		parent::__construct($end,$captures,$handle);
	}
}

/** Synchronous JSON-lines transport to one installed build tool. stderr is inherited separately. */
final class Pipe_Provider implements expression_provider
{
	/** PROPERTIES */
	private mixed $process = null;
	/** @var resource[] */
	private array $pipes = [];
	private int $sequence = 0;
	/** @var array<string,string> Uploaded sources by logical path. */
	private array $sources = [];
	/** @var array<string,array<string,string>> Companion declarations keyed by assigned function name. */
	private array $functions = [];
	public bool $collecting = false;

	/** CONSTRUCTOR */
	public function __construct(private readonly string $executable, private readonly string $provider_id, private readonly string $module_root)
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
	/** Exchange exactly one framed message; a broken response never supplies compiler input. @param mixed[] $fields @return mixed[] */
	private function request(source_file $source, int $offset, string $op, array $fields): array
	{
		if ($this->process === null) {
			$this->process = proc_open([$this->executable],[0 => ['pipe','r'],1 => ['pipe','w'],2 => STDERR],$this->pipes,$this->module_root);
			if (!is_resource($this->process)) throw new diagnostic($source,$offset,'Cannot start provider ' . $this->provider_id);
			foreach ($this->pipes as $pipe) stream_set_blocking($pipe,false);
		}
		$id = ++$this->sequence;
		$line = json_encode(['version'=>1,'id'=>$id,'op'=>$op] + $fields,\JSON_THROW_ON_ERROR) . "\n";
		$deadline = microtime(true) + 60;
		$sent = 0;
		$response = '';
		while (!str_ends_with($response,"\n")) {
			$writing = $sent < strlen($line);
			$read = $writing ? [] : [$this->pipes[1]];
			$write = $writing ? [$this->pipes[0]] : [];
			$except = [];
			$remaining = $deadline - microtime(true);
			if ($remaining <= 0 || !stream_select($read,$write,$except,(int)$remaining,(int)(fmod($remaining,1.0)*1000000))) {
				throw new diagnostic($source,$offset,'Provider request timed out: ' . $this->provider_id . ' ' . $op);
			}
			if ($writing) {
				$count = @fwrite($this->pipes[0],substr($line,$sent,65536));
				if (!$count) throw new diagnostic($source,$offset,'Provider closed its input: ' . $this->provider_id);
				$sent += $count;
			} else {
				$chunk = fread($this->pipes[1],65536);
				if ($chunk === false || $chunk === '') throw new diagnostic($source,$offset,'Provider closed its output: ' . $this->provider_id);
				$response .= $chunk;
			}
		}
		$line = $response;
		$reply = json_decode($line,true);
		if (!$line || !str_ends_with($line,"\n") || !is_array($reply) || ($reply['id'] ?? null) !== $id || ($reply['version'] ?? null) !== 1) {
			throw new diagnostic($source,$offset,'Invalid provider response: ' . $this->provider_id . ' ' . $op);
		}
		if (isset($reply['error'])) {
			$error = $reply['error'];
			$position = $error['offset'] ?? $offset;
			throw new diagnostic($source,is_int($position) && $position >= 0 && $position <= strlen($source->content) ? $position : $offset,
				is_string($error['message'] ?? null) ? $error['message'] : 'Invalid provider error');
		}
		return $reply;
	}

	/** Upload a source once, then delegate query boundaries and captures to the remote grammar. */
	public function parse(source_file $source, int $opening_brace): provider_syntax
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
		return new pipe_syntax($data['end'],$data['captures'],$data['handle'],$data['root_type'],$property);
	}

	/** Assign the occurrence within its containing declaration; offsets only order sibling sites. @return string[] */
	private function destination(ast_call_expression $site): array
	{
		$owner = $site;
		while ($owner->parent !== null && !($owner instanceof ast_function_declaration)) $owner = $owner->parent;
		$declaration = $owner instanceof ast_function_declaration ? $owner->name() : '<entry>';
		$root = $site->lexical_root();
		$ordinal = 0;
		foreach ($root->tokens->expression_blocks as $position => $_) {
			if ($position >= $site->start) break;
			if ($position >= $owner->start && $root->tokens->text_at($position) === $site->name) ++$ordinal;
		}
		$key = $site->source()->logical_path ?? $site->source()->path;
		$id = hash('sha256',serialize([$key,$declaration,$this->provider_id,$site->name,$ordinal]));
		return ['site'=>$id,'source'=>$key,'owner'=>$declaration,'companion'=>$key . '#generated.phs','function'=>'scpp_expr_' . $id];
	}

	public function bind(provider_syntax $syntax, scope $symbols, ast_call_expression $site): string
	{
		return $this->destination($site)['function'];
	}

	/** Infer parameters in the host scope. Publish a signature for the discovery pass only. @param string[] $types */
	public function generate(ast_provider_call $site, array $types, scope $symbols): void
	{
		$slot = $this->destination($site);
		$name = $slot['function'];
		$key = 'func:' . $name;
		$existing = $symbols->resolve($key);
		if ($existing !== null && isset($this->functions[$slot['companion']][$name])) return;
		if ($existing !== null) throw new diagnostic($site->source(),$site->byte_start(),'Generated function name collision');
		$params = $written = [];
		foreach ($types as $i => $type) {
			$params[] = ['name'=>'arg' . $i,'type'=>$type,'capture'=>$site->arguments[$i]->name];
			$written[] = $type . ' $arg' . $i;
		}
		$syntax = $site->syntax;
		$result = $this->request($site->source(),$site->byte_start(),'generate',$slot + ['handle'=>$syntax->payload,
			'body_flavor'=>'php','result_property'=>$syntax->property,'parameters'=>$params,'return_type'=>$syntax->root_type]);
		if (!is_string($result['body'] ?? null)) throw new diagnostic($site->source(),$site->byte_start(),'Expected generated function body');
		$code = 'function ' . $name . '(' . implode(',',$written) . '): ' . $syntax->root_type . " {\n" . $result['body'] . "\n}\n";
		$file = (new Source_Frontend())->collect(new source_file($slot['companion'],$code,flavor::php),availability:$site->root()->type_availability);
		$decl = $file->declarations[$key] ?? null;
		if (!$decl instanceof ast_function_declaration || count($file->declaration_nodes) !== 1 || $file->main() !== null || $file->diagnostics !== []) {
			throw new diagnostic($site->source(),$site->byte_start(),'Provider must supply one function body');
		}
		$file->scope->parent = $symbols;
		$symbols->publish_entry($key,$decl,true);
		Function_Preparation::signature($decl,$symbols,$decl,null);
		$this->functions[$slot['companion']][$name] = $code;
	}

	/** STATIC METHODS */
	/** Discover signatures with ordinary host inference, then parse each companion as one ordinary source. @return ast_file_node[] */
	public static function companions(compilation_session $session, entry_target $target): array
	{
		$providers = array_filter($session->entry->expressions->providers,static fn($p): bool => $p instanceof self);
		if ($providers === []) return [];
		$files = $session->files();
		if (!array_any($files,static fn(ast_file_node $file): bool => array_any($file->tokens->expression_blocks,static fn($syntax): bool => $syntax instanceof pipe_syntax))) return [];
		foreach ($providers as $provider) {
			$provider->functions = [];
			$provider->collecting = true;
		}
		try {
			$discovery = [];
			foreach ($files as $key => $file) $discovery[$key] = (new Parser($file->tokens,availability:$session->type_availability))->parse();
			Program_Preparation::prepare($session->entry_key(),$discovery,$target);
			$companions = [];
			foreach ($providers as $provider) {
				foreach ($provider->functions as $key => $functions) {
					foreach ($functions as $name => $code) $companions[$key][$name] = $code;
				}
			}
			$result = [];
			foreach ($companions as $key => $functions) {
				if (isset($files[$key])) throw new \RuntimeException('Companion path collides with authored source: ' . $key);
				ksort($functions);
				$result[$key] = (new Source_Frontend())->collect(new source_file($key,implode("\n",$functions),flavor::php,$key),availability:$session->type_availability);
			}
			return $result;
		}
		finally {
			foreach ($providers as $provider) $provider->collecting = false;
		}
	}
}
