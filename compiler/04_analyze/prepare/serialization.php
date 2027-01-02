<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Checks record schemas for encoding and decoding.
 * Stage 3. Resolve concrete and substituted encoder fields against the same schema.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::TYPES, Responsibility::OPERATIONS)]
#[MigrationPending('M15')]
trait Preparation_Serialization
{
	/**
	 * Resolve field encoders using the active module's published overloads.
	 * Stage 3. Resolve concrete and substituted encoder fields against the same schema.
	 */
	#[Migrated('M15')]
	#[Action('record_encoder')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CALL)]
	private function record_encoder(json_encoder_overloads $encoders, type_definition $input, ast_expression $site): ?runtime_function
	{
		$record = Resolved_Value::declared_record($input);
		if ($record === null) return null;
		if ($record->declaration->data_constructor === null || $record->constructor() !== null) return null;
		$seen = $lists = [];
		$this->check_encode_schema($record, $encoders->by_arity[1], $site, $seen, $lists);
		$this->dependencies?->watch($this->symbols->entry($record->declaration->symbol_key()), $this->owner, dependency_use::record_json_encode->value);
		$variants = $encoders->by_arity[1];
		$published = reset($variants);
		return new record_encode_function($record, $input, $published, $encoders, $lists,
			$site->root()->type_availability->json_record_encoders());
	}

