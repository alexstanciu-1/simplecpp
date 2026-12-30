<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit ordinary Simple C++ from canonical selector nodes and explicit public names. */
final class Selector_Projection_Source
{
	/** PROPERTIES */
	/** @var array<int,array> Each row records a prepared node's selected shape and source names. */
	private array $rows = [];
	private string $decode;
	private string $encode;

	/** CONSTRUCTOR */
	/** @param prepared_selector_node[] $nodes Canonical declaration order.
	 * @param array<string,mixed> $names
	 */
	public function __construct(array $nodes, array $names, mixed $decode, mixed $encode)
	{
		$this->decode = self::identifier($decode);
		$this->encode = self::identifier($encode);
		if ($this->decode === $this->encode) throw new \RuntimeException('Selector exports must have distinct names');
		$claimed = [$this->decode=>true, $this->encode=>true];
		foreach ($nodes as $index => $node) {
			$row = self::shape($node, $index === 0);
			$roles = $index === 0 ? ['record'] : ($row['object'] ? ['record','cell'] : ['cell']);
			$supplied = $names[$node->path] ?? null;
			if (!$supplied instanceof \stdClass || array_diff($roles, array_keys((array)$supplied))
				|| array_diff(array_keys((array)$supplied), $roles)) {
				throw new \RuntimeException('Expected ' . implode(' and ', $roles) . ' names for selector path ' . self::path($node->path));
			}
			foreach ($roles as $role) {
				$name = self::identifier($supplied->$role);
				if (isset($claimed[$name])) throw new \RuntimeException("Duplicate selector name: $name");
				$claimed[$name] = true;
				$row[$role] = $name;
			}
			$this->rows[$index] = $row;
		}
	}

	/** METHODS */
	/** @return array[] Ordered prepared paths with their explicit public names. */
	public function plan(): array
	{
		return $this->rows;
	}

	/** Emit source only. Ordinary preparation verifies the resulting archive contract. */
	public function render(): string
	{
		$skip = @file_get_contents(__DIR__ . '/selector-skip.phs');
		if ($skip === false) throw new \RuntimeException('The installed selector pull-reader source is missing');
		$sections = [trim($skip)];
		foreach ($this->rows as $id => $row) {
			if ($id !== 0) $sections[] = 'export data struct ' . $row['cell']
				. ' { public readonly bool $Seen; public readonly ' . $this->value_type($row) . ' $Value; }';
			if (!$row['object']) continue;
			$fields = [];
			foreach ($row['children'] as $name => $child) {
				$fields[] = 'public readonly ' . $this->rows[$child]['cell'] . ' $' . $name . ';';
			}
			$sections[] = 'export data struct ' . $row['record'] . ' { ' . implode(' ', $fields) . ' }';
		}
		foreach ($this->rows as $id => $row) {
			if ($row['object']) {
				if ($id !== 0 && !$row['sequence'] && !$row['nullable']) $sections[] = $this->record_default($id, $row);
				$sections[] = $this->record_reader($id, $row);
				$sections[] = $this->record_encoder($id, $row);
			}
			if ($row['sequence']) $sections[] = $this->sequence_reader($id, $row);
		}
		$root = $this->rows[0]['record'];
		$sections[] = <<<PHS
export function {$this->decode}(const string &\$input):result<$root> {
    \$reader = json_pull_reader_create();
    \$file string = "";
    \$opened = \$reader->start(\$input, \$file, 128);
    if (!is_success(\$opened)) return \$opened->error();
    return scpp_selector_read_0(\$reader);
}

export function {$this->encode}(const string &\$input):result<string> {
    \$read = {$this->decode}(\$input);
    if (!is_success(\$read)) return \$read->error();
    \$value $root = \$read;
    return scpp_selector_encode_0(\$value);
}
PHS;
		return implode("\n\n", $sections) . "\n";
	}

	/** @param array $row Prepared selected field. */
	private function value_type(array $row): string
	{
		$element = $row['record'] ?? $row['scalar'];
		if ($row['sequence']) return "vector<$element>";
		return ($row['nullable'] ? '?' : '') . $element;
	}

	/** @param array $row Prepared selected field. */
	private function initial_value(int $id, array $row): string
	{
		if ($row['nullable']) return 'null';
		if ($row['sequence']) return '[]';
		if ($row['object']) return "scpp_selector_default_$id()";
		return match ($row['scalar']) {
			'int'=>'0',
			'bool'=>'false',
			'string'=>'""',
		};
	}

	/** @param array $row Prepared object. @return string[] */
	private function staged_cells(array $row): array
	{
		$lines = [];
		foreach ($row['children'] as $id) {
			$child = $this->rows[$id];
			$value = $this->value_type($child);
			$initial = $this->initial_value($id, $child);
			$captured = $child['sequence'] ? "move(\$initial_$id)" : "\$initial_$id";
			$lines[] = "    \$initial_$id $value = $initial;";
			$lines[] = "    \$cell_$id {$child['cell']} = {Seen:false, Value:$captured};";
		}
		return $lines;
	}

