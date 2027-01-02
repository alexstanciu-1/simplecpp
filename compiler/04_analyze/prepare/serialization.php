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
}