	/**
	 * Resolve an explicit type and watch the schema used by the native reader.
	 * Stage 3. Retain field diagnostics when sharing decoder selection across substitutions.
	 */
	#[Migrated('M15')]
	#[Action('record_decoder')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CALL)]
	private function record_decoder(ast_call_expression $call, json_decoder_contract $contract): runtime_function
	{
		if ($call->source()->flavor !== flavor::php) {
			$marker = $call->arguments[1] ?? null;
			$python_name = $call->source()->flavor === flavor::python && $marker instanceof ast_name_expression
				&& !$this->resolve_value_name($marker, null, false);
			if (count($call->arguments) !== 2 || !($marker instanceof ast_type_marker || $python_name)) {
				throw new diagnostic($call->source(), $call->byte_start(), 'json_decode_as requires text and a data record type marker');
			}
			$entry = $this->symbols->entry($marker->lexical_root()->type_key($marker->name));
			$this->dependencies?->watch($entry, $this->owner);
			$node = $entry->declaration();
			if (!$node instanceof ast_record_declaration) {
				throw new diagnostic($marker->source(), $marker->byte_start(), 'json_decode_as requires a concrete data record type');
			}
			return $this->decode_text_binding($call, $node, $contract, $marker);
		}
		if (count($call->generic_arguments) !== 1 || count($call->arguments) !== 1) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Use json_decode_as<Record>(text) with one type argument and one text argument');
		}
		$type_site = $call->generic_arguments[0];
		$type = Type_Resolution::named($type_site, $this->symbols, $this->owner->scope->namespace, $this->owner, $this->dependencies);
		$record = Resolved_Value::declared_record($type);
		if ($record === null || $record->default_type() !== $type
			|| (($contract->nominal_text !== null || $contract->nominal_text_error !== null)
				&& $record->application?->origin->standard_family !== null)) {
			throw new diagnostic($type_site->source(), $type_site->byte_start(), 'json_decode_as requires a concrete data record type');
		}
		return $this->decode_text_binding($call, $record->declaration, $contract, $type_site);
	}

	/** The installed nominal reader uses the published scalar category even without native structural methods. */
	private static function nominal_json_reader(type_definition $type): ?string
	{
		return match ($type->scalar_kind()) {
			value_kind::string => 'read_string',
			value_kind::boolean => 'read_boolean',
			default => $type->signed_word_scalar() ? 'read_integer' : null,
		};
	}

	/** Watch each reachable schema once, including recursive owner fields. @param prepared_decode_schema[] $records
	 * @param array<string,structural_collection> $lists */
	public static function check_decode_schema(record_type_definition $record, ast_node $site, scope $symbols, ?Dependency_Watches $dependencies,
		dependency_watcher $owner, array &$records /** array<string,prepared_decode_schema> */, bool $json = false,
		array &$lists /** array<string,structural_collection> */ = [], bool $nominal_text = false, ?json_decoder_contract $contract = null): void
	{
		if (isset($records[$record->name])) return;
		// Register before visiting children so a recursive owner reuses this schema.
		$schema = $records[$record->name] = new prepared_decode_schema($record);
		$node = $record->declaration;
		$uses = dependency_use::record_decode->value;
		if ($json) $uses |= dependency_use::record_json_decode->value | dependency_use::record_result->value;
		$dependencies?->watch($symbols->entry($node->symbol_key()), $owner, $uses);
		if ($node->is_abstract || $node->data_constructor === null || $record->constructor() !== null) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Decoding requires a concrete data record with a generated constructor');
		}
		if ($json && !$site->root()->type_availability->allows_structural_input('runtime-json', $record)) {
			throw new diagnostic($site->source(), $site->byte_start(), 'No installed JSON decoder for ' . $record->diagnostic_name());
		}
		$record->require_destruction($site, true);
		for ($base = $record->base(); $base !== null; $base = $base->base()) {
			$dependencies?->watch($symbols->entry($base->declaration->symbol_key()), $owner);
		}
		foreach ($node->data_constructor->parameters as $field) {
			$type = $field->storage_type();
			if ($nominal_text && Collection_Roles::standard($type, Generic_Capabilities::POSITIONAL)
				&& ($projection = self::structural_collection($type, $site))) {
				$lists[$type->name] = $projection;
				$leaf = $projection->element;
			} else {
				$leaf = $json ? self::structural_leaf($type, $site, "decoder for $record->name::\$$field->short_name", $lists)
					: ($type instanceof native_sequence_type ? $type->write_type() : $type);
			}
			$nested = !Resolved_Value::allows_absence($leaf) || ($json && $type === $leaf)
				? (Resolved_Value::shared_payload($leaf) ?? $leaf) : $leaf;
			$reader = $nominal_text ? self::nominal_json_reader($leaf) : $leaf->structural_reader();
			if ($nested instanceof record_type_definition) {
				if ($type === $leaf && !$json) {
					if (type_registry::RECORD_RESULT_HEADER === null) {
						throw new diagnostic($site->source(), $site->byte_start(), 'Embedded record decoding requires carrier storage');
					}
					$dependencies?->watch($symbols->entry($nested->declaration->symbol_key()), $owner, dependency_use::record_result->value);
				}
				self::check_decode_schema($nested, $site, $symbols, $dependencies, $owner, $records, $json, $lists, $nominal_text, $contract);
			}
			elseif ($reader === null) {
				throw new diagnostic($site->source(), $site->byte_start(), ($json ? 'No JSON decoder for ' : 'No structural decoder for ') . $record->name . '::$' . $field->short_name . ' (' . $type->name . ')');
			}
			$list = $lists[$type->name] ?? null;
			$sequence = $list !== null || $type instanceof native_sequence_type;
			$default = $sequence_default = null;
			$initializer = $field->initializer;
			if ($list && $initializer instanceof ast_collection_expression && $initializer->record_call !== null) {
				$sequence_default = $initializer;
			} elseif ($initializer !== null && !($json && Resolved_Value::shared_payload($leaf) !== null && Resolved_Value::allows_absence($leaf)
				&& $initializer->type_def() === type_null::instance())) {
				if ($initializer instanceof ast_string_expression && $field->conversion === value_conversion::identity) {
					$default = $initializer->bytes();
				} else {
					$default = $type->evaluate_constant($field->conversion, $initializer);
					if ($default instanceof constant_evaluation || is_float($default)) {
						throw new diagnostic($field->source(), $field->byte_start(),
							'Unsupported decoder default for ' . $record->diagnostic_name() . '::$' . $field->short_name);
					}
				}
			}
			$schema->append(new prepared_decode_field($field, $leaf, $list, $sequence, $reader, $field->required_data_input(),
				$default, $sequence_default, $contract?->sequences[$type::class] ?? null));
		}
	}
}
