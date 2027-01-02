<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Admit checked shared-object access using settled ancestry; occurrence owner retains all dependency watches.
 * Stage 3. Retain ancestry watches when ordinary and symbolic access checks converge.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::CAPABILITIES, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M03')]
final class Object_Access_Preparation
{
	/**
	 * Resolve one target and observe both ancestry chains, including the source's inherited polymorphism.
	 * Stage 3. Retain ancestry watches when ordinary and symbolic access checks converge.
	 */
	#[Migrated('M03')]
	#[Action('object_access')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_OPERATION)]
	public static function prepare(ast_object_access_expression $site, scope $symbols, ast_function_body $owner, ?Dependency_Watches $dependencies): void
	{
		if ($site->target->first_child !== null) self::fail($site, 'Object access target must be a bare class, struct or interface name');
		$target = Type_Resolution::local($site->target, $symbols, $owner, $dependencies);
		if ($target instanceof record_type_definition) $target = $target->shared;
		elseif ($target === null || Resolved_Value::storage_mode($target) !== value_storage_mode::shared
			|| Resolved_Value::allows_absence($target) || Resolved_Value::record_owner($target) !== $target) {
			self::fail($site, 'Object access target must be a class, struct or interface');
		}
		$source = $site->operand->type_def();
		if ($source instanceof class_union_type_definition && $site->test && $site->operand instanceof ast_name_expression
			&& $site->operand->local_binding() instanceof ast_parameter_declaration && $source->has_arm($target->payload)) {
			$source = $source->base;
		}
		if (Resolved_Value::storage_mode($source) !== value_storage_mode::shared || Resolved_Value::record_owner($source) !== $source) {
			self::fail($site, 'Object access operand must be a shared class, struct or interface');
		}
		foreach ([$source->payload, $target->payload] as $record) {
			for ($type = $record; $type !== null; $type = $type->base()) {
				$dependencies?->watch($symbols->entry($type->declaration->symbol_key()), $owner);
			}
		}
		$upward = $source->payload->derives_from($target->payload);
		// A final class cannot acquire another interface through a future descendant.
		if (($source->payload->declaration->is_final && $target->payload->declaration->kind === record_kind::interface_type && !$upward)
			|| ($target->payload->declaration->is_final && $source->payload->declaration->kind === record_kind::interface_type
				&& !$target->payload->derives_from($source->payload))) self::fail($site, 'Final class does not implement the requested interface relationship');
		// Classes have one base; an interface may overlap an open class or another interface
		// without a currently known common implementer. No descendant inventory is needed.
		if (!$upward && !$target->payload->derives_from($source->payload)
			&& ($source->payload->declaration->kind === record_kind::structure || $target->payload->declaration->kind === record_kind::structure
				|| ($source->payload->declaration->kind === record_kind::class_type && $target->payload->declaration->kind === record_kind::class_type))) {
			self::fail($site, 'Object access requires related classes or related structs');
		}
		if (!$upward && !$source->payload->polymorphic()) self::fail($site, 'Checked object access requires a polymorphic source class, struct or interface');
		$site->settle_access($target, !$upward);
	}

	private static function fail(ast_object_access_expression $site, string $message): never
	{
		throw new diagnostic($site->source(), $site->byte_start(), $message);
	}
}
