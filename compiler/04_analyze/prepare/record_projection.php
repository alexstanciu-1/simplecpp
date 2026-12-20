<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical positions for transparent data records. No AST objects survive in the convention. */
final class record_projection
{
	/** PROPERTIES */
	/** @var list<array{int|string,?string}> Parameter, receiver or result and optional member. */
	public private(set) array $places = [];
	/** @var array<string,array{int|string,generic_projection}> */
	public private(set) array $providers = [];
	/** @var array<string,true> */
	private array $reads = [];
	private ?string $table = null;

	/** METHODS */
	/** Select only the receiver and input fields actually read by the prepared operations. */
	public function read(ast_expression $base, ?string $field = null): void
	{
		$id = $base instanceof ast_this_expression ? 'this' : spl_object_id($base->local_binding());
		$this->reads["$id/$field"] = true;
	}

	public function table(string $field): void
	{
		$this->table = $field;
	}

	/** @param list<type_definition> $binders */
	public function require_type(type_definition $type, array $binders, bool $equal = false): bool
	{
		$index = self::position($type, $binders);
		if ($index === null) return false;
		$this->providers["d$index"] = [$index, generic_projection::element];
		if ($equal) {
			if (isset($this->providers['eq']) && $this->providers['eq'][0] !== $index) return false;
			$this->providers['eq'] = [$index, generic_projection::equality];
		}
		return true;
	}

	/** @param list<type_definition> $binders */
	public function finish(ast_function_declaration $fn, array $binders): bool
	{
		foreach ($fn->parameters as $i => $p) {
			if ($p->mode === passing_mode::reference || $p->effective_default() !== null) return false;
			$type = $p->type_def();
			if ($type instanceof record_type_definition) {
				if (!$this->fields($type, $i, spl_object_id($p), $binders)) return false;
			} else {
				if ($type instanceof vector_type_definition) {
					if ($p->mode !== passing_mode::readonly_reference || $type->element_type !== $binders[0]) return false;
					$this->providers['stride'] = [0, generic_projection::storage];
				} elseif (!$this->require_type($type, $binders)) return false;
				$this->places[] = [$i, null];
			}
		}
		if ($fn->has_receiver() && !$this->fields($fn->parent->definition, 'this', 'this', $binders)) return false;
		$result = $fn->return_type_def();
		if ($result instanceof record_type_definition) {
			if (!$this->fields($result, 'out', 'out', $binders)) return false;
		} elseif ($result !== type_bool::instance() && !$this->require_type($result, $binders)) return false;
		if ($this->table !== null) $this->providers['table'] = [$this->table, generic_projection::table];
		$this->reads = [];
		ksort($this->providers);
		return true;
	}

	/** Bind required data members in declaration order. @param list<type_definition> $binders */
	private function fields(record_type_definition $type, int|string $source, int|string $id, array $binders): bool
	{
		$record = $type->declaration;
		if (!$record->is_data || !$record->generic_origin || $record->method('__destruct') || $record->base_reference || $record->is_restricted_union) return false;
		foreach ($record->fields as $name => $field) {
			if ($source !== 'out' && !isset($this->reads["$id/"]) && !isset($this->reads["$id/$name"])) continue;
			if (!($source !== 'out' && $field->type_def() instanceof enum_type_definition) && !($source === 'this' && $name === $this->table) && !$this->require_type($field->type_def(), $binders)) return false;
			$this->places[] = [$source, $name];
		}
		return true;
	}

	/** A shared caller can forward only the providers available in its own convention. */
	public function forwards(shared_generic_plan $child, generic_call_edge $edge): bool
	{
		foreach ($child->projections() as [$slot, $kind]) {
			if ($kind !== generic_projection::element && $kind !== generic_projection::storage) return false;
			if (is_int($slot)) $slot = $edge->arguments[$slot] ?? null;
			if ($slot === null || !isset($this->providers["d$slot"])) return false;
		}
		return true;
	}

	/** Check concrete provider availability before publishing any part of the call graph. */
	public function supplies(ast_function_declaration $header): bool
	{
		foreach ($this->providers as [$slot, $kind]) {
			$type = self::provider_type($header, $slot, $kind);
			if ($kind === generic_projection::table) {
				if (!generic_call_binding::table_policy($type)) return false;
			} elseif ($kind === generic_projection::equality) {
				if (!generic_call_binding::equality_provider($type)) return false;
			} elseif (!generic_call_binding::element_provider($type) || $type instanceof record_type_definition
				|| $type instanceof nullable_type_definition || generic_call_binding::collection($type)) return false;
		}
		foreach ($header->parameters as $p) {
			$type = $p->type_def();
			if ($type instanceof vector_type_definition && (!vector_storage_kind::of($type) || (!vector_storage_kind::transferable($type->element_type) && !$type->element_type instanceof enum_type_definition))) return false;
		}
		return true;
	}

	/** STATIC METHODS */
	public static function applies(ast_function_declaration $fn): bool
	{
		return $fn->generic_method_origin || $fn->return_type_def() instanceof record_type_definition
			|| array_any($fn->parameters, static fn($p) => $p->type_def() instanceof record_type_definition);
	}

	/** Receiver and method parameters have independent identities, even for coincident substitutions. @return list<type_definition> */
	public static function binders(ast_function_declaration $fn): array
	{
		return [...($fn->generic_method_origin ? array_values($fn->parent->generic_arguments) : []), ...array_values($fn->generic_arguments)];
	}

	/** Translate a symbolic type to a stable provider position. @param list<type_definition> $binders */
	public static function position(type_definition $type, array $binders): int|string|null
	{
		$i = array_search($type, $binders, true);
		return $i !== false ? $i : match ($type) {
			type_registry::integer() => 'word',
			type_string::instance() => 'text',
			type_bool::instance() => 'bool',
			default => null,
		};
	}

	/** Recover the concrete provider type at the application boundary. */
	public static function provider_type(ast_function_declaration $header, int|string $slot, generic_projection $kind): type_definition
	{
		if ($kind === generic_projection::table) return $header->parent->fields[$slot]->type_def();
		return match ($slot) {
			'word' => type_registry::integer(),
			'text' => type_string::instance(),
			'bool' => type_bool::instance(),
			default => self::binders($header)[$slot],
		};
	}
}
