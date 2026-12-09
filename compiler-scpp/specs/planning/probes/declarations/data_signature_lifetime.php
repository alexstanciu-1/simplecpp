<?php
declare(strict_types=1);

namespace scpp\compiler;

require 'compiler/boot.php';

function check(bool $ok, string $reason): void
{
	if (!$ok) throw new \LogicException($reason);
}

$app = $argv[1];
file_put_contents("$app/module.json", '{}');
file_put_contents("$app/main.phs", 'return 8;');
$source = 'namespace Sales; data class Base {public int $id;} data class Invoice extends Base {private int $hidden; public int $total;}';
file_put_contents("$app/invoice.phs", $source);
$compiler = new Incremental_Project($app, "$app/out", new entry_target(31));
$compiler->run();
$old = $compiler->session();
$record = $old->scope->resolve('class:Sales\\Invoice');
$signature = $record->data_constructor;
$base = $old->scope->resolve('class:Sales\\Base');
$id = \WeakReference::create($base->fields['id']);
$total = \WeakReference::create($record->fields['total']);
$watch = \WeakReference::create($record);
$base_watch = \WeakReference::create($base);
check($signature->parameters === [$id->get(), $total->get()], 'Wrong initial order or visibility');
check($total->get()->parent === $record, 'Field cannot traverse its live record');
file_put_contents("$app/invoice.phs", str_replace('$total', '$amount', $source));
clearstatcache(true, "$app/invoice.phs");
$compiler->run();
$current = $compiler->session();
$new = $current->scope->resolve('class:Sales\\Invoice');
$new_base = $current->scope->resolve('class:Sales\\Base');
check($new !== $record && $new->data_constructor !== $signature, 'Replacement reused the old signature');
check($new->data_constructor->parameters === [$new_base->fields['id'], $new->fields['amount']], 'Wrong replacement fields');
unset($old, $record, $base);
gc_collect_cycles();
check($watch->get() === null && $base_watch->get() === null, 'Old records still retained');
check($signature->name() === 'Sales\\Invoice', 'Qualified name changed');
check($id->get() !== null && $total->get() !== null && $signature->parameters === [$id->get(), $total->get()], 'Old field identity or order changed');
check($total->get()->parent === null && $id->get()->parent === null, 'Expired field resolved a parent');
