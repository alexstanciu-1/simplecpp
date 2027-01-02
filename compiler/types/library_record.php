<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/record_storage.php';
require_once __DIR__ . '/library_generic.php';
require_once __DIR__ . '/../04_analyze/prepare/shared_generics.php';
require_once __DIR__ . '/../05_backend/lowering/record_projection.php';

/** Declaration-only record interfaces. The regular record parser owns specialization and method binding. */
final class Library_Record
{
	private const int TAGGED_VERSION = 4;
	private const string TAGGED_ABI = 'tagged-i64';

	private static function method_symbol(shared_generic_plan $plan, bool $tagged): string
	{
		return $tagged ? 'fn_' . $plan->tagged_link_name() : 'scpp_g_' . Link_Identity::symbol($plan->link_name);
	}

	/** @return array<string,array> */
	public static function headers(prepared_program $program, bool $tagged = false): array
	{
		$records = [];
		foreach ($program->files as $file) foreach ($file->declaration_nodes as $family) {
			if ($tagged && $family instanceof ast_function_declaration && $family->exported && !$family->generic_parameters) {
				$record = Library_Inline_Record::result($family->return_type_def(), $file->type_availability->library, true)
					?? Library_Inline_Record::direct_result($family, $file->type_availability->library, true)
					?? Library_Regex_Offset::result($family, true);
				if ($family->projection_export !== null) $records += $family->projection_export->records;
				elseif ($record !== null) $records[$record->name()] = Library_Inline_Record::header($record);
				$owner = $file->type_availability->library;
				$opaque = Library_Opaque_Record::result($family->return_type_def(), $owner, true);
				if ($opaque !== null) $records[$opaque->name()] = Library_Opaque_Record::header($owner, $opaque->name());
				foreach ($family->parameters as $index => $parameter) {
					if (Library_Inline_Record::json_parse_output($owner, $family->name(), $index, true)) {
						$diagnostic = Library_Inline_Record::json_parse_diagnostic($parameter->type_def());
						if ($diagnostic !== null) $records[$diagnostic->name()] = Library_Inline_Record::header($diagnostic);
					}
					$capture = Library_Regex_Offset::callback_record($family, $parameter, $index);
					if ($capture !== null) $records[$capture->name()] = Library_Inline_Record::header($capture);
					$opaque = Library_Opaque_Record::record($parameter->type_def(), $owner, true);
					if ($opaque !== null) $records[$opaque->name()] = Library_Opaque_Record::header($owner, $opaque->name());
				}
			}
			if (!$family instanceof ast_generic_record_declaration || !$family->exported) continue;
			$fields = $methods = $binders = [];
			foreach ($family->generic_parameters as $name => $flags) {
				$binders[$name] = library_constraint_profile::record->constraint($flags)
					?? throw new \RuntimeException("Unsupported record constraint: $name");
			}
			$storage = Record_Storage::fields($family);
			$physical = array_any($storage, static fn(array $field): bool => $field['owner'] === 'sparse');
			if ($physical) $fields = $storage;
			else foreach ($storage as $name => $field) {
				$element = $field['element'];
				if (!isset($element['binder']) && $element !== ['fixed'=>'int']) throw new \RuntimeException("Expected private buffer field: $name");
				$fields[$name] = $element['binder'] ?? 'int';
			}
			foreach ($family->methods as $name => $method) {
				$plan = $method->shared_body?->shared_plan;
				if (!$plan?->record || $plan->record->tables || $method->generic_parameters || $plan->destinations)
					throw new \RuntimeException("Unsupported exported method: $name");
				$params = [];
				foreach ($method->parameters as $p) {
					if ($p->default_value || $p->mode === passing_mode::reference) throw new \RuntimeException("Unsupported exported operand: $name");
					$params[$p->short_name] = [$p->type_reference->spelling(), $p->mode->name];
				}
				$methods[$name] = ['parameters'=>$params, 'result'=>$method->return_type_reference->spelling(),
					'symbol'=>self::method_symbol($plan, $tagged), 'projection'=>$plan->record->interface_data(),
					'snapshots'=>$plan->snapshots,'uses'=>$plan->uses, 'collection'=>$plan->collection?->value, 'fixed'=>$plan->fixed_result,
					'binder'=>$plan->result, 'writes'=>$plan->writes, 'equality'=>$plan->equality];
			}
			if (!$fields || !$methods) throw new \RuntimeException('Expected exported storage and methods');
			if (!Generic_Policy::compact_buffers()) throw new \RuntimeException('Record exports require compact buffer storage');
			$row = ['version'=>$physical ? 3 : 2,'storage'=>$physical ? 'physical32' : 'compact32','roles'=>$family->roles,'binders'=>$binders,'fields'=>$fields,'methods'=>$methods];
			if ($tagged && $program->session?->publishes_sparse_cursor($family->name())) {
				self::declaration($family->name(), $row);
			} elseif ($tagged) {
				$row['version'] = self::TAGGED_VERSION;
				$row['abi'] = self::TAGGED_ABI;
				self::validate_tagged_record($file->type_availability->library, $family->name(), $row);
			} else self::declaration($family->name(), $row);
			$records[$family->name()] = $row;
		}
		ksort($records);
		return $records;
	}

