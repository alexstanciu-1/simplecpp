<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../04_analyze/prepare/shared_generics.php';
require_once __DIR__ . '/../04_analyze/prepare/record_projection.php';

/** Declaration-only record interfaces. The regular record parser owns specialization and method binding. */
final class Library_Record
{
	/** @return array<string,array> */
	public static function headers(prepared_program $program): array
	{
		$records = [];
		foreach ($program->files as $file) foreach ($file->declaration_nodes as $family) {
			if (!$family instanceof ast_generic_record_declaration || !$family->exported) continue;
			$fields = $methods = $binders = [];
			foreach ($family->generic_parameters as $name => $flags) {
				$binders[$name] = match ($flags) {
					Generic_Capabilities::IMPLICIT_ELEMENT, Generic_Capabilities::ELEMENT => 'Element',
					Generic_Capabilities::HASH_KEY => 'HashKey',
					Generic_Capabilities::INTEGER => 'Integer',
					default => throw new \RuntimeException("Unsupported record constraint: $name"),
				};
			}
			foreach ($family->fields as $name => $field) {
				$type = $field->type_reference;
				$child = $type->first_child;
				if (defined('SCPP_SPARSE_STUDY') && $type->name === 'sparse_buffer' && $field->is_private && !$field->initializer && !$field->is_readonly) {
					$owner = array_values($family->methods)[0]->shared_body->parent;
					$storage = $owner->fields[$name]->type_def();
					$components = [];
					foreach ($storage->components() as $part) {
						$position = array_search($part, $owner->generic_arguments, true);
						if ($position === false) throw new \RuntimeException('Unbound physical member');
						$components[] = $position;
					}
					if (!$components) throw new \RuntimeException('Expected a plain product of bound fields');
					$fields[$name] = ['sparse' => $child->spelling(), 'components'=>$components, 'members'=>array_keys($storage->element_type->declaration->fields), 'owner'=>'sparse'];
					continue;
				}
				if (!$field->is_private || $field->initializer || $field->is_readonly || $type->name !== 'buffer'
					|| !$child || $child->next_sibling || (!isset($binders[$child->name]) && $child->name !== 'int')) throw new \RuntimeException("Expected private buffer field: $name");
				$fields[$name] = $child->name;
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
					'symbol'=>'scpp_g_' . Link_Identity::symbol($plan->link_name), 'projection'=>$plan->record->interface_data(),
					'snapshots'=>$plan->snapshots,'uses'=>$plan->uses, 'collection'=>$plan->collection, 'fixed'=>$plan->fixed_result,
					'binder'=>$plan->result, 'writes'=>$plan->writes, 'equality'=>$plan->equality];
			}
			if (!$fields || !$methods) throw new \RuntimeException('Expected exported storage and methods');
			if (!Generic_Policy::compact_buffers()) throw new \RuntimeException('Record exports require compact buffer storage');
			$row = ['version'=>2,'storage'=>'compact32','roles'=>$family->roles,'binders'=>$binders,'fields'=>$fields,'methods'=>$methods];
			if (defined('SCPP_SPARSE_STUDY') && array_filter($fields, 'is_array')) {
				// Experimental host binding cannot be consumed as an installed compact SDK.
				$row['storage'] = 'private_sparse';
			} else self::declaration($family->name(), $row);
			$records[$family->name()] = $row;
		}
		ksort($records);
		return $records;
	}

	/** Bind a private sparse field through the same product descriptor on both targets. */
	public static function sparse_binding(array $record, string $field, string $descriptor): string
	{
		$storage = $record['fields'][$field];
		if (!defined('SCPP_SPARSE_STUDY') || $record['storage'] !== 'private_sparse'
			|| ($storage['owner'] ?? null) !== 'sparse' || !$storage['components']
			|| count($storage['members']) !== count($storage['components'])) throw new \LogicException('Invalid sparse product');
		$children = [];
		foreach ($storage['components'] as $name) {
			if (!isset($record['binders'][$name])) throw new \LogicException('Unbound product field');
			$children[] = '&scpp_ir::buffer_owner<' . self::identifier($name) . '>::layout';
		}
		$n = count($children);
		$id = self::identifier($descriptor);
		return "    inline static const sparse::Record<$n> $id = sparse::Record<$n>({" . implode(',', $children) . "});\n"
			. "    sparse::Owner<$id> " . self::identifier($field) . ";\n";
	}

	private static function identifier(string $name): string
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
		if (!is_array($projection) || !is_array($api['parameters'] ?? null)
			|| ($index === false && !in_array($result, ['int', 'bool', 'void'], true))
			|| $api['binder'] !== ($index === false ? null : $index)
			|| $api['fixed'] !== in_array($result, ['int', 'bool'], true)
			|| !is_bool($projection['mutates_receiver'] ?? null) || !is_int($api['snapshots'] ?? null) || $api['snapshots'] < 0
			|| !is_array($projection['vectors'] ?? null) || !is_array($projection['providers'] ?? null)
			|| ($projection['exact'] ?? null) !== [] || !is_array($api['uses'] ?? null)
			|| array_diff_key($api['uses'], array_flip(['insert', 'replace', 'remove']))) throw $invalid;
		$places = [];
		foreach (array_values($api['parameters']) as $i => $param) {
			if (!in_array($param[0] ?? null, [...$binders, 'int', 'bool'], true)) throw $invalid;
			$places[] = [$i, null];
		}
		foreach ($row['fields'] as $name => $binder) {
			if (array_key_exists($name, $projection['vectors'])) $places[] = ['this', $name];
		}
		if ($places !== ($projection['places'] ?? null)) throw $invalid;
		foreach ($projection['vectors'] as $field => $slot) {
			if (is_array($row['fields'][$field] ?? null) && $slot === 'sparse_' . $field) continue;
			$element = $slot === 'word' ? 'int' : (is_int($slot) ? ($binders[$slot] ?? null) : null);
			if (!$element || ($row['fields'][$field] ?? null) !== $element) throw $invalid;
		}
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
				|| $kind === 'buffer' && is_string($slot) && str_starts_with($slot, 'sparse_')
					&& is_array($row['fields'][substr($slot, 7)] ?? null)
				|| $slot === 'word' && in_array($kind, ['buffer', 'stride'], true)
				|| $kind === 'element' && in_array($slot, ['word','bool'], true))) throw $invalid;
		}
		foreach ($row['roles'] as $role => $_) {
			if (Collection_Roles::observation($role, $method) && $projection['mutates_receiver']) throw $invalid;
		}
	}

	/** Recreate only checked signature tokens for the ordinary generic header parser. @param array<string,mixed> $row */
	private static function declaration(string $name, array $row): string
	{
		if (empty($row['binders']) || empty($row['fields']) || !is_array($row['roles'] ?? null)
			|| array_diff($row['binders'], ['Element','HashKey','Integer'])) throw new \RuntimeException('Invalid record header');
		$parts = array_map(self::identifier(...), explode('\\', $name));
		$short = array_pop($parts);
		$text = $parts ? 'namespace ' . implode('\\', $parts) . '; ' : '';
		$where = [];
		foreach ($row['binders'] as $binder => $constraint) {
			$where[] = self::identifier($binder) . ':' . self::identifier($constraint);
		}
		$products = [];
		foreach ($row['fields'] as $field => $storage) {
			if (!is_array($storage)) continue;
			if (!defined('SCPP_SPARSE_STUDY') || $row['storage'] !== 'private_sparse'
				|| ($storage['owner'] ?? null) !== 'sparse' || !is_array($storage['components'] ?? null)
				|| !is_array($storage['members'] ?? null) || !$storage['components']
				|| !array_is_list($storage['members']) || !array_is_list($storage['components'])
				|| count(array_unique($storage['members'])) !== count($storage['members'])
				|| count($storage['components']) !== count($storage['members'])) throw new \RuntimeException('Invalid product');
			$product = 'Product_' . hash('sha256', "$name/$field");
			$types = implode(',', array_keys($row['binders']));
			$products[$field] = "$product<$types>";
			$text .= "data struct $product<$types> where " . implode(',', $where) . " {\n";
			foreach ($storage['components'] as $i => $type) {
				if (!isset($row['binders'][$type])) throw new \RuntimeException('Invalid member type');
				$text .= "public $type $" . self::identifier($storage['members'][$i]) . ";\n";
			}
			$text .= "}\n";
		}
		$text .= "data struct $short<" . implode(',', array_keys($row['binders'])) . '> where ' . implode(',', $where);
		$roles = [];
		foreach ($row['roles'] as $role => $args) {
			$roles[] = self::identifier($role) . '<' . implode(',', array_map(self::identifier(...), $args)) . '>';
		}
		if ($roles) $text .= ' implements ' . implode(',', $roles);
		$text .= " {\n";
		foreach ($row['fields'] as $field => $binder) {
			if (isset($products[$field])) {
				$text .= "private sparse_buffer<$products[$field]> $" . self::identifier($field) . ";\n";
				continue;
			}
			if ($binder !== 'int' && !isset($row['binders'][$binder])) throw new \RuntimeException('Unknown field binder');
			$text .= "private buffer<$binder> $" . self::identifier($field) . ";\n";
		}
		foreach ($row['methods'] as $method => $api) {
			self::validate($row, $method, $api);
			$params = [];
			foreach ($api['parameters'] as $label => [$type,$mode]) {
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
			if (!Generic_Policy::compact_buffers() || (($row['storage'] ?? null) !== 'compact32'
				&& !(defined('SCPP_SPARSE_STUDY') && $row['storage'] === 'private_sparse'))) throw new \RuntimeException('Incompatible record storage');
			if (($row['version'] ?? null) !== 2 || empty($row['methods'])) throw new \RuntimeException('Invalid record interface');
			$path = 'interface_' . hash('sha256', "$module/$name") . '.phs';
			$source = new source_file($path, self::declaration($name, $row), flavor::php);
			$file = (new Source_Frontend())->collect($source, null, $row['storage'] === 'private_sparse' ? $session->type_availability->with_buffer_operations() : $session->type_availability);
			$family = $file->declaration_nodes[array_key_last($file->declaration_nodes)];
			$plans = [];
			foreach ($family->methods as $key => $method) {
				$api = $row['methods'][$key];
				$projection = record_projection::installed($api['projection']);
				$uses = $api['uses'];
				$plan = new shared_generic_plan($method->name(), array_fill(0, count($projection->places), 0),
					$api['binder'], false, [], snapshots:$api['snapshots'], collection:$api['collection'], fixed_result:$api['fixed'],
					removal:isset($uses['remove']), replacement:isset($uses['replace']), insert:isset($uses['insert']),
					equality:$api['equality'], record:$projection, writes:$api['writes']);
				$plan->qualify($module, true);
				if ('scpp_g_' . Link_Identity::symbol($plan->link_name) !== $api['symbol']) throw new \RuntimeException('Invalid member identity');
				$plans[$key] = $plan;
			}
			$standard = array_search($name, $session->type_availability->standard_collections, true);
			$family->install($plans, $standard === false ? null : $standard, $session->type_availability->collection_access[$standard] ?? 0);
			if ($sink) foreach ($file->published_declarations() as $declaration) $sink->discovered($declaration);
			$files[$path] = $file;
		}
		return $files;
	}
}
