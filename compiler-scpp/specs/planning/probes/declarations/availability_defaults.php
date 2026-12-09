<?php
declare(strict_types=1);

use scpp\compiler\{compilation_session, flavor, module, source_file, Source_Frontend, source_unit, type_availability};

require __DIR__ . '/../../../../../compiler/boot.php';

$frontend = new Source_Frontend();
$source = new source_file('/app/leaf.phs', 'function leaf():int {return 1;}', flavor::php);
$first = $frontend->parse($source);
$second = $frontend->parse($source);
if ($first->type_availability === $second->type_availability) throw new LogicException('Default selection was reused');

$app = new module('app', '/app');
$app->entry_path = 'main.phs';
$app->sources['main.phs'] = new source_unit($app, 'main.phs', flavor::php);
$session = new compilation_session(['app' => $app], $app);
$selected = new type_availability(['runtime-filesystem'], true);
$file = $frontend->collect($source, availability: $selected);
if ($file->type_availability !== $selected) throw new LogicException('Explicit selection was replaced');
$entry = $frontend->parse(new source_file('/app/main.phs', 'require_once __DIR__ . "/leaf.phs";', flavor::php));
$changed = Source_Frontend::file_body_replacements(['main.phs' => $entry, 'leaf.phs' => $file], $session);
$new = $changed['leaf.phs'];
if ($new === $file || $new->tokens !== $file->tokens || $new->type_availability !== $selected) {
	throw new LogicException('Enabling the file body lost its original selection');
}
$restored = Source_Frontend::file_body_replacements(['leaf.phs' => $new], $session)['leaf.phs'];
if ($restored === $new || $restored->tokens !== $file->tokens || $restored->type_availability !== $selected) {
	throw new LogicException('Removing the file body lost its original selection');
}
