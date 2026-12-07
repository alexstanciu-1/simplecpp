<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Disk identities contain only logical keys, content hashes and plain JSON values. */
final class Llvm_State
{
	private const int VERSION = 6;
	private const int FRESH_ABI_VERSION = 6;

	/** Read a validated publication from the selected cache version. @return array<string,mixed>|null */
	public static function load(string $directory): ?array
	{
		$text = @file_get_contents($directory . '/llvm-state.json');
		if ($text === false) return null;
		$document = json_decode($text, true);
		$state = $document['state'] ?? null;
		if (($state['version'] ?? null) !== self::VERSION || ($document['sha256'] ?? null) !== self::digest($state)) return null;
		return $state;
	}

	/** Persist the accepted publication. @param array<string,mixed> $state */
	public static function save(string $directory, array $state): void
	{
		$state['version'] = self::VERSION;
		$document = ['sha256' => self::digest($state), 'state' => $state];
		Cpp_Publication::write($directory . '/llvm-state.json', json_encode($document, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
	}

	public static function digest(mixed $value): string
	{
		return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
	}

	/** Hash loaded PHP recipes once per process, including the generated runtime bindings. */
	public static function compiler_id(): string
	{
		static $id = null;
		if ($id !== null) return $id;
		$fresh = Llvm_Backend::selected();
		$inputs = [];
		$root = dirname(__DIR__, 2) . '/';
		foreach (get_included_files() as $path) {
			if (!str_starts_with($path, $root)) continue;
			$name = substr($path, strlen($root));
			if (!str_starts_with($name, 'host/') && $name !== 'main.php') $inputs[$name] = Project_Changes::digest($path);
		}
		ksort($inputs);
		$backend = $fresh ? ['fresh', self::FRESH_ABI_VERSION, Llvm_Verify::enabled()] : ['llvm_try1', Llvm_Quantity_Plan::mode(),
			Llvm_String_Body::scalar_mode(), Llvm_String_Body::cleanup_mode()];
		return $id = self::digest([PHP_VERSION, $inputs, $backend]);
	}

	/** The entry selection and actual module visibility are compiler inputs independent of source bytes. */
	public static function context(compilation_session $session, entry_target $target, ?string $facts): string
	{
		$modules = [];
		foreach ($session->modules as $name => $module) {
			$modules[$name] = [$module->root, $module->type, array_keys($module->dependencies), $module->artifacts];
		}
		return self::digest([self::compiler_id(), $target->digits, $facts, $session->entry_key(), $modules,
			$session->type_availability->general_api, $session->reflection, $session->cpp_namespace,
			$session->group_async_methods, $session->entry->expressions?->fingerprint]);
	}

	/** An identical disk snapshot needs no syntax trees. Validate membership, flavors, bytes and all live IR.
	 * @param array<string,mixed> $state
	 * @return array<string,mixed>|null
	 */
	public static function unchanged(compilation_session $candidate, array $state, string $directory): ?array
	{
		$modules = [];
		$count = 0;
		foreach ($candidate->units() as $key => $unit) {
			if ($unit->module->type === 'c++') continue;
			$file = $state['files'][$key] ?? null;
			if ($file === null || $file['flavor'] !== $unit->flavor->value ||
				Project_Changes::digest($unit->module->root . '/' . $unit->path) !== $file['bytes']) return null;
			$modules[$key] = '';
		}
		// The provider fingerprint covers the executable and declared inputs. Its generated
		// units have no source on disk, but their published IR must still be intact.
		foreach ($state['companions'] as $key) {
			if (isset($modules[$key]) || !isset($state['files'][$key])) return null;
			$modules[$key] = '';
		}
		if (count($modules) !== count($state['files'])) return null;
		foreach (array_keys($modules) as $key) {
			$path = $directory . '/' . hash('sha256', $key) . '.ll';
			if (!is_file($path) || hash_file('sha256', $path) !== $state['ir'][$key]) return null;
			$modules[$key] = $path;
			$count += count($state['files'][$key]['bodies']);
		}
		$empty = self::diff([], []);
		return ['prepared' => 0, 'reused' => $count, 'rendered' => [], 'modules' => $modules,
			'changes' => ['files' => $empty, 'symbols' => $empty, 'bodies' => $empty],
			'state_id' => $state['id'], 'resumed' => true, 'parsed' => false];
	}

	/** Keep contract and body identities separate. The surrounding source covers imports and namespace bindings. @return array<string,mixed> */
	public static function inventory(ast_file_node $file): array
	{
		$source = $file->source();
		$text = $source->content;
		$static_methods = false;
		$symbols = $bodies = $ranges = $declarations = [];
		$scalar_unit = $source->flavor === flavor::php && $file->trait_context === null;
		foreach ($file->declaration_nodes as $decl) {
			if ($decl instanceof ast_function_declaration && $decl->is_static) $static_methods = true;
			$key = $decl->symbol_key();
			$scalar_unit = $scalar_unit && $decl instanceof ast_function_declaration && $decl->parent === $file
				&& !$decl->is_implicit_entry && !$decl->is_async && !$decl->returns_reference && $decl->return_type_reference?->name === 'int'
				&& array_all($decl->parameters, static fn($p): bool => $p->type_reference?->name === 'int'
					&& $p->mode === passing_mode::value && $p->default_value === null);
			if ($decl->parent === $file && !($decl instanceof ast_function_declaration && $decl->is_implicit_entry)) {
				$declarations[$decl->byte_start()] = $decl->byte_end();
			}
			if ($decl instanceof ast_function_declaration && $decl->optional_body() !== null) {
				$body = $decl->body();
				if ($decl->is_implicit_entry) {
					$symbols[$key] = 'entry';
					$bodies[$key] = self::digest(array_map(static fn($s) => hash('sha256', $s->source_text()), $body->statements));
					continue;
				}
				$end = $body->byte_start();
				$symbols[$key] = hash('sha256', substr($text, $decl->byte_start(), $end - $decl->byte_start()));
				$bodies[$key] = hash('sha256', $body->source_text());
				$ranges[$end] = $body->byte_end();
			} else {
				$symbols[$key] = hash('sha256', $decl->source_text());
				if ($decl instanceof ast_record_declaration) {
					$contract = $decl->source_text();
					foreach (array_reverse($decl->methods) as $method) {
						if (($body = $method->optional_body()) !== null) {
							$contract = substr_replace($contract, '{}', $body->byte_start() - $decl->byte_start(), $body->byte_end() - $body->byte_start());
						}
					}
					$symbols[$key] = hash('sha256', $contract);
					foreach ($decl->fields as $field) $symbols[$key . '::$' . $field->short_name] = hash('sha256', $field->source_text());
				}
				if ($decl instanceof ast_enum_declaration) {
					foreach ($decl->cases as $case) $symbols[$key . '::' . $case->short_name] = hash('sha256', $case->source_text());
				}
			}
		}
		$environment = $text;
		krsort($declarations);
		foreach ($declarations as $start => $end) $environment = substr_replace($environment, '', $start, $end - $start);
		krsort($ranges);
		foreach ($ranges as $start => $end) $text = substr_replace($text, '{}', $start, $end - $start);
		return ['bytes' => hash('sha256', $source->content), 'flavor' => $source->flavor->value,
			'static_methods' => $static_methods, 'declarations' => $scalar_unit && $ranges && preg_match('//u', $text) === 1 ? $text : null,
			'context' => hash('sha256', $text), 'environment' => hash('sha256', trim($environment)), 'symbols' => $symbols, 'bodies' => $bodies];
	}

	/** Body-only edits cannot change foreign IR. For literal constants and explicit signatures, follow
	 * the saved symbol watches. Rebuild the graph for changes to lookup, layout or source membership.
	 * @param array<string,mixed> $old
	 * @param array<string,array<string,mixed>> $files
	 * @param array<string,array<string,list<string>>> $changes
	 * @param array<string,bool> $repair
	 * @return array<string,bool>|null
	 */
	public static function required(array $old, array $files, array $changes, array $repair): ?array
	{
		$delta = $changes['files'];
		if ($delta['added'] || $delta['removed']) return null;
		$required = $repair;
		$symbols = $visited = [];
		foreach ($delta['changed'] as $key) {
			$before = $old['files'][$key];
			$after = $files[$key];
			$required[$key] = true;
			if ($before['flavor'] !== $after['flavor']) return null;
			if ($before['context'] === $after['context']) continue;
			if ($before['environment'] !== $after['environment']) return null;
			$contracts = self::diff($before['symbols'], $after['symbols']);
			if ($contracts['added'] || $contracts['removed']) return null;
			foreach ($contracts['changed'] as $symbol) {
				if (!str_starts_with($symbol, 'func:') && !str_starts_with($symbol, 'const:')) return null;
				$symbols[$symbol] = true;
			}
		}
		// Propagate through declarations of consumers as well: a constant may initialize another constant.
		while ($symbols !== []) {
			$next = [];
			foreach ($old['dependencies'] as $unit => $watches) {
				if (isset($visited[$unit]) || !isset($files[$unit]) || !array_intersect_key($symbols, array_flip($watches))) continue;
				$visited[$unit] = $required[$unit] = true;
				$next += $files[$unit]['symbols'];
			}
			$symbols = $next;
		}
		return $required;
	}

	/** Compare identities by key.
	 * @param array<string,mixed> $old
	 * @param array<string,mixed> $new
	 * @return array<string,list<string>>
	 */
	public static function diff(array $old, array $new): array
	{
		$changed = [];
		foreach (array_intersect_key($new, $old) as $key => $value) if ($value !== $old[$key]) $changed[] = $key;
		return ['added' => array_keys(array_diff_key($new, $old)), 'changed' => $changed, 'removed' => array_keys(array_diff_key($old, $new))];
	}

	/** Compare logical assets across the two inventories, including contracts inferred for unchanged source.
	 * @param array<string,array<string,mixed>> $old
	 * @param array<string,array<string,mixed>> $new
	 * @return array<string,array<string,list<string>>>
	 */
	public static function changes(array $old, array $new): array
	{
		$result = ['files' => self::diff(array_map(static fn($f) => [$f['bytes'], $f['flavor']], $old),
			array_map(static fn($f) => [$f['bytes'], $f['flavor']], $new))];
		$affected = array_diff_key($old, $new);
		foreach ($new as $path => $file) if ($file !== ($old[$path] ?? null)) $affected[$path] = true;
		foreach (['symbols', 'bodies'] as $kind) {
			$sides = [];
			foreach ([array_intersect_key($old, $affected), array_intersect_key($new, $affected)] as $files) {
				$index = [];
				foreach ($files as $path => $file) foreach ($file[$kind] as $id => $hash) $index[$path . '#' . $id] = $hash;
				$sides[] = $index;
			}
			$result[$kind] = self::diff(...$sides);
		}
		return $result;
	}
}
