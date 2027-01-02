<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Validate all file-local imports after publication, including unused imports and unchanged source files.
 * Stage 3. Validate imports against settled ordinary and generic symbols before body lookup.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M05')]
final class Import_Preparation
{
	/**
	 * Function/constant imports share validation; no aliases are published as declarations.
	 * Recheck each incremental pass so removed targets and new namespace conflicts cannot hide in cached bodies.
	 *
	 * Stage 3. Validate imports against settled ordinary and generic symbols before body lookup.
	 * @param array<string,ast_file_node> $files
	 */
	#[Migrated('M05')]
	#[Action('validate_imports')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_FACTS)]
	public static function files(array $files /** array<string,ast_file_node> */, scope $symbols): void
	{
		$errors = [];
		$traits = [];
		foreach ($files as $file) $traits += $file->trait_context->origins ?? [];
		foreach ($files as $file)
		{
			if (str_starts_with(($file->scope->namespace ?? '') . '\\', 'scpp\\native\\')) {
				$errors[] = new diagnostic($file->source(), 0, 'Reserved native namespace');
			}
			foreach ($file->imports as $import)
			{
				$message = self::error($file, $import, $symbols, $traits);
				if ($message !== null) {
					$errors[] = new diagnostic($file->source(), $import->byte_start(), $message);
				}
			}
		}
		if ($errors !== []) {
			throw new diagnostic_group(Declaration_Diagnostics::ordered($errors));
		}
	}

	/** Check the supported kind, absolute target and namespace-body binding conflicts. @param ast_trait_declaration[] $traits */
	private static function error(ast_file_node $file, ast_import $import, scope $symbols, array $traits /** array<string,ast_trait_declaration> */): ?string
	{
		$found = false;
		$kinds = match ($import->kind) {
			import_kind::function_only => ['func'],
			import_kind::constant_only => ['const'],
			import_kind::symbol => ['func', 'const', 'class'],
		};
		foreach ($kinds as $kind) {
			$key = $kind . ':' . $import->target;
			if (!isset($traits[$key]) && $symbols->resolve($key) === null) {
				$function = $kind === 'func' ? ($file->type_availability->imported($key) ?? $file->type_availability->runtime_function($key, $file->source()->flavor)) : null;
				if ($function instanceof runtime_function && !$file->type_availability->allows_call($function)) {
					return $file->type_availability->unavailable_call($function->name(), $function);
				}
				$runtime = match ($kind) {
					'func' => $function !== null,
					'const' => $file->type_availability->runtime_constant($key, $file->source()->flavor) !== null,
					'class' => $import->target === type_registry::exception()?->name || $import->target === Stringable_Contract::NAME
						|| $file->type_availability->source_collection_alias($import->target) !== null
						|| ($file->source()->flavor === flavor::php && Type_Resolution::registered_builtin($import->target, $file->type_availability)),
				};
				if (!$runtime) continue;
				if (($kind === 'class') && (($module = type_registry::required_module($import->target)) !== null)
					&& !$file->type_availability->allows_type($module, $import->target)) {
					return $file->type_availability->unavailable_type($import->target, $module);
				}
			}
			$found = true;
			$label = match ($kind) {
				'func' => 'function', 'class' => 'type', default => 'constant',
			};
			$resolved = match ($kind) {
				'func' => $file->function_key($import->local_name),
				'class' => $file->type_key($import->local_name),
				default => $file->constant_key($import->local_name),
			};
			if ($resolved !== $key) {
				return 'Conflicting ' . $label . ' import: ' . $import->local_name;
			}
			$local_key = $kind . ':' . Source_Names::resolve($import->local_name, $file->scope->namespace);
			if (($local_key !== $key) && (isset($traits[$local_key]) || $symbols->resolve($local_key) !== null)) {
				return ucfirst($label) . ' import conflicts with namespace declaration: ' . $import->local_name;
			}
		}
		if (!$found && ($import->kind === import_kind::symbol) && ($file->source()->flavor === flavor::php)
			&& (($module = type_registry::required_module($import->target)) !== null)) {
			return $file->type_availability->unavailable_type($import->target, $module);
		}
		return $found ? null : 'Unknown ' . ($import->kind === import_kind::constant_only ? 'constant' : 'function') . ' import: ' . $import->target;
	}
}
