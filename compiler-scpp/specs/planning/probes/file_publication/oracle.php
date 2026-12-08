<?php
declare(strict_types=1);
namespace scpp\compiler;
require __DIR__ . '/../../../../../compiler/boot.php';

function check(bool $ok): void
{
	if (!$ok) throw new \LogicException('Publication mismatch at line ' . debug_backtrace()[0]['line']);
}

$app = $argv[1];
mkdir($app);
file_put_contents("$app/module.json", '{"name":"Oracle"}');
file_put_contents("$app/main.phs", 'return 0;');
file_put_contents("$app/a.phs", 'function sample():int{return 1;}');
file_put_contents("$app/b.phs", 'function sample():int{return 2;}');
$compiler = new Project_Compiler(realpath(__DIR__ . '/../../../../../runtime'));
$old = $compiler->frontend($app);
$key = 'func:sample';
$entry = $old->scope->entry($key);
$a = $old->scope->declarations[$key];
$b = $a->duplicate_element();
check($b !== null && $b === $old->entry->sources['b.phs']->ast->declarations[$key]);
file_put_contents("$app/b.phs", 'function sample():int{return 222;}');
$edited = $compiler->frontend($app, $old);
$new = $edited->entry->sources['b.phs']->ast->declarations[$key];
check($new !== $b && $a->duplicate_element() === $new);
check($edited->scope->entry($key) === $entry && $entry->status === change_status::changed);
file_put_contents("$app/b.phs", 'function broken');
try {
	$compiler->frontend($app, $edited);
	throw new \LogicException('Invalid edit accepted');
} catch (diagnostic|diagnostic_group) {}
check($edited->is_current && $a->duplicate_element() === $new && $entry->status === change_status::changed);
file_put_contents("$app/b.phs", 'function sample():int{return 222;}');
unlink("$app/a.phs");
$single = $compiler->frontend($app, $edited);
check($single->scope->entry($key) === $entry && $entry->declaration() === $single->entry->sources['b.phs']->ast->declarations[$key]);
check($entry->status === change_status::changed && $a->duplicate_element() === null);
unlink("$app/b.phs");
$empty = $compiler->frontend($app, $single);
check($entry->status === change_status::removed && $entry->declaration() === null);
file_put_contents("$app/a.phs", 'function sample():int{return 3;}');
$restored = $compiler->frontend($app, $empty);
check($restored->scope->entry($key) === $entry && $entry->status === change_status::added);
check($entry->declaration() !== $a && $old->entry->sources['a.phs']->ast->declarations[$key] === $a);
check($old->entry->sources['b.phs']->ast->declarations[$key] === $b);
echo "PHP incremental publication passed.\n";