	/** Validate one or two compact buffers over independent Element or key binders.
	 * @param array<string,mixed> $row */
	public static function validate_tagged_record(string $module, string $name, array $row): void
	{
		if (($row['version'] ?? null) !== self::TAGGED_VERSION || ($row['abi'] ?? null) !== self::TAGGED_ABI
			|| ($row['storage'] ?? null) !== 'compact32' || count($row) !== 7) {
			throw new \RuntimeException("Invalid Runtime 2 record interface: $name");
		}
		self::declaration($name, $row);
		$binders = array_keys($row['binders']);
		$slots = array_flip($binders);
		$fields = [];
		foreach ($row['fields'] as $field => $binder) $fields[$field] = $slots[$binder] ?? null;
		$width = count($binders);
		$constraints = array_values($row['binders']);
		$keyed = $constraints === ['Element', 'HashKey'];
		if ($width > 2 || (!$keyed && $constraints !== array_fill(0, $width, 'Element'))
			|| count($fields) !== $width || array_diff($slots, $fields) || in_array(null, $fields, true)) {
			throw new \RuntimeException("Unsupported Runtime 2 record storage: $name");
		}
		foreach ($row['methods'] as $method => $api) {
			$identity = library_function::identity($module, "$name::$method");
			if (($api['symbol'] ?? null) !== 'fn_g.' . Link_Identity::symbol($identity)) {
				throw new \RuntimeException("Invalid member identity: $name::$method");
			}
			$projection = $api['projection'];
			$vectors = $projection['vectors'];
			$invalid = new \RuntimeException("Unsupported Runtime 2 member projection: $name::$method");
			$selected = array_intersect_key($fields, $vectors);
			// Keyed bodies can discover fields in a different order than their receiver places.
			if ($keyed) $selected = array_replace(array_intersect_key($vectors, $fields), $selected);
			if (!$vectors || $vectors !== $selected) throw $invalid;
			$slot = reset($vectors);
			$params = array_values($api['parameters']);
			$layout = ["layout$slot"=>[$slot, 'buffer']];
			$member = $layout + ["stride$slot"=>[$slot, 'stride']];
			$element = ["d$slot"=>[$slot, 'element']];
			$word = ['dword'=>['word', 'element']];
			$binder = $binders[$slot];
			$field_operands = array_map(static fn(int $index): array => [$binders[$index], 'value'], array_values($vectors));
			$transfer = ["transfer$slot"=>[$slot, 'transfer']];
			$shape = [count($vectors), $api['result'], $params, $api['uses'], $projection['mutates_receiver'], $api['equality'] ?? null];
			$providers = match ($shape) {
				[1, 'int', [], [], false, false] => [],
				[1, 'void', [], [], true, false] => $layout,
				[1, $binder, [], [], false, false] => $element + $member,
				[1, $binder, [['int', 'value']], [], false, false] => $element + $word + $member,
				[1, 'void', [[$binder, 'value']], ['insert'=>true], true, false] => $element + $member + $transfer,
				[1, 'void', [['int', 'value'], [$binder, 'value']], ['replace'=>true], true, false]
					=> $element + $word + $member + $transfer,
				[2, 'void', $field_operands, ['insert'=>true], true, false]
					=> $keyed ? null : self::tagged_pair_providers(end($vectors)),
				default => $keyed ? self::tagged_key_providers($shape, $binders, $slot) : null,
			};
			if (($api['collection'] ?? null) !== 'vector' || $api['snapshots'] !== 0
				|| ($api['writes'] ?? null) !== []
				|| $providers === null || $projection['providers'] !== $providers) {
				throw $invalid;
			}
		}
	}

