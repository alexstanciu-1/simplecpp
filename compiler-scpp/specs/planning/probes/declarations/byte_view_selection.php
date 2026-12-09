<?php
declare(strict_types=1);

use scpp\compiler\{Project_Compiler, Incremental_Preparation, entry_target};

require __DIR__ . '/../../../../../compiler/boot.php';

$app = sys_get_temp_dir() . '/scpp-byte-selection-' . bin2hex(random_bytes(8));
mkdir($app);
try {
	file_put_contents($app . '/module.json', '{}');
	file_put_contents($app . '/main.phs', 'return 0;');
	$file = $app . '/reader.phs';
	$source = <<<'PHS'
struct Buffer { public string $text; }
function scan(string $text):int {
    $b Buffer;
    $b->text=$text;
    $size=strlen($b->text);
    $i=0;
    while ($i<$size) { $byte=$b->text[$i]; $i++; }
    return $size;
}
PHS;
	file_put_contents($file, $source);
	$compiler = new Project_Compiler();
	$target = new entry_target(31);
	$session = $compiler->frontend($app);
	Incremental_Preparation::prepare($session, $target);
	$before = $session->scope->resolve('func:scan')->body();
	$held = $before->byte_view_length;
	if ($held === null || $held !== $before->statements[2]) throw new LogicException('Wrong original length initializer');
	$before->reset_preparation();
	if ($before->byte_view_length !== null) throw new LogicException('Selection survived reset');
	file_put_contents($file, str_replace('$size', '$length', $source));
	$next = $compiler->frontend($app, $session);
	Incremental_Preparation::prepare($next, $target);
	$after = $next->scope->resolve('func:scan')->body();
	if ($held === $after->byte_view_length || $after->byte_view_length !== $after->statements[2]
		|| $after->byte_view_length->declaration_key() !== 'length') throw new LogicException('Wrong replacement length initializer');
} finally {
	foreach (new FilesystemIterator($app) as $file) unlink($file->getPathname());
	rmdir($app);
}