	/** @param array $row Prepared object. @return string[] */
	private function return_record(array $row): array
	{
		$fields = [];
		foreach ($row['children'] as $name => $id) $fields[] = "$name:\$cell_$id";
		return ['    $value ' . $row['record'] . ' = {' . implode(', ', $fields) . '};', '    return $value;', '}'];
	}

	/** @param array $row Prepared object. */
	private function record_default(int $id, array $row): string
	{
		return implode("\n", ["function scpp_selector_default_$id():{$row['record']} {",
			...$this->staged_cells($row), ...$this->return_record($row)]);
	}

	/** Emit source checks for a selected field, preserving Seen separately from its payload.
	 * @param array $row Prepared selected field.
	 * @return string[]
	 */
	private function read_member(string $field, int $id, array $row): array
	{
		$name = self::quoted($field);
		$cell = $row['cell'];
		$result = ["        if (\$name === $name) {"];
		if ($row['nullable']) {
			$result[] = <<<PHS
            \$kind_read = \$reader->kind();
            if (!is_success(\$kind_read)) return \$kind_read->error();
            \$kind string = \$kind_read;
            if (\$kind === "null") {
                \$null_read = \$reader->read_null();
                if (!is_success(\$null_read)) return \$null_read->error();
                \$null_cell $cell = {Seen:true, Value:null};
                \$cell_$id = \$null_cell;
                continue;
            }
PHS;
		}
		$operation = $row['sequence'] ? "scpp_selector_sequence_$id(\$reader)" : $this->read_value($id, $row);
		$result[] = "            \$read = $operation;";
		$result[] = '            if (!is_success($read)) return $read->error();';
		if ($row['sequence']) {
			$result[] = "            \$captured $cell = \$read;";
		} else {
			$type = $row['record'] ?? $row['scalar'];
			$result[] = "            \$payload $type = \$read;";
			$result[] = "            \$captured $cell = {Seen:true, Value:\$payload};";
		}
		$result[] = "            \$cell_$id = \$captured;";
		return [...$result, '            continue;', '        }'];
	}

	/** @param array $row Prepared scalar or object. */
	private function read_value(int $id, array $row): string
	{
		if ($row['object']) return "scpp_selector_read_$id(\$reader)";
		$method = match ($row['scalar']) {
			'int'=>'read_integer',
			'bool'=>'read_boolean',
			'string'=>'read_string',
		};
		return "\$reader->$method()";
	}

	/** Traverse declarations rather than wire field order when publishing the result.
	 * @param array $row Prepared object.
	 */
	private function record_reader(int $id, array $row): string
	{
		$lines = ["function scpp_selector_read_$id(const json_pull_reader &\$reader):result<{$row['record']}> {", ...$this->staged_cells($row)];
		$lines[] = <<<'PHS'
    $opened = $reader->begin_object();
    if (!is_success($opened)) return $opened->error();
    while (true) {
        $next = $reader->next_property();
        if (!is_success($next)) return $next->error();
        $more bool = $next;
        if (!$more) break;
        $key = $reader->property_name();
        if (!is_success($key)) return $key->error();
        $name string = $key;
PHS;
		foreach ($row['children'] as $name => $child) array_push($lines, ...$this->read_member($name, $child, $this->rows[$child]));
		$skipped = array_diff_key($row['known'], $row['children']);
		if ($skipped) {
			$condition = implode(' || ', array_map(static fn(string $name): string => '$name === ' . self::quoted($name), array_keys($skipped)));
			$lines[] = <<<PHS
        if ($condition) {
            \$ignored = skip_projection_value(\$reader);
            if (!is_success(\$ignored)) return \$ignored->error();
            continue;
        }
PHS;
		}
		$lines[] = <<<'PHS'
        $message string = "unknown field";
        $error = $reader->reject($message);
        return $error->error();
    }
PHS;
		if ($id === 0) $lines[] = <<<'PHS'
    $finished = $reader->finish_document();
    if (!is_success($finished)) return $finished->error();
PHS;
		foreach ($row['children'] as $name => $child) {
			if (!$row['known'][$name]) continue;
			$message = self::quoted('missing required field: ' . $name);
			$lines[] = <<<PHS
    if (!\$cell_{$child}->Seen) {
        \$message string = $message;
        \$error = \$reader->reject(\$message);
        return \$error->error();
    }
PHS;
		}
		return implode("\n", [...$lines, ...$this->return_record($row)]);
	}

