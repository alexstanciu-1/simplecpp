<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Native projection kinds, including the field operations in schema 2 SDKs. */
enum collection_abi
{
	case arguments;
	case join;
	case query;
	case scan;
	case match_row;
	case capture_row;
	case capture_matrix;
	case capture_rows;
	case capture_columns;
	case match_rows;
	case match_columns;
	case split_rows;
	case filter_rows;
	case replace_rows;
	case grep_rows;
	case grep_map;
	case filter_map;
	case replace_map;
	case ordered_rules;
	case callback;
	case write_csv;
	case list_option;
	case list_input;
	case list_with_tail;
	case start_process;
	case open_channel;
	case split_php;
	case split_cpp;
	case split_js;
	case csv;

	/** The result selects its one physical writer. Rule keys do not participate. */
	public static function rule_writer(runtime_function $binding): string
	{
		$subject = $binding->parameters[2];
		$key = $subject instanceof hash_type_definition ? $subject->key_type : null;
		$filter = $binding->name() === 'preg_filter';
		return 'scpp_rules_' . match (true) {
			$subject === type_string::instance() => $filter ? 'filter' : 'replace',
			$subject instanceof type_mixed && $filter => 'mixed',
			$key === type_string::instance() => 'text',
			$key === type_int64::instance() || ($filter && $subject instanceof vector_type_definition) => 'word',
			$subject instanceof vector_type_definition => 'list',
			default => throw new \LogicException('Unpublished rule subject'),
		};
	}

