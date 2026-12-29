<?php

declare(strict_types=1);
namespace scpp\compiler;

/** An opaque value carries one nullable shared owner with provider-defined final release. */
final class Library_Opaque_Record
{
	public const string ABI = 'ordinary-opaque-record-v1';
	public const string STORAGE = 'nullable-shared-owner-v3';
	public const array JSON_NODE_HEADER = ['storage'=>'nullable-shared-owner-with-index-v1'];

	/** The public value owns a shared link but exposes none of the provider's members. */
	public static function record(type_definition $type, ?string $owner, bool $runtime_2): ?ast_record_declaration
	{
		if (!$runtime_2 || $owner === null || !$type instanceof record_type_definition) return null;
		$record = $type->declaration;
		if ($record->root()->type_availability->library !== $owner || $record->namespace !== null
			|| $record->kind !== record_kind::structure || $record->generic_origin !== null || $record->is_data
			|| $record->base_reference !== null || $record->interface_references || $record->is_restricted_union
			|| isset($record->methods['__destruct'])) return null;
		$indexed = $owner === 'runtime-json-document' && $type->name === 'json_node';
		if (count($record->fields) !== ($indexed ? 2 : 1)) return null;
		if ($indexed) {
			$index = array_values($record->fields)[1];
			if (!$index->is_private || $index->initializer !== null || $index->storage_type() !== type_int64::instance()) return null;
		}
		$field = array_values($record->fields)[0];
		$slot = $field->storage_type();
		if (!$field->is_private || $field->initializer !== null || !$slot instanceof shared_record_type_definition || $slot->required
			|| $slot->payload->declaration->root()->type_availability->library !== $owner) return null;
		return $record;
	}

	/** Select the declared opaque owner from a result form admitted by the publishing module. */
	public static function result(type_definition $type, ?string $owner, bool $runtime_2): ?ast_record_declaration
	{
		if ($type instanceof aggregate_result_type_definition && (in_array($type->family, ['result', 'result_or_false'], true)
			|| ($type->family === 'result_or_bool' && $owner === 'runtime-mysqli'
				&& self::mysqli_query_payload($type->payload_type)))) {
			$type = $type->payload_type;
		}
		if ($type instanceof nullable_record_type_definition && match ($owner) {
			'runtime-fcgi' => $type->resolved_payload()->name === 'fcgi_exchange',
			'runtime-ui' => in_array($type->resolved_payload()->name, ['ui_event', 'ui_window', 'webview'], true),
			default => false,
		}) $type = $type->resolved_payload();
		return self::record($type, $owner, $runtime_2);
	}

	/** Admit the existing three-state carrier only for the published buffered mysqli result. */
	public static function mysqli_query_payload(type_definition $type): bool
	{
		return $type instanceof record_type_definition && $type->name === 'mysqli_result'
			&& ($type->declaration->archive_owner === 'runtime-mysqli' || self::record($type, 'runtime-mysqli', true) !== null);
	}

	/** @return array{storage:string} Published opaque storage contract. */
	public static function header(string $owner, string $name): array
	{
		return $owner === 'runtime-json-document' && $name === 'json_node' ? self::JSON_NODE_HEADER : ['storage'=>self::STORAGE];
	}

	/** Verified single-owner records use the ordinary managed record copy and release actions. */
	public static function has_single_owner_layout(?type_definition $type): bool
	{
		return $type instanceof record_type_definition && $type->declaration->archive_opaque
			&& $type->declaration->archive_owner !== null && count($type->declaration->fields) === 1;
	}

	/** Reviewed installed opaque records whose zero state owns no provider resources. */
	public static function has_inert_inline_default(record_type_definition $type): bool
	{
		if (!$type->declaration->archive_opaque) return false;
		return match ($type->declaration->archive_owner) {
			'runtime-json-document' => in_array($type->name, ['json_document', 'json_node'], true),
			'runtime-process' => $type->name === 'fragment_session',
			'runtime-fcgi' => in_array($type->name, ['fcgi_listener', 'fcgi_exchange'], true),
			'runtime-ui' => in_array($type->name, ['ui_event', 'ui_window', 'webview'], true),
			default => false,
		};
	}

	/** Reconstitute private storage with no published implementation type or members.
	 * @param array<string,mixed> $row Published opaque record interface.
	 */
	public static function read(string $module, string $name, array $row): ast_file_node
	{
		if ($row !== self::header($module, $name)) throw new \RuntimeException("Invalid Runtime 2 opaque record interface: $name");
		Library_Record::identifier($name);
		$identity = hash('sha256', "$module/$name");
		$owner = 'ArchiveOwner_' . $identity;
		$index = $row === self::JSON_NODE_HEADER ? ' private int $index;' : '';
		$text = "class $owner {}\nstruct $name { private ?$owner \$owner;$index }";
		$source = new source_file('interface_' . $identity . '.phs', $text, flavor::php);
		$file = (new Source_Frontend())->collect($source, null, (new type_availability())->with_record_layout([$owner=>true]));
		$record = $file->declaration_nodes[1];
		$record->mark_archive_opaque($module);
		return $file;
	}

	/** @param ast_file_node[] $nominal Imported nominal declarations by record name. */
	public static function installed_type(string $name, array $nominal): ?record_type_definition
	{
		$record = ($nominal[$name] ?? null)?->declaration_nodes[1] ?? null;
		return $record instanceof ast_record_declaration && $record->archive_opaque ? $record->definition : null;
	}
}
