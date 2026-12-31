<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Partial native providers use ordinary module activation and the compiler's existing call bindings. */
final class Sdk_Modules
{
	/** Only configured native link inputs, in the same order as the runtime manifests.
	 * @return list<string>
	 */
	public static function dependencies(string $alias): array
	{
		return match ($alias) {
			'regex' => ['regex-deps/libpcre2-8.so'],
			'curl' => ['curl-deps/libcurl.so'],
			'mysqli' => ['mysqli-deps/libmariadb.so'],
			'fcgi' => ['fcgi-deps/libfcgi.so'],
			'webview' => ['webview-deps/libwebkit2gtk-4.1.so', 'webview-deps/libjavascriptcoregtk-4.1.so',
				'webview-deps/libjson-glib-1.0.so', 'webview-deps/libgio-2.0.so'],
			'ui' => ['ui-deps/libgtk-3.so', 'ui-deps/libgobject-2.0.so', 'ui-deps/libglib-2.0.so'],
			default => [],
		};
	}

	/** @return list<string> */
	private static function artifacts(string $alias): array
	{
		return ["modules/$alias/provider.a", ...self::dependencies($alias)];
	}

	/** A callable can infer its result without spelling the native type in source.
	 * Validate these declarations once all provider profiles have been assembled.
	 * @param array<string,array> $modules
	 */
	private static function require_native_types(runtime_function $binding, array $modules): void
	{
		foreach ([...$binding->parameters, $binding->return_type_def()] as $type) {
			while (($payload = $type->result_protocol()?->payload_type ?? Resolved_Value::payload($type)) !== null && $payload !== $type) {
				$type = $payload;
			}
			if (!$type instanceof native_module_value) continue;
			$owner = type_registry::required_module($type->name);
			if ($owner !== null && !isset($modules[substr($owner, strlen('runtime-'))]["type:$type->name"])) {
				throw new \RuntimeException("Missing SDK type $type->name for " . $binding->name());
			}
		}
	}

	/** Field adapters accept the published text list. Rewrite rules also have two keyed adapters. */
	private static function text_collection(?type_definition $input, bool $allow_keys): bool
	{
		if (!$input instanceof native_index_storage_type) return false;
		$text = type_registry::string();
		$key = $input->collection_key();
		if ($key === null) return $input === type_registry::specialize('vector', $text);
		return $allow_keys && ($key === $text || $key === type_registry::integer())
			&& $input === type_registry::specialize('hash', $text, $key);
	}

	/** @param list<string> $keys @param array<string,array>|null $modules @return array<string,array> */
	public static function profile(string $alias, array $keys, ?array $modules = null): array
	{
		if (!$keys || !preg_match('/^[a-z][a-z0-9_]*$/D', $alias)) throw new \RuntimeException('Invalid SDK module name or profile');
		$bindings = [];
		foreach ($keys as $key) {
			if (is_string($key) && str_starts_with($key, 'field:')) {
				[, $name, $field] = array_pad(explode(':', $key, 3), 3, '');
				$type = type_registry::resolve($name);
				if (!isset($bindings["type:$name"]) || !$type instanceof runtime_field_type
					|| !self::text_collection($type->runtime_field($field), allow_keys: false)) {
					throw new \RuntimeException("Incompatible SDK collection field for $alias");
				}
				$bindings[$key] = ['owner'=>$name, 'field'=>$field, 'slot'=>'string',
					'symbol'=>'scpp_field_' . strlen($name) . "_{$name}_$field"];
				continue;
			}
			if (is_string($key) && str_starts_with($key, 'type:')) {
				$name = substr($key, 5);
				$type = type_registry::resolve($name);
				if ($type?->name !== $name || type_registry::required_module($name) !== "runtime-$alias") {
					throw new \RuntimeException("Incompatible SDK type declaration for $alias");
				}
				if ($type->scalar_kind() === value_kind::integer) {
					$bindings[$key] = ['type'=>$name, 'value_bits'=>$type->integer_value_bits(), 'signed'=>$type->integer_is_signed()];
				} elseif ($type instanceof native_module_value) {
					$headers = $type->cpp_headers();
					foreach (['nullable', 'result', 'result_or_false', 'result_or_bool'] as $family) {
						$carrier = type_registry::specialize($family, $type);
						if ($carrier !== null) array_push($headers, ...$carrier->cpp_headers());
					}
					$bindings[$key] = ['type'=>$name, 'headers'=>array_values(array_unique($headers))];
				} else {
					throw new \RuntimeException("Unsupported SDK type declaration for $alias");
				}
				continue;
			}
			if (is_string($key) && str_starts_with($key, 'constant:')) {
				$constant = runtime_constants::integer(substr($key, 9));
				if ($constant === null || $constant->required_module !== "runtime-$alias") {
					throw new \RuntimeException("Incompatible SDK constant declaration for $alias");
				}
				$bindings[$key] = ['constant'=>$constant->symbol_key(), 'value'=>$constant->value];
				continue;
			}
			if (is_string($key) && str_starts_with($key, 'callback:')) {
				$group = runtime_functions::resolve(substr($key, 9));
				if (!($group instanceof regex_callback_overloads || $group instanceof regex_callback_function)
					|| $group->required_module !== "runtime-$alias") throw new \RuntimeException("Unknown SDK callback group for $alias");
				$bindings[$key] = $group instanceof regex_callback_overloads
					? ['callback'=>$group->name] + $group->callback_profile()
					: ['callback'=>$group->name(), 'table'=>$group->table, 'contract'=>$group->physical_signature()];
				continue;
			}
			if (is_string($key) && str_starts_with($key, 'rules:')) {
				$group = runtime_functions::resolve(substr($key, 6));
				if (!$group instanceof rewrite_rule_overloads || $group->required_module !== "runtime-$alias") {
					throw new \RuntimeException("Unknown SDK rule group for $alias");
				}
				foreach ($group->rule_types as $input) {
					if (!self::text_collection($input, allow_keys: true)) throw new \RuntimeException("Unsupported SDK rewrite input for $key");
				}
				// The ordinary subject and arity grant remains mandatory.
				$bindings[$key] = ['rules'=>$group->rule_header, 'inputs'=>array_values(array_map(
					static fn(type_definition $type) => $type->name, $group->rule_types))];
				continue;
			}
			if (is_string($key) && str_starts_with($key, 'structural:')) {
				$group = runtime_functions::resolve(substr($key, 11));
				if ($group?->required_module !== "runtime-$alias") throw new \RuntimeException("Unknown SDK codec for $alias");
				[$header, $visitor] = match (true) {
					$group instanceof json_encoder_overloads => [$group->record_header, 'scpp/encoder.hpp'],
					$group instanceof json_decoder_contract => [$group->header, 'scpp/decoder.hpp'],
					default => throw new \RuntimeException("Unknown SDK codec for $alias"),
				};
				$bindings[$key] = ['structural'=>$header, 'headers'=>[$header, $visitor]];
				continue;
			}
			if (is_string($key) && str_starts_with($key, 'overload:')) {
				[$binding, $arity] = runtime_overloads::published_variant($key);
				if ($binding->required_module !== "runtime-$alias") throw new \RuntimeException("Unknown SDK overload for $alias");
				if ($modules !== null) self::require_native_types($binding, $modules);
				$bindings[$key] = ['overload'=>$binding->name(), 'arity'=>$arity] + $binding->physical_signature();
				continue;
			}
			$binding = is_string($key) ? runtime_functions::resolve($key) : null;
			if (!$binding instanceof runtime_function || $binding->required_module !== "runtime-$alias" || ($binding->receiver_method
				&& !($binding->parameters[0] ?? null) instanceof native_module_value)) {
				throw new \RuntimeException("Incompatible SDK module binding for $alias");
			}
			if ($modules !== null) self::require_native_types($binding, $modules);
			$bindings[$key] = $binding->physical_signature();
		}
		return $bindings;
	}

