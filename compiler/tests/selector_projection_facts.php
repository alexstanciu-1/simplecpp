<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../04_analyze/prepare/selector.php';
require_once __DIR__ . '/../04_analyze/prepare/reflection.php';
require_once __DIR__ . '/../host/selector_projection_source.php';

// A native selector can expose more wire types than the installed typed projection source can generate.
$frontend = new Source_Frontend();
$model = new source_file('model.phs', <<<'PHS'
data class Entry {
    public int $id;
    public bool $enabled;
    public ?string $title;
    public ?int $count;
    public ?bool $optional_flag;
    public float $fraction;
    public int32 $narrow;
}
return 0;
PHS, flavor::php);
$schema = $frontend->collect($model, availability: new type_availability(['runtime-numeric']));
$files = ['model.phs' => $schema];
Program_Preparation::prepare('model.phs', $files, new entry_target(31), Symbol_Publication::completed($files));
$project = static function (string $keys) use ($frontend, $schema): array {
	$source = new source_file('select.phs', 'return Entry::{' . $keys . '};', flavor::php);
	$nodes = selected_fields($schema, $frontend->parse($source)->main()->body()->statements[0]->value);
	$names = ['' => (object)['record' => 'Selected']];
	foreach (array_slice($nodes, 1) as $node) $names[$node->path] = (object)['cell' => 'Cell_' . $node->path];
	return (new Selector_Projection_Source($nodes, $names, 'parse_data', 'write_data'))->plan();
};
$rows = $project('count,title,enabled,id');
$actual = array_map(static fn(array $row): array => [$row['path'], $row['scalar'], $row['nullable']], $rows);
if ($actual !== [['', null, false], ['id', 'int', false], ['enabled', 'bool', false], ['title', 'string', true], ['count', 'int', true]]) {
	throw new \LogicException('Projection changed declaration order, payload or presence');
}
foreach (['optional_flag', 'fraction', 'narrow'] as $name) {
	try {
		$project($name);
	} catch (\RuntimeException $error) {
		if (str_starts_with($error->getMessage(), "Unsupported typed selector shape at $name (")) continue;
		throw $error;
	}
	throw new \LogicException("Unexpected typed projection for $name");
}