	/** Match generated contracts before substituting the selected SDK's concrete vector. */
	public static function signature(runtime_function $fn): self
	{
		$vector = type_vector_string::instance();
		$text = type_string::instance();
		$params = $fn->parameters;
		$result = $fn->return_type_def();
		$source = $params[0] ?? null;
		if ($result === $text && $fn->required_parameters === 2) {
			$values = $source === $text ? ($params[1] ?? null) : $source;
			if (count($params) === 2 && ($source === $text || $params[1] === $text)
				&& ($values === $vector || ($values instanceof hash_type_definition && $values->value_type === $text))) {
				return self::join;
			}
		}
		if ($result === $text && $fn->name() === 'http_build_query' && $fn->required_parameters === 1
			&& ($source instanceof vector_type_definition || $source instanceof hash_type_definition)
			&& array_slice($params, 1) === [$text, type_nullable_string::instance(), type_int64::instance()]) {
			return self::query;
		}
		if ($result->result_protocol()?->payload_type === $vector && $params === [$text] && $fn->required_parameters === 1
			&& in_array($result->family, ['result', 'result_or_false'], true)) {
			return self::scan;
		}
		if ($fn->required_module === 'runtime-regex') {
			$integer = type_int64::instance();
			$rows = $result->result_protocol()?->payload_type;
			if ($rows instanceof hash_type_definition && $rows->value_type === $text && $rows->key_type === $text
				&& $fn->name() === 'regex_match_named' && $params === [$text, $text, $integer]
				&& $result->family === 'result_or_false' && $fn->required_parameters === 2) return self::match_row;
			if ($rows instanceof hash_type_definition && $rows->value_type === $text && $result->family === 'result_or_false') {
				$input = $params[2] ?? null;
				if ($rows->key_type === $integer && $params === [$text, $vector] && $fn->required_parameters === 2
					&& $fn->is_const_reference(1) && !$fn->is_reference(1)) return self::grep_map;
				if (($input === $rows || ($input === $vector && $rows->key_type === $integer))
					&& $params === [$text, $text, $input, $integer, $integer] && $fn->required_parameters === 3
					&& $fn->is_const_reference(2) && !$fn->is_reference(2) && $fn->is_reference(4)) {
					return match ($fn->name()) {
						'preg_filter' => self::filter_map,
						'preg_replace' => self::replace_map,
						default => throw new \RuntimeException('Unknown keyed rewrite operation'),
					};
				}
			}
			if ($rows instanceof vector_type_definition && ($rows->element_type === $vector || $rows->element_type instanceof hash_type_definition)
				&& $result->family === 'result_or_false' && $params === [$text, $text, $integer] && $fn->required_parameters === 2) {
				return match ($fn->name()) {
					'regex_match_all', 'regex_match_all_named' => self::match_rows,
					'regex_match_all_pattern_order' => self::match_columns,
					default => throw new \RuntimeException('Unknown nested match producer'),
				};
			}
			if ($fn->name() === 'preg_split_offsets' && $rows instanceof vector_type_definition && $result->family === 'result_or_false'
				&& $params === [$text, $text, $integer, $integer] && $fn->required_parameters === 2) return self::split_rows;
			$rows = $params[2] ?? null;
			if ($result === type_result_or_false_int64::instance() && $fn->required_parameters === 3 && $fn->is_reference(2)
				&& ($rows instanceof vector_type_definition || $rows instanceof hash_type_definition) && $params[0] === $text && $params[1] === $text) {
				$cell = $rows instanceof vector_type_definition ? $rows->element_type : $rows->value_type;
				$nested = $cell instanceof vector_type_definition || $cell instanceof hash_type_definition;
				if (array_slice($params, 3) === [$integer, $integer]) {
					return $nested ? self::capture_matrix : self::capture_row;
				}
				if (!$nested) throw new \RuntimeException('Expected nested capture output');
				if (array_slice($params, 3) === [$integer]) return match ($fn->name()) {
					'preg_match_all_set_order' => self::capture_rows,
					'preg_match_all_pattern_order' => self::capture_columns,
					default => throw new \RuntimeException('Unknown nested capture order'),
				};
			}
		}
		if ($fn->required_module === 'runtime-regex' && $result->result_protocol()?->payload_type === $vector
			&& $result->family === 'result_or_false') {
			$integer = type_int64::instance();
			if ($fn->required_parameters === 2) {
				if ($params === [$text, $text, $integer]) return self::match_row;
				if ($params === [$text, $text, $integer, $integer]) return self::split_rows;
				if ($params === [$text, $vector] && $fn->is_const_reference(1) && !$fn->is_reference(1)) return self::grep_rows;
			}
			if ($fn->required_parameters === 3 && $params === [$text, $text, $vector, $integer, $integer]
				&& $fn->is_const_reference(2) && !$fn->is_reference(2) && $fn->is_reference(4)) return self::replace_rows;
			if ($fn->required_parameters === 3 && $params === [$text, $text, $vector, $integer]
				&& $fn->is_const_reference(2) && !$fn->is_reference(2)) return self::filter_rows;
		}
		// Native resources borrow a read-only list and keep their original result protocol.
		if ($fn->required_module === 'runtime-mysqli' && $source instanceof runtime_handle_type
			&& ($params[1] ?? null) instanceof vector_type_definition && $fn->is_const_reference(1)
			&& !$fn->is_reference(1) && $result === type_bool::instance() && $fn->required_parameters === count($params)) {
			$integer = type_int64::instance();
			if (count($params) === 2 && in_array($params[1]->element_type, [$integer, type_float64::instance(), $text], true)) {
				return self::list_input;
			}
			if ($params[1]->element_type === $integer && array_slice($params, 2) === [$integer, $integer, $text]
				&& $fn->value_tail_types && $fn->borrowed_local === 1) return self::list_with_tail;
		}
		if ($fn->required_module === 'runtime-curl' && $source instanceof runtime_handle_type
			&& $params === [$source, type_int64::instance(), $vector] && $fn->required_parameters === 3
			&& $fn->is_const_reference(2) && !$fn->is_reference(2)
			&& ($result === type_bool::instance() || $result === type_result_bool_t::instance())) return self::list_option;
		if (($params[1] ?? null) === $vector && $fn->is_const_reference(1) && !$fn->is_reference(1)) {
			$integer = type_int64::instance();
			if ($fn->required_module === 'runtime-io' && $source instanceof runtime_handle_type
				&& array_slice($params, 2) === [$text, $text, $text, $text] && $fn->required_parameters === 2
				&& $result === type_result_or_false_int64::instance()) return self::write_csv;
			if ($fn->required_module === 'runtime-process' && $source === $text) {
				if ($params === [$text, $vector, $text] && $fn->required_parameters === 3
					&& $result instanceof runtime_handle_type) return self::open_channel;
				if ($params === [$text, $vector, $text, $integer, $text] && $fn->required_parameters === 4
					&& $result->result_protocol()?->payload_type instanceof runtime_handle_type) return self::start_process;
			}
		}
		if ($result === $vector)
		{
			if ($params === []) {
				return self::arguments;
			}
			if (($fn->name() === 'str_getcsv') && ($fn->required_parameters === 1)
				&& ($params === [$text, $text, $text, $text])) {
				return self::csv;
			}
			if (($fn->name() === 'explode') && ($fn->required_parameters === 2)
				&& ($params === [$text, $text, type_int64::instance()]))
			{
				return match ($fn->adapter_flavor) {
					'php' => self::split_php,
					'cpp' => self::split_cpp,
					'js' => self::split_js,
					default => throw new \RuntimeException('Incompatible collection ABI signature'),
				};
			}
		}
		throw new \RuntimeException('Incompatible collection ABI signature');
	}
}