	/** Both storage layouts are used. The tail operand alone can be transferred.
	 * @return array<string,array{int,string}> */
	private static function tagged_pair_providers(int $tail): array
	{
		return ['d0'=>[0, 'element'], 'd1'=>[1, 'element'],
			'layout0'=>[0, 'buffer'], 'layout1'=>[1, 'buffer'],
			'stride0'=>[0, 'stride'], 'stride1'=>[1, 'stride'], "transfer$tail"=>[$tail, 'transfer']];
	}

	/** A dense keyed owner uses equality for the key without a hash provider.
	 * @param list<mixed> $shape @param list<string> $binders @return array<string,array{int,string}>|null */
	private static function tagged_key_providers(array $shape, array $binders, int $slot): ?array
	{
		[$value, $key] = $binders;
		$key_input = [[$key, 'value']];
		$key_element = ['d1'=>[1, 'element']];
		$key_layout = ['layout1'=>[1, 'buffer'], 'stride1'=>[1, 'stride']];
		$equal = ['eq1'=>[1, 'equality']];
		$elements = ['d0'=>[0, 'element']] + $key_element;
		$both = $elements + ['layout0'=>[0, 'buffer'], 'layout1'=>[1, 'buffer'],
			'stride0'=>[0, 'stride'], 'stride1'=>[1, 'stride']];
		return match ($shape) {
			[1, 'int', $key_input, [], false, true] => $slot === 1 ? $key_element + $equal + $key_layout : null,
			[2, 'bool', $key_input, [], false, false] => $key_element + $equal + $key_layout,
			[2, $value, $key_input, [], false, false]
				=> $elements + ['layout0'=>[0, 'buffer'], 'stride0'=>[0, 'stride']] + $equal + $key_layout,
			[2, 'void', $key_input, ['insert'=>true], true, false] => $both,
			[2, 'void', [[$key, 'value'], [$value, 'value']], ['insert'=>true, 'replace'=>true], true, false] => $both + $equal,
			default => null,
		};
	}

