<?php

declare(strict_types=1);

use scpp\compiler\{ast_generic_record_declaration, entry_target, flavor, Lowering_Publication, Program_Frontend, source_file};

require_once __DIR__ . '/../../../boot.php';

putenv('SCPP_SHARED_GENERICS=unified');
$size = (int)($argv[1] ?? 3);
$source = <<<'PHS'
data struct Box<T> {
    public T $value;
    public function get(): T { return $this->value; }
    public function pick<U>(U $other): U { return $other; }
}
PHS;
for ($i = 0; $i < $size; ++$i) {
	$source .= "struct Item$i { public int \$x; } \$v$i Item$i; \$b$i Box<Item$i> = {value: \$v$i}; \$copy$i=\$b{$i}->get();\n";
}
for ($i = 0; $i < $size; ++$i) {
	for ($j = 0; $j < $size; ++$j) $source .= "\$r{$i}_$j=\$b{$i}->pick(\$v$j);\n";
}
$source .= '$again=$b0->pick<Item0>($v0);';
$start = hrtime(true);
$program = (new Program_Frontend())->prepare_sources('main', ['main'=>new source_file('main.phs', $source, flavor::php)], new entry_target(31));
$ms = (hrtime(true)-$start)/1e6;
$memory = memory_get_usage();
$peak = memory_get_peak_usage();
$file = $program->files['main'];
$bindings = $program->dependencies->generic_record_methods()->count();
$private = count($file->generic_methods());
$shared = count($program->dependencies->generic_functions()->shared);
echo json_encode(compact('size', 'ms', 'memory', 'peak', 'bindings', 'private', 'shared')), "\n";
if (($argv[2] ?? '') === '--measure') exit;
if ($private || $shared !== 2 || $bindings !== 2+$size*($size+1)) throw new RuntimeException('Unexpected method publication');
foreach ($file->declaration_nodes as $family) {
	if (!$family instanceof ast_generic_record_declaration) continue;
	$syntax = $family->fields['value']->type_reference;
	$layouts = iterator_to_array($family->specialized_layouts(), false);
	if (count($layouts) !== $size+1) throw new RuntimeException('Application count');
	foreach ($layouts as $layout) {
		$field = $layout->declaration->fields['value'];
		if ($field->type_reference !== $syntax || $syntax->parent !== $family->fields['value']
			|| $field->type_def() !== $layout->application->arguments[0] || $layout->application->origin !== $family)
			throw new RuntimeException('Shared syntax or bound field identity');
	}
}
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';
(new Lowering_Publication($program))->finish();

// One symbolic declaration, private initializer facts, and an explicitly specialized method.
$sample = <<<'PHS'
data struct Wrapper<T> {
    public int $n = 8;
    public vector<int> $numbers = [1, -2];
    public T $value;
    #[Specialize]
    public function noisy(): T { echo "read"; return $this->value; }
    public function silent(): T { return $this->value; }
}
$a Wrapper<int> = {value: 1};
$b Wrapper<string> = {value: "hello"};
$c Wrapper<Wrapper<string>> = {value: $b};
echo $a->noisy(), $a->noisy(), $b->noisy();
$copy = $c->value;
echo $copy->silent();
PHS;
$p = (new Program_Frontend())->prepare_sources('main', ['main'=>new source_file('main.phs', $sample, flavor::php)], new entry_target(31));
$owner = $p->files['main'];
$methods = $owner->generic_methods();
if (count($methods) !== 2 || !array_all($methods, static fn($method) => $method->short_name === 'noisy' && $method->optional_body()))
	throw new RuntimeException('Unexpected private bodies');
foreach ($owner->declaration_nodes as $family) {
	if (!$family instanceof ast_generic_record_declaration) continue;
	$seen = [];
	foreach ($family->specialized_layouts() as $layout) {
		$default = $layout->declaration->fields['numbers']->initializer;
		$operand = $default->elements[1];
		if (isset($seen[spl_object_id($operand)]) || $operand->parent !== $default) throw new RuntimeException('Initializer ownership');
		$seen[spl_object_id($operand)] = true;
	}
	if (count($seen) !== 4) throw new RuntimeException('Nested application count');
}
(new Lowering_Publication($p))->finish();
