<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';

/** Keep the number of source alternatives linear while growing the selected destination.
 * @return array{int,int} Prepared visits and emitted C++ bytes.
 */
function selection_size(int $depth, bool $reference): array
{
	$path = '$right';
	for ($i = 0; $i < $depth; ++$i) $path = '(choose($left) ? $left : ' . $path . ')';
	$source = <<<'PHS'
		function choose(int $n):bool { return $n==0; }
		function change(int &$n):void { $n++; }
		function delta():int { return 2; }
		$left int=3;
		$right int=5;
		PHS;
	$source .= $reference ? "change($path);" : "($path += delta())++;";
	$entry = (new Source_Frontend())->prepare(new source_file('growth', $source . 'return $right;', flavor::php), new entry_target(31));
	$cpp = Lowered_Cpp_Program::standalone($entry);
	return [$entry->body()->expression_visits, strlen($cpp)];
}

foreach ([true, false] as $reference) {
	[$visits, $bytes] = selection_size(4, $reference);
	[$deep_visits, $deep_bytes] = selection_size(16, $reference);
	if ($deep_visits <= $visits || $deep_visits > 4 * $visits || $deep_bytes <= $bytes || $deep_bytes > 5 * $bytes) {
		throw new \RuntimeException("Selection growth from $visits to $deep_visits visits and $bytes to $deep_bytes bytes");
	}
}
