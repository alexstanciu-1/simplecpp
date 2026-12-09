<?php
declare(strict_types=1);

use scpp\compiler\{Body_Collection, ast_local_declaration, ast_name_expression, ast_parameter_declaration, ast_writable_element, scope};

require __DIR__ . '/../../../../../compiler/boot.php';

function local(string $name): ast_local_declaration
{
	return new ast_local_declaration(0, 1, $name, null, new ast_name_expression('init', 0, 1));
}

$space = new scope();
$root = new Body_Collection($space, [
	new ast_parameter_declaration('a', null, 0, 0, 1),
	new ast_parameter_declaration('b', null, 1, 1, 2),
]);
$observer = WeakReference::create($root);
$root->declare_local($first = local('first'));
$outer = $root->child();
$inner = $outer->child();
$binding = $inner->produced_binding('nested', 0, true, true);
$sibling = $root->child();
$sibling->declare_local($third = local('third'));
$last = $root->produced_binding('last', 0, false);
if ([$first->storage_id(), $binding->storage_id(), $third->storage_id(), $last->storage_id()] !== [2,3,4,5]
	|| !($binding instanceof ast_writable_element)) throw new LogicException('Storage allocation');
if (!$inner->has_local('a') || !$inner->has_local('first') || !$inner->has_local('nested')
	|| $sibling->has_local('nested') || $root->has_local('last')) throw new LogicException('Lexical visibility');
$outer->produced_binding('outer', 0, true);
if ((new Body_Collection($space))->produced_binding('fresh', 0, true)->storage_id() !== 0) throw new LogicException('Independent root');
unset($root, $outer, $sibling);
if (!$observer->get() || !$inner->has_local('outer') || $inner->produced_binding('more', 0, true)->storage_id() !== 7) throw new LogicException('Lost ancestor');
unset($inner);
if ($observer->get() !== null) throw new LogicException('Root retained after last child');
