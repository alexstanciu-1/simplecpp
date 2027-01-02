<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Live storage requirements of one proof, represented as a uint8 mask.
 * A retained receiver preserves object identity. A selected element also needs
 * its backing allocation, entry and address until the last use of the borrow.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::BORROWING, Responsibility::EFFECTS)]
#[MigrationPending('M08')]
final class Storage_Dependency
{
	public const int IDENTITY = 1;
	public const int BACKING = 2;
	public const int PRESENCE = 4;
	public const int ADDRESS = 8;
	public const int PAYLOAD = 16;
	private const int ELEMENT = self::BACKING | self::PRESENCE | self::ADDRESS;

	/** A scoped projection requires its collection even when a shared receiver has already been retained. */
	public static function field(ast_field_expression $target): int /** uint8 */
	{
		$live = $target->writes_inline_element() ? self::ELEMENT : 0;
		if ($target->record_field_root()->field_access === record_access::checked_shared) $live |= self::IDENTITY;
		return $live;
	}

	/** The update needs the old payload. Iteration permits changing the current item in place. */
	public static function during(storage_interval $interval, ast_expression|ast_local_binding|null $selected): int /** uint8 */
	{
		$live = match ($interval) {
			storage_interval::store, storage_interval::read_modify_write => $selected instanceof ast_field_expression
				? self::field($selected) : self::ADDRESS,
			storage_interval::selection, storage_interval::iteration, storage_interval::invocation, storage_interval::reference => self::ELEMENT,
		};
		return $interval === storage_interval::read_modify_write ? $live | self::PAYLOAD : $live;
	}

	/** A detached scalar write cannot invalidate an unrelated slot in the same frame. */
	public static function disjoint(ast_expression|ast_local_binding $selected, ast_local_binding $binding): bool
	{
		if ($binding::class !== ast_local_declaration::class || !Storage_Stability::plain($binding->type_def())) return false;
		$slot = $selected instanceof ast_expression ? Storage_Origin::frame($selected) : $selected;
		return $slot === null || Storage_Origin::relation($slot, $binding) === storage_relation::disjoint;
	}
}