	public static function identifier(string $name): string
	{
		if (!preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/D', $name)) throw new \RuntimeException('Invalid record identifier');
		return $name;
	}

	/** Check the abstract calling convention against the declared fields and signature before emitting a caller.
	 * @param array<string,mixed> $row @param array<string,mixed> $api */
	private static function validate(array $row, string $method, array $api): void
	{
		$invalid = new \RuntimeException("Invalid member contract: $method");
		$binders = array_keys($row['binders']);
		$projection = $api['projection'] ?? null;
		$result = $api['result'] ?? null;
		$index = array_search($result, $binders, true);
		$physical = $row['storage'] === 'physical32';
		if ($physical && (count($api) !== 11 || !array_key_exists('collection', $api)
			|| !in_array($api['collection'], [null, 'vector', 'sparse'], true) || !is_bool($api['equality'] ?? null)
			|| !is_array($api['writes'] ?? null) || !is_string($api['symbol'] ?? null))) throw $invalid;
		if (!is_array($projection) || !is_array($api['parameters'] ?? null)
			|| ($index === false && !in_array($result, ['int', 'bool', 'void'], true))
			|| !array_key_exists('binder', $api) || $api['binder'] !== ($index === false ? null : $index)
			|| ($api['fixed'] ?? null) !== in_array($result, ['int', 'bool'], true)
			|| !is_bool($projection['mutates_receiver'] ?? null) || !is_int($api['snapshots'] ?? null) || $api['snapshots'] < 0
			|| !is_array($projection['vectors'] ?? null) || !is_array($projection['providers'] ?? null)
			|| ($projection['exact'] ?? null) !== [] || !is_array($api['uses'] ?? null)
			|| array_diff_key($api['uses'], array_flip(['insert', 'replace', 'remove']))) throw $invalid;
		if ($physical) {
			if (!shared_generic_plan::fits($api['snapshots'])
				|| array_diff_key($projection, array_flip(['places', 'mutates_receiver', 'providers', 'vectors', 'exact', 'sparse']))) throw $invalid;
			foreach ($api['uses'] as $use) if ($use !== true) throw $invalid;
			foreach ($api['writes'] as $i => $write) {
				if (!is_int($i) || $write !== true || (array_values($api['parameters'])[$i][1] ?? null) !== 'value') throw $invalid;
			}
			if ($index !== false && ($projection['providers']["d$index"] ?? null) !== [$index, 'element']) throw $invalid;
		}
		$places = [];
		foreach (array_values($api['parameters']) as $i => $param) {
			if (!is_array($param) || !array_is_list($param) || count($param) !== 2
				|| !in_array($param[0], [...$binders, 'int', 'bool'], true)) throw $invalid;
			if ($physical) {
				$slot = match ($param[0]) {
					'int' => 'word', 'bool' => 'bool',
					default => array_search($param[0], $binders, true),
				};
				if (($projection['providers']["d$slot"] ?? null) !== [$slot, 'element']) throw $invalid;
			}
			$places[] = [$i, null];
		}
		foreach ($row['fields'] as $name => $binder) {
			if (array_key_exists($name, $projection['vectors'])) $places[] = ['this', $name];
		}
		if ($places !== ($projection['places'] ?? null)) throw $invalid;
		$sparse = [];
		foreach ($projection['vectors'] as $field => $slot) {
			$storage = $row['fields'][$field] ?? null;
			if ($row['storage'] === 'physical32' && ($storage['owner'] ?? null) === 'sparse') {
				$ordinal = array_search($field, array_keys($row['fields']), true);
				if ($slot !== "member$ordinal" || ($projection['providers']["layout$slot"] ?? null) !== [$slot, 'buffer']) throw $invalid;
				$demands = $projection['sparse'][$slot] ?? null;
				if (!is_array($demands)) throw $invalid;
				$element = $storage['element'];
				foreach ($demands as $i => $demand) {
					if (!is_array($demand) || !array_is_list($demand) || count($demand) !== 2) throw $invalid;
					[$member, $position] = $demand;
					$expected = match (true) {
						$position === 'word' => ['fixed'=>'int'],
						is_int($position) && isset($binders[$position]) => ['binder'=>$binders[$position]],
						default => throw $invalid,
					};
					if ($i === 'whole') {
						if ($member !== null || $element !== $expected) throw $invalid;
					} elseif (!is_int($i) || !is_string($member) || (array_keys($element['fields'] ?? [])[$i] ?? null) !== $member
						|| ($element['fields'][$member] ?? null) !== $expected) throw $invalid;
				}
				$sparse[$slot] = $demands;
				continue;
			}
			$element = $slot === 'word' ? 'int' : (is_int($slot) ? ($binders[$slot] ?? null) : null);
			if ($row['storage'] === 'physical32') $storage = $storage['element']['binder'] ?? $storage['element']['fixed'] ?? null;
			if (!$element || $storage !== $element) throw $invalid;
		}
		if (($projection['sparse'] ?? []) !== $sparse || ($physical && $api['collection'] === 'sparse' && !$sparse)) throw $invalid;
		foreach ($projection['providers'] as $provider => $evidence) {
			if (!is_array($evidence) || !array_is_list($evidence) || count($evidence) !== 2) throw $invalid;
			[$slot, $kind] = $evidence;
			if (!is_int($slot) && !is_string($slot)) throw $invalid;
			if (in_array($kind, ['buffer', 'stride'], true) && !in_array($slot, $projection['vectors'], true)) throw $invalid;
			if ($kind === 'transfer' && (($projection['providers']["layout$slot"] ?? null) !== [$slot, 'buffer']
				|| (empty($api['uses']['insert']) && empty($api['uses']['replace'])))) throw $invalid;
			if ($kind === 'hashing' && ($row['binders'][$binders[$slot] ?? ''] ?? null) !== 'HashKey') throw $invalid;
			$prefix = match ($kind) {
				'element'=>'d', 'stride'=>'stride', 'buffer'=>'layout', 'transfer'=>'transfer', 'equality'=>'eq', 'hashing'=>'hash',
				default=>throw $invalid,
			};
			if ($provider !== $prefix . $slot || !(is_int($slot) && isset($binders[$slot])
				|| $kind === 'buffer' && isset($sparse[$slot])
				|| $slot === 'word' && in_array($kind, ['buffer', 'stride'], true)
				|| $kind === 'element' && in_array($slot, ['word','bool'], true))) throw $invalid;
		}
		foreach ($row['roles'] as $role => $_) {
			if (Collection_Roles::observation($role, $method) && $projection['mutates_receiver']) throw $invalid;
		}
	}

	/** Recreate only checked signature tokens for the ordinary generic header parser. @param array<string,mixed> $row @param array<string,true> $private */
	private static function declaration(string $name, array $row, array &$private = []): string
	{
		$invalid = new \RuntimeException('Invalid record header');
		if (!is_array($row['roles'] ?? null) || ($row['storage'] === 'physical32' && count($row) !== 6)) throw $invalid;
		foreach (['binders', 'fields', 'methods'] as $key) {
			if (!is_array($row[$key] ?? null) || !$row[$key]) throw $invalid;
			foreach ($row[$key] as $label => $_) if (!is_string($label)) throw $invalid;
		}
		$parts = array_map(self::identifier(...), explode('\\', $name));
		$short = array_pop($parts);
		$text = $parts ? 'namespace ' . implode('\\', $parts) . '; ' : '';
		$where = [];
		foreach ($row['binders'] as $binder => $constraint) {
			if (library_constraint_profile::record->flags($constraint) === null) throw $invalid;
			$where[] = self::identifier($binder) . ':' . self::identifier($constraint);
		}
		$types = $row['storage'] === 'physical32' ? Record_Storage::declarations($name, $row, implode(',', $where), $text, $private) : [];
		$text .= "data struct $short<" . implode(',', array_keys($row['binders'])) . '> where ' . implode(',', $where);
		$roles = [];
		foreach ($row['roles'] as $role => $args) {
			if (!is_string($role) || !is_array($args) || !array_is_list($args) || !array_all($args, static fn($arg): bool => is_string($arg))) throw $invalid;
			$roles[] = self::identifier($role) . '<' . implode(',', array_map(self::identifier(...), $args)) . '>';
		}
		if ($roles) $text .= ' implements ' . implode(',', $roles);
		$text .= " {\n";
		foreach ($row['fields'] as $field => $binder) {
			if (isset($types[$field])) {
				$text .= "private $types[$field] $" . self::identifier($field) . ";\n";
				continue;
			}
			if (!is_string($binder) || ($binder !== 'int' && !isset($row['binders'][$binder]))) throw new \RuntimeException('Unknown field binder');
			$text .= "private buffer<$binder> $" . self::identifier($field) . ";\n";
		}
		foreach ($row['methods'] as $method => $api) {
			if (!is_array($api)) throw $invalid;
			self::validate($row, $method, $api);
			$params = [];
			foreach ($api['parameters'] as $label => [$type,$mode]) {
				if (!is_string($label)) throw $invalid;
				$borrow = match ($mode) {
					'value'=>false, 'readonly_reference'=>true,
					default=>throw new \RuntimeException('Invalid member mode'),
				};
				$params[] = ($borrow ? 'const ' : '') . self::identifier($type) . ($borrow ? ' &$' : ' $') . self::identifier($label);
			}
			$text .= 'public function ' . self::identifier($method) . '(' . implode(',', $params) . '):' . self::identifier($api['result']) . " {}\n";
		}
		return $text . '}';
	}

	/** @return array<string,ast_file_node> */
	public static function collect(compilation_session $session, ?declaration_sink $sink = null): array
	{
		$files = [];
		foreach ($session->type_availability->records as $name => [$module,$row]) {
			if (($file = $session->type_availability->nominal_headers[$name] ?? null) !== null) {
				if (Library_Inline_Record::requires_collections($row)) {
					$file->type_availability->bind_archive_vector_field($session->type_availability);
				}
				if ($sink !== null) foreach ($file->published_declarations() as $declaration) $sink->discovered($declaration);
				$files[$file->source()->path] = $file;
				continue;
			}
			$physical = ($row['storage'] ?? null) === 'physical32';
			if (!Generic_Policy::compact_buffers() || (!$physical && ($row['storage'] ?? null) !== 'compact32')) throw new \RuntimeException('Incompatible record storage');
			$sparse = $session->sparse_cursor_archive !== null && $module === Llvm2_Sparse_Provider::MODULE && $name === Llvm2_Sparse_Provider::RECORD;
			if ($session->runtime_2 && !$sparse) self::validate_tagged_record($module, $name, $row);
			elseif (($row['version'] ?? null) !== ($physical ? 3 : 2) || empty($row['methods'])) throw new \RuntimeException('Invalid record interface');
			$path = 'interface_' . hash('sha256', "$module/$name") . '.phs';
			$private = [];
			$source = new source_file($path, self::declaration($name, $row, $private), flavor::php);
			$availability = $session->type_availability;
			if ($sparse) $availability = $availability->with_buffer_operations()->with_sparse_cursor();
			$file = (new Source_Frontend())->collect($source, null, $physical ? $availability->with_record_layout($private) : $availability);
			$family = $file->declaration_nodes[count($private)];
			$plans = [];
			foreach ($family->methods as $key => $method) {
				$api = $row['methods'][$key];
				$projection = record_projection::installed($api['projection']);
				$uses = $api['uses'];
				$plan = new shared_generic_plan($method->name(), array_fill(0, count($projection->places), 0),
					$api['binder'], false, [], snapshots:$api['snapshots'], collection:$api['collection'] === null ? null : generic_collection_projection::from($api['collection']),
					fixed_result:$api['fixed'],
					removal:isset($uses['remove']), replacement:isset($uses['replace']), insert:isset($uses['insert']),
					equality:$api['equality'], record:$projection, writes:$api['writes']);
				$plan->qualify($module, true);
				if (self::method_symbol($plan, $session->runtime_2) !== $api['symbol']) throw new \RuntimeException('Invalid member identity');
				$plans[$key] = $plan;
			}
			// Only records from the selected collections archive can inherit its access grants.
			$standard = !$session->runtime_2 && $module === 'collections'
				? array_search($name, $session->type_availability->standard_collections, true) : false;
			$grants = $standard === false ? 0 : $session->type_availability->collection_access[$standard];
			$family->install($plans, $standard === false ? null : $standard, $grants);
			if ($sink) foreach ($file->published_declarations() as $declaration) $sink->discovered($declaration);
			$files[$path] = $file;
		}
		return $files;
	}
}