/** Select only published native signatures that the compact collections SDK supplies. */
final class Collection_IO extends runtime_function
{
	/** PROPERTIES */
	public private(set) collection_abi $abi;
	public private(set) ?owned_callable_type $callback = null;

	/** CONSTRUCTOR */
	/** Preserve the generated source contract while replacing native collection storage and dispatch.
	 * @param list<type_definition>|null $rules */
	public function __construct(public private(set) runtime_function $binding, \Closure $resolve, string $symbol,
		?array $rules /** list<type_definition>|null */ = null)
	{
		$params = $rules ?? $binding->parameters;
		if ($binding instanceof regex_callback_function) {
			$this->abi = collection_abi::callback;
			$row = $binding->callback->signature->inputs[0];
			if ($row instanceof vector_type_definition || $row instanceof hash_type_definition) $row = $resolve($row);
			$this->callback = callable_signature_index::element(new callback_type_definition(type_string::instance(), [$row]));
			if ($binding->table) $params[0] = $resolve($params[0], $this->callback);
			else $params[1] = $this->callback;
		} else $this->abi = $rules === null ? collection_abi::signature($binding) : collection_abi::ordered_rules;
		foreach ($params as $i => $type) {
			if ($type instanceof vector_type_definition || $type instanceof hash_type_definition) {
				$params[$i] = $resolve($type);
			}
		}
		$result = $binding->return_type_def();
		$payload = $result->result_protocol()?->payload_type;
		if ($payload instanceof vector_type_definition || $payload instanceof hash_type_definition) {
			$result = aggregate_result_type_definition::of($result->family, $resolve($payload));
		}
		elseif ($result instanceof vector_type_definition || $result instanceof hash_type_definition) $result = $resolve($result);
		parent::__construct($binding->name(), $params, $result,
			$symbol, '', $binding->adapter_flavor, $binding->required_parameters,
			reference_mask: $binding->reference_mask, const_reference_mask: $binding->const_reference_mask, retains_receiver: false, required_module: $binding->required_module,
			free_receiver: $binding->free_receiver, value_tail_types: $binding->value_tail_types, borrowed_local: $binding->borrowed_local,
			parameter_names: $binding->parameter_names, exact_arguments: $binding->exact_arguments,
			php_argument_labels: $binding->php_argument_labels, php_exact_inputs: $binding->php_exact_inputs);
	}

	/** STATIC METHODS */
	/** The selected subject determines the result storage. The row selection stays independent. */
	public static function renderer(regex_callback_function $binding, \Closure $resolve): self
	{
		$subject = $binding->parameters[$binding->table ? 1 : 2];
		$shape = match (true) {
			$subject === type_string::instance() => 'scalar',
			$subject === type_vector_string::instance() => 'list',
			$subject === type_hash_string_int64::instance() => 'word',
			$subject === type_hash_string_string::instance() => 'text',
			default => throw new \LogicException('Unpublished callback subject'),
		};
		return new self($binding, $resolve, 'scpp_callback_' . $shape);
	}

