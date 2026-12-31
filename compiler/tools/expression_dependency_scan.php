<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/type_dependency_scan.php';

/** Collect syntax dispatch, typed consumers, structural context and prepared access decisions.
 * @return array[]
 */
function expression_dependency_sites(string $source): array /** list<array{uint64,string,string,string}> */
{
	return (new Type_Dependency_Scan())->scan($source, expression_dependency_rule(...));
}

/** Classify references at the token boundary, leaving semantic justification to the reviewer. */
function expression_dependency_rule(string $name, ?\PhpToken $previous, ?\PhpToken $next): ?string
{
	if ($previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
		return match ($name) {
			'parent', 'origin', 'depth', 'position', 'postfix', 'flavor', 'member_separator' => 'context',
			'assignable', 'is_assignable', 'writable', 'is_writable', 'coalescing_write', 'key_write_root',
			'indexed_entry', 'reference_origin', 'member_borrow', 'local_binding', 'field_access' => 'access',
			'is_effect_free_literal', 'suspending_operands', 'stable_reads', 'may_throw' => 'effects',
			default => null,
		};
	}
	if (!str_starts_with($name, 'ast_')) return null;
	if ($previous?->id === T_INSTANCEOF) return 'dispatch';
	if ($next?->id === T_DOUBLE_COLON) return 'static';
	if ($previous?->id === T_NEW) return 'construction';
	if ($previous?->is([T_FUNCTION, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_DOUBLE_COLON])) return null;
	if ($next?->text === '(') return null;
	return 'typed';
}
