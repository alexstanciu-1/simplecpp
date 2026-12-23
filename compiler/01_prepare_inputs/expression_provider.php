<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Trusted build-time grammar for a contextual expression. Offsets refer to the original source bytes. */
interface expression_provider
{
	public function parse(source_file $source, int $opening_brace): provider_syntax;
	/** Return the absolute source function name uniquely identifying this prepared plan. */
	public function bind(provider_syntax $syntax, scope $symbols, ast_call_expression $site): string;
}

/** One provider-owned parse result. Capture offsets identify simple host locals in source order. */
class provider_syntax
{
	public private(set) int $end;
	/** @var int[] */
	public private(set) array $captures /** list<int> */;

	/** @param int[] $captures */
	public function __construct(int $end, array $captures /** list<int> */)
	{
		$this->end = $end;
		$this->captures = $captures;
	}
}

/** One provider declaration with effective transport options and ordered verified inputs. */
final class provider_registration
{
	public private(set) string $resolved;
	public private(set) string $id;
	public private(set) string $script;
	public private(set) bool $pipe;
	public private(set) string $units;
	public private(set) string $cache;
	/** @var string[] */
	public private(set) array $dependencies /** array<string,string> */;

	/**
	 * Retain the resolved provider settings and the dependencies used to validate its cache.
	 * @param string[] $dependencies
	 */
	public function __construct(string $resolved,
		string $id,
		string $script,
		bool $pipe,
		string $units,
		string $cache,
		array $dependencies /** array<string,string> */)
	{
		$this->resolved = $resolved;
		$this->id = $id;
		$this->script = $script;
		$this->pipe = $pipe;
		$this->units = $units;
		$this->cache = $cache;
		$this->dependencies = $dependencies;
	}
}

/** Module-local provider loading and build input identities. */
final class Expression_Providers
{
	/** PROPERTIES */
	/** @var array<string,expression_provider> */
	public private(set) array $providers /** array<string,expression_provider> */;
	/** @var array<string,string> */
	public private(set) array $inputs /** array<string,string> */;
	public private(set) string $fingerprint;

	/** CONSTRUCTOR */
	/** Read registrations in authored order. Only the fingerprint consumes the original JSON representation. */
	public function __construct(mixed $entries, module $module)
	{
		if (!$entries instanceof \stdClass) throw new \RuntimeException('expression_providers must be an object');
		$providers = $inputs = [];
		$root = $module->root;
		$installed = json_decode(getenv('SCPP_EXPRESSION_PROVIDERS') ?: '{}');
		if (!$installed instanceof \stdClass) throw new \RuntimeException('Expected SCPP_EXPRESSION_PROVIDERS to map provider IDs to installed files');
		$installed = get_object_vars($installed);
		$selected = [];
		foreach ($entries as $name => $entry) {
			$row = self::registration($name, $entry, $installed, $root);
			$selected[$name] = $row->resolved;
			$inputs += $row->dependencies;
			$providers[$name] = self::load_registration($row, $name, $root);
		}
		foreach ($module->sources as $unit) {
			$path = $root . '/' . $unit->path;
			$inputs[$path] = Project_Changes::digest($path);
		}
		$this->providers = $providers;
		$this->inputs = $inputs;
		$this->fingerprint = self::selection_fingerprint($entries, $inputs, $selected, $providers);
	}

	/** METHODS */
	/** Seed native adapters with handle-free records from a successful publication.
	 * @param array<string,array<string,provider_source_cache>> $cache */
	public function restore_sites(array $cache /** array<string,array<string,provider_source_cache>> */): void
	{
		foreach ($this->providers as $provider) {
			if ($provider instanceof Pipe_Provider) $provider->restore($cache[$provider->identity] ?? []);
		}
	}

	/**
	 * Hold a snapshot of the mutable source maps. Their leaf records are immutable.
	 *
	 * @return provider_source_cache[][]
	 */
	public function saved_sites(): array /** array<string,array<string,provider_source_cache>> */
	{
		$cache = [];
		foreach ($this->providers as $provider) {
			if (!$provider instanceof Pipe_Provider) continue;
			foreach ($provider->files as $key => $file) $cache[$provider->identity][$key] = clone $file;
		}
		return $cache;
	}

	/** Read only the selected provider and source when importing the bundle. */
	public function restore_published_sites(mixed $cache): void
	{
		foreach ($this->providers as $provider) {
			if (!$provider instanceof Pipe_Provider) continue;
			$rows = $cache[$provider->identity] ?? null;
			$provider->restore([], is_array($rows) ? new provider_bundle_reader($rows) : null);
		}
	}