	/** @param array $row Prepared sequence. */
	private function sequence_reader(int $id, array $row): string
	{
		$type = $this->value_type($row);
		$element = $row['record'] ?? $row['scalar'];
		$operation = $this->read_value($id, $row);
		$cell = $row['cell'];
		return <<<PHS
function scpp_selector_sequence_$id(const json_pull_reader &\$reader):result<$cell> {
    \$opened = \$reader->begin_array();
    if (!is_success(\$opened)) return \$opened->error();
    \$items $type = [];
    while (true) {
        \$next = \$reader->next_element();
        if (!is_success(\$next)) return \$next->error();
        \$more bool = \$next;
        if (!\$more) break;
        \$read = $operation;
        if (!is_success(\$read)) return \$read->error();
        \$item $element = \$read;
        \$items[] = \$item;
    }
    \$published $cell = {Seen:true, Value:move(\$items)};
    return \$published;
}
PHS;
	}

	/** Emit a checked encoder with keys in prepared declaration order. @param array $row */
	private function record_encoder(int $id, array $row): string
	{
		$lines = ["function scpp_selector_encode_$id(const {$row['record']} &\$view):result<string> {",
			'    $out string = "{";', '    $separator string = "";'];
		foreach ($row['children'] as $name => $child) {
			$key = self::quoted(self::quoted($name) . ':');
			$selected = $this->rows[$child];
			$value = "\$value_$child";
			$lines[] = "    if (\$view->{$name}->Seen) {";
			$lines[] = "        \$out .= \$separator . $key;";
			$lines[] = '        $separator = ",";';
			$lines[] = "        $value = \$view->{$name}->Value;";
			if ($selected['sequence']) {
				$lines[] = '        $out .= "[";';
				$lines[] = '        $item_separator string = "";';
				$lines[] = "        foreach ($value as \$item) {";
				$lines[] = '            $out .= $item_separator;';
				array_push($lines, ...$this->encoded_value($child, $selected, '$item', '            '));
				$lines[] = '            $item_separator = ",";';
				$lines[] = '        }';
				$lines[] = '        $out .= "]";';
			} elseif ($selected['nullable']) {
				$type = $selected['record'] ?? $selected['scalar'];
				$conversion = match ($type) {
					'int'=>"(int)$value",
					'string'=>"$value ?? \"\"",
					default=>$value,
				};
				$lines[] = "        if ($value === null) \$out .= \"null\";";
				$lines[] = '        else {';
				$lines[] = "            \$payload $type = $conversion;";
				array_push($lines, ...$this->encoded_value($child, $selected, '$payload', '            '));
				$lines[] = '        }';
			} else {
				array_push($lines, ...$this->encoded_value($child, $selected, $value, '        '));
			}
			$lines[] = '    }';
		}
		return implode("\n", [...$lines, '    return $out . "}";', '}']);
	}

	/** @param array $row Prepared scalar or object. @return string[] */
	private function encoded_value(int $id, array $row, string $value, string $indent): array
	{
		$call = $row['object'] ? "scpp_selector_encode_$id($value)" : "json_encode($value)";
		return ["$indent\$read = $call;", $indent . 'if (!is_success($read)) return $read->error();',
			$indent . '$encoded string = $read;', $indent . '$out .= $encoded;'];
	}

	/** STATIC METHODS */
	/** @return array<string,mixed> Classify canonical scalar payloads, readonly children and compact vectors. */
	private static function shape(prepared_selector_node $node, bool $root): array
	{
		$type = $node->type;
		$object = $type instanceof record_type_definition;
		$sequence = $node->field !== null && selector_sequence_element($node->field, true) !== null;
		$nullable = $node->shared_handle !== null && !$node->shared_handle->required || $type instanceof nullable_type_definition;
		$payload = $type instanceof nullable_type_definition ? $type->resolved_payload() : $type;
		$scalar = match ($payload) {
			type_int64::instance() => 'int',
			type_bool::instance() => 'bool',
			type_string::instance() => 'string',
			default => null,
		};
		if ((!$object && $scalar === null) || ($sequence && ($nullable || (!$object && $scalar !== 'int')))
			|| ($nullable && $scalar === 'bool') || ($root && !$node->children)
			|| ($object && (!$type->declaration->is_data || ($node->children === [] && !$nullable)))) {
			throw new \RuntimeException('Unsupported typed selector shape at ' . self::path($node->path) . " ({$type->name})");
		}
		$known = [];
		if ($object) foreach (selector_fields_in_order($type) as $name => $field) {
			if (!$field->is_private && !$field->is_protected) $known[$name] = $field->required_data_input();
		}
		return ['path'=>$node->path,'type'=>$type->name,'object'=>$object,'sequence'=>$sequence,'nullable'=>$nullable,
			'scalar'=>$scalar,'children'=>$node->children,'known'=>$known];
	}

	private static function identifier(mixed $name): string
	{
		if (!is_string($name) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name) || str_starts_with($name, 'scpp_selector_')) {
			throw new \RuntimeException('Expected an explicit Simple C++ identifier for each selector export and type');
		}
		return $name;
	}

	private static function path(string $path): string
	{
		return $path === '' ? '<root>' : $path;
	}

	private static function quoted(string $value): string
	{
		return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
	}
}
