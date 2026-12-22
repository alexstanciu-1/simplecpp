<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Static promises. Slot numbers refer to the adoption's arguments, never the record's binder order. */
final class Collection_Roles
{
	private const array ROLES = [
		'Collection' => [1, ['size'=>['int'], 'value_at'=>[0, 'int']]],
		'List' => [1, ['size'=>['int'], 'at'=>[0, 'int']]],
		'Map' => [2, ['size'=>['int'], 'at'=>[0, 1], 'has'=>['bool', 1], 'key_at'=>[1, 'int'], 'value_at'=>[0, 'int']]],
		'Appendable' => [1, ['append'=>['void', 0]]],
		'IndexReplaceable' => [2, ['replace'=>['void', 1, 0]]],
		'IndexInsertable' => [2, ['put'=>['void', 1, 0]]],
	];

	public static function observation(string $role, string $method): bool
	{
		return isset(self::ROLES[$role][1][$method]) && self::ROLES[$role][1][$method][0] !== 'void';
	}

	/** @param list<ast_type_reference> $interfaces */
	public static function bind(ast_generic_record_declaration $family, array $interfaces, source_file $source, int $offset): void
	{
		$roles = [];
		$value = $key = null;
		foreach ($interfaces as $interface) {
			$name = $interface->name;
			$args = [];
			for ($child = $interface->first_child; $child; $child = $child->next_sibling) $args[] = $child->spelling();
			if (!isset(self::ROLES[$name]) || isset($roles[$name]) || count($args) !== self::ROLES[$name][0]
				|| !isset($family->generic_parameters[$args[0]]) || (isset($args[1]) && $args[1] !== 'int' && !isset($family->generic_parameters[$args[1]]))) {
				throw new diagnostic($source, $offset, "Invalid generic collection capability: $name");
			}
			$value ??= $args[0];
			$index = $name === 'List' ? 'int' : ($args[1] ?? null);
			$key ??= $index;
			if ($args[0] !== $value || ($index !== null && $index !== $key)
				|| ($name === 'List' && isset($roles['Map'])) || ($name === 'Map' && isset($roles['List']))) {
				throw new diagnostic($source, $offset, 'Conflicting collection capabilities');
			}
			foreach (self::ROLES[$name][1] as $method => $signature) {
				$target = $family->method($method);
				$actual = [$target?->return_type_reference?->spelling()];
				foreach ($target?->parameters ?? [] as $parameter) {
					$actual[] = $parameter->mode === passing_mode::reference || $parameter->default_value ? null : $parameter->type_reference->spelling();
				}
				if (!$target || $target->generic_parameters || $actual !== array_map(static fn($t) => is_int($t) ? $args[$t] : $t, $signature))
					throw new diagnostic($source, $offset, "Invalid or missing $name method: $method");
			}
			$roles[$name] = $args;
		}
		$family->adopt($roles);
	}

	/** Only explicit adoptions dispatch through authored methods. */
	public static function mask(type_definition $type): int /** uint32 */
	{
		return $type instanceof record_type_definition ? ($type->declaration->generic_origin?->role_mask ?? 0) : 0;
	}

	/** @return array<string,list<string>> */
	public static function of(type_definition $type): array
	{
		return $type instanceof record_type_definition ? ($type->declaration->generic_origin?->roles ?? []) : [];
	}
}
