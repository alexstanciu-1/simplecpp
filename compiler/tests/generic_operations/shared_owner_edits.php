<?php

declare(strict_types=1);
namespace scpp\compiler;

// The unchanged caller needs an address only while the child captures the corresponding owner.
if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$main = <<<'PHS'
function relay<Y>(vector<Y> &$a,vector<Y> &$b):int where Y:Integer {return leaf<Y>($b,$a);}
function probe<T>(vector<T> &$a,vector<T> &$b):int where T:Integer {return relay<T>($a,$b);}
$a vector<int>=[2];$b vector<int>=[7];echo probe<int>($a,$b),"|",$a[0],"|",$b[0];return 8;
PHS;
$leaf = 'function leaf<X>(vector<X> &$a,vector<X> &$b):int where X:Integer ';
$direct = $leaf . '{return (int)$a[0];}';
$first = $leaf . '{$f=fn():int=>(int)$a[0];$a[0]++;return $f();}';
$second = str_replace('$a[0]', '$b[0]', $first);
$changes = [];
foreach ([$direct, $first, $second, $direct, $first] as $source) $changes[] = [$source, $main, null];
$unchanged_through = array_key_last($changes);
require __DIR__ . '/../collection_edit_check.php';

// The two captures have equal types and arity. Only the demanded address changes.
foreach ($changes as $edit => [$source]) {
	$directory = "$work/fresh-$edit";
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	$ir = '';
	foreach ($manifest['sources'] as $file) $ir .= file_get_contents("$directory/$file");
	foreach (['leaf', 'relay', 'probe'] as $name) {
		if (preg_match_all("/^define [^@\\n]+@fn_g\\.$name\\(([^)]*)\\)/m", $ir, $matches) !== 1)
			throw new \RuntimeException("Missing shared $name at edit $edit");
		$parameters = $matches[1][0];
		$slot = (int)($source === $second);
		if ($name !== 'leaf') $slot = 1 - $slot;
		$expected = $source === $direct ? [] : ["%darg$slot"];
		preg_match_all('/%darg[0-9]+/', $parameters, $providers);
		$places = ($name === 'leaf' ? 1 : 2) + (int)($source !== $direct);
		if ($providers[0] !== $expected || substr_count($parameters, 'ptr %p') !== $places)
			throw new \RuntimeException("Wrong owner inputs for $name at edit $edit: $parameters");
	}
}
