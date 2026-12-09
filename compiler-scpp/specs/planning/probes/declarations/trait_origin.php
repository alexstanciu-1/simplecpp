<?php
declare(strict_types=1);

use scpp\compiler\{Source_Frontend, source_file, flavor, Trait_Composition, ast_file_node, diagnostic};

require __DIR__ . '/../../../../../compiler/boot.php';

function check_members(ast_file_node $consumer, ast_file_node $authored): void
{
	$record = $consumer->declarations['class:Host'];
	$members = [$record->fields['x'], $record->methods['m'], $record->constants['K'], $record->static_properties['s']];
	foreach ($members as $member) {
		if ($member->member_origin() !== $authored->trait_context->origins['class:T']
			|| $member->lexical_root() !== $authored || $member->root() !== $consumer
			|| $member->source() !== $authored->tokens->source) throw new LogicException('Wrong lexical generation');
	}
}

$frontend = new Source_Frontend();
$parse = fn($path, $code) => $frontend->parse(new source_file($path, $code, flavor::php));
$trait = 'trait T {public int $x=1; public const int K=2; public static int $s=3; public function m():int {return 4;}}';
$consumer = 'class Host {use T;}';
foreach ([false, true] as $same_file) {
	$authored = $parse('trait.phs', $trait . ($same_file ? $consumer : ''));
	$host = $same_file ? $authored : $parse('host.phs', $consumer);
	$key = $same_file ? 'trait' : 'host';
	$compose = fn($a, $h) => Trait_Composition::replacements($same_file ? ['trait'=>$a] : ['trait'=>$a,'host'=>$h])[$key];
	$old = $compose($authored, $host);
	check_members($old, $authored);
	try {
		$removed = $parse('trait.phs', $same_file ? $consumer : '');
		$compose($removed, $old);
		throw new LogicException('Missing trait was accepted');
	} catch (diagnostic $e) {
		if (!str_contains($e->getMessage(), 'Unknown trait')) throw $e;
	}
	$replacement = $parse('trait.phs', "\n" . str_replace('return 4', 'return 5', $trait) . ($same_file ? $consumer : ''));
	$new = $compose($replacement, $same_file ? $replacement : $old);
	check_members($new, $replacement);
	check_members($old, $authored);
	if ($old === $new || $authored === $replacement) throw new LogicException('Expected separate roots');
	if ($new->trait_context->authored_root !== ($same_file ? $replacement : null)) throw new LogicException('Wrong authored file pin');
}