	/**
	 * Older SDKs provide just the argument producer and join operations.
	 * @param string[] $native
	 * @return string[]
	 */
	public static function operations(array $native /** array<string,string> */, bool $legacy = true): array /** array<string,string> */
	{
		$operations = [];
		$signatures = $outputs = [];
		foreach ($native as $key => $symbol)
		{
			$fn = is_string($key) && str_starts_with($key, 'overload:') ? runtime_overloads::published_variant($key)[0]
				: (is_string($key) ? runtime_functions::resolve($key) : null);
			if (!is_string($symbol) || !preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/D', $symbol)) {
				throw new \RuntimeException('Invalid collection ABI operation');
			}
			$variants = [];
			if ($fn instanceof runtime_overloads) {
				foreach ($fn->by_arity as $group) {
					foreach ($group as $variant) {
						$selector = $variant->parameters[$fn->argument_index];
						if ($selector instanceof vector_type_definition || $selector instanceof hash_type_definition) {
							$variants[$selector::class] = $variant;
						}
					}
				}
			} elseif ($fn instanceof runtime_function) {
				$variants[] = $fn;
			}
			if (!$variants) throw new \RuntimeException('Invalid collection ABI operation');
			foreach ($variants as $variant) {
				$abi = collection_abi::signature($variant);
				if (!$legacy && (in_array($abi, [collection_abi::csv, collection_abi::split_cpp, collection_abi::split_php, collection_abi::split_js], true)
					|| ($abi === collection_abi::join && in_array(type_vector_string::instance(), $variant->parameters, true)))) {
					throw new \RuntimeException('Unexpected native SDK field operation');
				}
				// Explicit row or column order becomes a flag before the native call.
				if ($abi === collection_abi::capture_rows || $abi === collection_abi::capture_columns) $abi = collection_abi::capture_matrix;
				// Input descriptors can vary for a shared operation. Each writer constructs one exact
				// output representation, including writable capture cells and keyed/nested rows.
				$result = $variant->return_type_def();
				$output = match ($abi) {
					collection_abi::capture_row, collection_abi::capture_matrix => $variant->parameters[2],
					// These compact read-only prefixes carry no dynamic cell descriptor.
					collection_abi::list_input => $variant->parameters[1],
					default => $result->result_protocol()?->payload_type ?? $result,
				};
				if (($abi === collection_abi::list_with_tail && !str_ends_with($variant->symbol, '::' . $symbol))
					|| ($signatures[$symbol] ?? $abi) !== $abi || ($outputs[$symbol] ?? $output) !== $output
					|| ($operations[$variant->symbol] ?? $symbol) !== $symbol) {
					throw new \RuntimeException('Incompatible collection ABI signature');
				}
				$signatures[$symbol] = $abi;
				$outputs[$symbol] = $output;
				$operations[$variant->symbol] = $symbol;
			}
		}
		if (!in_array(collection_abi::arguments, $signatures, true) || !in_array(collection_abi::join, $signatures, true)) {
			throw new \RuntimeException('Incomplete collection ABI');
		}
		return $operations;
	}

	/**
	 * Validate every enabled alias against generated source facts and ordinary package declarations.
	 * @param array<string,list<string>> $enabled Export names in increasing supplied arity.
	 * @param array<string,library_function|library_generic> $exports
	 * @param string[] $native
	 * @return array<string,array<int,string>>
	 */
	public static function aliases(array $enabled /** array<string,list<string>> */, array $exports /** array<string,library_function|library_generic> */,
		array $native /** array<string,string> */): array /** array<string,array<uint32,string>> */
	{
		$aliases = [];
		foreach ($enabled as $key => $names) {
			if (!is_string($key) || !is_array($names) || !array_is_list($names)) throw new \RuntimeException('Unknown SDK field alias');
			$source = str_starts_with($key, 'overload:') ? runtime_overloads::published_variant($key)[0] : runtime_functions::resolve($key);
			if (!$source instanceof runtime_function || $source->required_module !== null || isset($native[$source->symbol]) || isset($aliases[$source->symbol])
				|| count($names) !== count($source->parameters) - $source->required_parameters + 1) {
				throw new \RuntimeException("Incompatible SDK field alias: $key");
			}
			foreach ($names as $offset => $name) {
				if (!is_string($name)) throw new \RuntimeException('Expected SDK field export name');
				$arity = $source->required_parameters + $offset;
				$export = 'func:fields\\' . $name;
				$fn = $exports[$export] ?? null;
				if (!$fn instanceof library_function || !$fn->needs_vector() || $source->return_type_def() !== $fn->return_type_def()
					|| array_slice($source->parameters, 0, $arity) !== $fn->parameters) {
					throw new \RuntimeException("Incompatible SDK field export: $name");
				}
				foreach ($fn->parameters as $slot => $type) {
					if ($source->is_reference($slot) || $source->is_const_reference($slot) !== $fn->is_const_reference($slot)) {
						throw new \RuntimeException("Incompatible SDK field parameter: $name");
					}
				}
				$aliases[$source->symbol][$arity] = $export;
			}
		}
		return $aliases;
	}

	public static function published(runtime_function $binding, type_availability $availability): bool
	{
		return isset($availability->collection_io[$binding->symbol]) || isset($availability->collection_aliases[$binding->symbol]);
	}

	/** Select a published overload by the complete application. All applied records share one PHP class. */
	public static function select(record_type_definition $record, runtime_overloads $group, int $arity,
		type_availability $availability): ?runtime_function
	{
		$native = Type_Resolution::published_collection($record);
		if ($native === null) return null;
		$binding = $group->by_arity[$arity][$native::class] ?? null;
		if ($binding === null || $binding->parameters[$group->argument_index] !== $native) return null;
		return self::published($binding, $availability) ? $binding : null;
	}
}