	/**
	 * Source records for synchronous bundle publication, keyed by provider identity and logical path.
	 *
	 * @return provider_source_cache[][]
	 */
	public function published_sites(): array /** array<string,array<string,provider_source_cache>> */
	{
		$cache = [];
		foreach ($this->providers as $provider) {
			if ($provider instanceof Pipe_Provider && $provider->files !== []) $cache[$provider->identity] = $provider->files;
		}
		return $cache;
	}

	/** STATIC METHODS */
	/**
	 * Validate an installed provider entry and resolve its inputs relative to the project root.
	 * @param mixed[] $installed
	 */
	private static function registration(string $name, mixed $entry, array $installed /** array<string,mixed> */, string $root): provider_registration
	{
		if (!preg_match('/^[A-Za-z_][A-Za-z_0-9]*$/D', $name) || keyword_block::tryFrom($name) !== null
			|| flavor::php->word_kind($name) !== token_kind::identifier || flavor::js->word_kind($name) !== token_kind::identifier) {
			throw new \RuntimeException("Invalid expression introducer: $name");
		}
		if (!$entry instanceof \stdClass || array_diff(array_keys(get_object_vars($entry)), ['provider','inputs','native_units','site_cache'])
			|| !is_string($entry->provider ?? null) || !is_array($entry->inputs ?? []) || !array_is_list($entry->inputs ?? [])) {
			throw new \RuntimeException("Expected provider ID and optional input list for $name");
		}
		$installation = $installed[$entry->provider] ?? null;
		$pipe = $installation instanceof \stdClass;
		$units = $entry->native_units ?? 'file';
		if (!in_array($units,['file','site'],true) || !$pipe && $units === 'site') throw new \RuntimeException("Invalid companion native_units for $name");
		$cache = $entry->site_cache ?? ($pipe ? 'block' : 'file');
		if (!in_array($cache,['file','block'],true) || !$pipe && $cache === 'block') throw new \RuntimeException("Invalid site_cache for $name");
		$script = $pipe ? ($installation->executable ?? null) : $installation;
		if (!is_string($script) || !str_starts_with($script,'/') || !is_file($script)) throw new \RuntimeException("Expression provider is not installed: $entry->provider");
		$resolved = realpath($script);
		$dependencies = [$resolved => Project_Changes::digest($script)];
		foreach ($entry->inputs ?? [] as $input) {
			if (!is_string($input) || $input === '' || !is_file($root . '/' . $input)) throw new \RuntimeException("Missing provider input for $name");
			$path = realpath($root . '/' . $input);
			if (!str_starts_with($path,realpath($root) . '/')) throw new \RuntimeException("Provider input outside module for $name");
			$dependencies[$path] = Project_Changes::digest($path);
		}
		return new provider_registration($resolved, $entry->provider, $script, $pipe, $units, $cache, $dependencies);
	}

	private static function load_registration(provider_registration $row, string $name, string $root): expression_provider
	{
		$identity = self::provider_identity($root, $name, $row->id, $row->dependencies, $row->cache);
		$provider = $row->pipe ? new Pipe_Provider($row->script, $row->id, $root, $identity, $row->units === 'site', $row->cache === 'block') : require $row->script;
		if (!$provider instanceof expression_provider) throw new \RuntimeException("Expected an expression_provider for $name");
		return $provider;
	}

	/** @param array<string,string> $dependencies */
	private static function provider_identity(string $root, string $name, string $provider, array $dependencies /** array<string,string> */, string $cache): string
	{
		return hash('sha256', serialize([1, $root, $name, $provider, $dependencies, ...($cache === 'block' ? [$cache] : [])]));
	}

	/** @param array<string,string> $inputs @param array<string,string> $selected @param array<string,expression_provider> $providers */
	private static function selection_fingerprint(mixed $entries, array $inputs /** array<string,string> */, array $selected /** array<string,string> */,
		array $providers /** array<string,expression_provider> */): string
	{
		$pipe = array_map(static fn(expression_provider $provider): bool => $provider instanceof Pipe_Provider, $providers);
		return hash('sha256', serialize([$entries, $inputs, $selected, $pipe]));
	}
}

/** Internal parser signal when an ambiguous prefix reaches an expression operand. */
final class provider_position_found extends \Exception
{
}
