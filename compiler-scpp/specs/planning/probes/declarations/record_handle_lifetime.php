<?php
declare(strict_types=1);

namespace scpp\compiler;

require 'compiler/boot.php';

// Observe the PHP baseline. Run with an empty temporary project directory.
function check(bool $ok, string $reason): void
{
    if (!$ok) throw new \LogicException($reason);
}

function observe(string $app, string $kind, string $form): void
{
    $path = "$app/point.phs";
    $write = static function (string $field) use ($path, $kind): void {
        file_put_contents($path, "namespace Shapes; $kind Point {public int \$$field;}");
        clearstatcache(true, $path);
    };
    $compiler = new Project_Compiler();
    $write('old_member');
    $old = $compiler->frontend($app);
    Incremental_Preparation::prepare($old, new entry_target(31));
    $decl = $old->scope->resolve('class:Shapes\\Point');
    check($decl instanceof ast_record_declaration, 'Missing old declaration');
    $payload = $decl->definition;
    check(($payload->required === $payload->shared) === ($kind === 'struct'), 'Required/shared identity');
    $handle = $payload->$form;
    $spelling = $handle->cpp_type();
    $file = $decl->root();
    $file_ref = \WeakReference::create($file);
    $decl_ref = \WeakReference::create($decl);
    $payload_ref = \WeakReference::create($payload);
    unset($decl, $payload);

    $write('replacement_member');
    $current = $compiler->frontend($app, $old);
    Incremental_Preparation::prepare($current, new entry_target(31));
    unset($old);
    $replacement = $current->scope->resolve('class:Shapes\\Point')->definition;
    check($replacement !== $handle->payload && $handle->payload === $payload_ref->get(), 'Generation identities');
    check($replacement->$form->cpp_type() === $spelling, 'Spelling changed across field edit');
    check($handle->payload->field('old_member') !== null && $handle->payload->field('replacement_member') === null, 'Old layout');
    check($replacement->field('replacement_member') !== null && $replacement->field('old_member') === null, 'Replacement layout');
    check($handle->payload->declaration->root() === $file, 'Wrong defining file');
    unset($replacement, $current, $file, $compiler);
    gc_collect_cycles();
    check($handle->payload === $payload_ref->get() && $handle->cpp_type() === $spelling, 'Retained handle lost identity or spelling');
    $status = static fn(\WeakReference $ref): string => $ref->get() === null ? 'expired' : 'alive';
    echo "$kind $form $spelling; handle alone: file=", $status($file_ref), ', declaration=', $status($decl_ref);
    unset($handle);
    gc_collect_cycles();
    echo '; after release: file=', $status($file_ref), ', declaration=', $status($decl_ref), ', payload=', $status($payload_ref), "\n";
}
$app = $argv[1] ?? '';
if (!is_dir($app) || scandir($app) !== ['.', '..']) {
    throw new \InvalidArgumentException('Expected an empty temporary project directory');
}
file_put_contents("$app/module.json", '{}');
file_put_contents("$app/main.phs", 'return 8;');
foreach (['struct', 'class'] as $kind) {
    foreach (['shared', 'required', 'weak'] as $form) observe($app, $kind, $form);
}