	/** @param array<string,array> $modules @return list<string> */
	public static function files(array $modules): array
	{
		$files = [];
		foreach ($modules as $alias => $profile) {
			if (!is_string($alias) || !is_array($profile) || self::profile($alias, array_keys($profile), $modules) !== $profile) {
				throw new \RuntimeException('Incompatible SDK module profile');
			}
			$files[] = "$alias.module.json";
			array_push($files, ...self::artifacts($alias));
			foreach ($profile as $key => $signature) {
				if (isset($signature['headers'])) array_push($files, ...$signature['headers']);
				// Typed scalar packs still use their generated adapter header with a compact list input.
				if (isset($signature['header']) && (!self::projected($key) || runtime_functions::resolve($key)?->value_tail_types)) {
					$files[] = $signature['header'];
				}
			}
		}
		return array_values(array_unique($files));
	}

	/** Compact collection bridges do not expose a production collection header. */
	public static function projected(string $key): bool
	{
		$fn = str_starts_with($key, 'overload:') ? runtime_overloads::published_variant($key)[0] : runtime_functions::resolve($key);
		return $fn instanceof runtime_function && $fn->requires_collection_bridge();
	}

	/** @param string[] $requires @return array<string,mixed> */
	public static function manifest(string $alias, array $requires = []): array
	{
		$selection = $requires ? ['modules'=>$requires] : new \stdClass();
		return ['name'=>"runtime-$alias", 'type'=>'c++', 'sources'=>[], 'dependencies'=>['runtime'=>$selection],
			'artifacts'=>self::artifacts($alias)];
	}

	/** Accept only pinned module selections, never an alternate runtime path or native input.
	 * @param array<string,array> $modules
	 */
	public static function validate_manifest(string $dir, string $alias, array $modules): void
	{
		$bytes = file_get_contents("$dir/$alias.module.json");
		$requires = json_decode($bytes, true)['dependencies']['runtime']['modules'] ?? [];
		if (!is_array($requires) || !array_is_list($requires)) throw new \RuntimeException("Invalid SDK requirements for $alias");
		if ($alias === 'webview' && $requires !== ['ui']) throw new \RuntimeException("Missing SDK requirement for $alias");
		foreach ($requires as $dependency) {
			if (!is_string($dependency) || $dependency === $alias || !isset($modules[$dependency])) {
				throw new \RuntimeException("Missing SDK requirement for $alias");
			}
		}
		if ($bytes !== json_encode(self::manifest($alias, $requires), JSON_THROW_ON_ERROR)) {
			throw new \RuntimeException("SDK dependency conflict for $alias");
		}
	}

	/** @param array<string,array> $modules @return array<string,true> */
	public static function activate(string $dir, compilation_session $session, array $modules): array
	{
		$allowed = [];
		foreach ($modules as $alias => $profile) {
			$name = 'runtime-' . $alias;
			$module = $session->modules[$name] ?? null;
			if ($module === null) continue;
			if ($module->manifest !== "$dir/$alias.module.json") {
				throw new \RuntimeException("Incompatible SDK dependency $name");
			}
			$session->type_availability->bind_partial_module($name, $profile);
			$allowed[$name] = true;
		}
		return $allowed;
	}
}
