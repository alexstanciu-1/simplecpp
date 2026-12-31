<?php

declare(strict_types=1);
namespace scpp\compiler;

$declarations = file_get_contents(__DIR__ . '/ranges.phs');
$main = '$x byte=1; echo outer<byte>($x); return 8;';
$changes = [
	[$declarations, $main, null],
	[str_replace('(T)200', '(T)256', $declarations), $main, 'Conversion is outside uint8 range'],
	[str_replace('(T)200', '(T)127', $declarations), $main, null],
	[$declarations, $main, null],
];
$unchanged_through = array_key_last($changes);
require __DIR__ . '/../collection_edit_check.php';

// Select the valid plan first. The same source must still reject later incompatible substitutions.
foreach (['large'=>1, 'outer'=>1, 'second'=>1, 'typed'=>4, 'direct'=>5, 'nested'=>6, 'local'=>9] as $name => $line) {
	$pair = $name === 'second' ? 'second<int8,byte>($s,$b),second<byte,int8>($b,$s)'
		: $name . '<byte>($b),' . $name . '<int8>($s)';
	$body = $declarations . '$b byte=1; $s int8=2; echo ' . $pair . '; return 8;';
	$publication = new Symbol_Publication();
	$file = (new Source_Frontend())->collect(new source_file('range.phs', $body, flavor::php),
		$publication, new type_availability(['runtime-numeric'], true));
	$files = ['entry'=>$file];
	try {
		Program_Preparation::prepare('entry', $files, $target, $publication->publish($files));
	} catch (diagnostic $error) {
		if ($error->source->location($error->offset)->line !== $line || substr($body, $error->offset, 3) !== '200'
			|| !str_contains($error->getMessage(), 'Conversion is outside int8 range')) throw $error;
		continue;
	}
	throw new \RuntimeException("Expected int8 range rejection in $name");
}

// Range evidence follows the semantic signature. The descriptor convention is unchanged.
$publication = new Symbol_Publication();
$file = (new Source_Frontend())->collect(new source_file('export.phs', $declarations . 'return 8;', flavor::php), $publication);
$files = ['entry'=>$file];
$symbols = $publication->publish($files);
Program_Preparation::prepare('entry', $files, $target, $symbols);
$graph = new Shared_Generics();
if (!$graph->demand($symbols->resolve('func:control'), $symbols, 'entry', null)) {
	throw new \RuntimeException('A word operand incorrectly restricted the Integer export');
}
$outer = $symbols->resolve('func:outer');
$plan = $graph->demand($outer, $symbols, 'entry', null);
if (array_keys($plan->ranges[0] ?? []) !== [200]) throw new \RuntimeException('A forwarded integer range was lost from an export');
require_once ($sdk ?? dirname(__DIR__, 3)) . '/compiler/types/library_generic.php';
$large = $symbols->resolve('func:large');
$plan = $graph->demand($large, $symbols, 'entry', null);
$plan->qualify('base', true);
$large->publish_shared_plan($plan);
$row = library_generic::header($large, (bool)$sdk);
$read = static fn(array $header) => new library_generic('base', 'large', $header, (bool)$sdk);
$installed = $read($row);
$other = $row;
$other['generic']['binders'][0]['ranges'] = [-1, 200];
$changed = $read($other);
if ($changed->semantic_digest === $installed->semantic_digest || $changed->physical_digest !== $installed->physical_digest)
	throw new \RuntimeException('Unexpected archive digest change for range evidence');
foreach ([null, [], [127], ['200'], [200, 200], [200, -1], [1=>200], [200]] as $invalid) {
	$bad = $row;
	$bad['generic']['binders'][0]['ranges'] = $invalid;
	if ($invalid === [200]) $bad['generic']['binders'][0]['constraint'] = 'Element';
	try {
		$read($bad);
	} catch (\RuntimeException $error) {
		if ($error->getMessage() !== 'Invalid generic interface for large') throw $error;
		continue;
	}
	throw new \RuntimeException('Accepted malformed range evidence');
}
