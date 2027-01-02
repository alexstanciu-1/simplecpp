<?php

declare(strict_types=1);
namespace scpp\compiler;

// Editing just the probe must retire and recreate the child in its unchanged declaring file.
if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$main = <<<'PHS'
#[Specialize]
function child<U>(U $x):U {return $x;}
echo probe<int>(2);
return 8;
PHS;
$closed = 'function probe<T>(T $z):int where T:Integer {return child<int>((int)$z);}';
$removed = str_replace('child<int>((int)$z)', '(int)$z', $closed);
$open = str_replace('child<int>((int)$z)', '(int)child<T>($z)', $closed);
$changes = [
	[$closed, $main, null],
	[$removed, $main, null],
	[$closed, $main, null],
	[$open, $main, null],
	[$closed, $main, null],
	[$removed, $main, null],
];
$unchanged_through = array_key_last($changes);
// Only a reachable generic method demands the explicitly specialized child.
$method = 'data struct Pair<A> { public A $n; public function get<B>(B $x):int {return child<int>(2);} }';
$direct = str_replace('echo probe<int>(2);', '$p Pair<int>={n:3}; echo $p->get<int>(4);', $main);
$unused = str_replace('echo probe<int>(2);', '', $main);
$chain = $closed . str_replace('child<int>', 'probe<int>', $method);
$changes[] = [$method, $direct, null];
$changes[] = [$chain, $direct, null];
$changes[] = [$chain, $unused, null];
$changes[] = [$chain, $direct, null];
$changes[] = [$method, $direct, null];
$changes[] = [$method, $unused, null];
// A closed method call in an unused template is not an independent root.
$relay = $method . 'function relay<V>(V $z):int {$p Pair<int>={n:3}; return $p->get<int>(4);}';
$indirect = str_replace('probe<int>', 'relay<int>', $main);
$changes[] = [$relay, $unused, null];
$changes[] = [$relay, $indirect, null];
$changes[] = [$relay, $unused, null];
require __DIR__ . '/../collection_edit_check.php';

foreach ($changes as $edit => [$source, $entry, $error]) {
	if ($error) continue;
	$directory = "$work/fresh-$edit";
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	$ir = '';
	foreach ($manifest['sources'] as $file) $ir .= file_get_contents("$directory/$file");
	$member = (int)($entry === $direct || $entry === $indirect);
	$probe = (int)($entry === $main || ($member && $source === $chain));
	$direct_call = (int)($source === $closed || $member);
	$demand = (int)($direct_call || $source === $open);
	$symbol = 'fn_Q_\w+_generic_internal_5_child_internal_64_[a-f0-9]{64}';
	if (substr_count($ir, 'define i64 @fn_g.relay(') !== (int)($entry === $indirect)
		|| substr_count($ir, 'define i64 @fn_g.Q_4_Pair_member_3_get(') !== $member
		|| substr_count($ir, 'define i64 @fn_g.probe(') !== $probe || str_contains($ir, '_generic_internal_5_probe_')
		|| str_contains($ir, '@fn_g.child(') || (!$demand && str_contains($ir, '_generic_internal_5_child_'))
		|| preg_match_all("/^define [^@\n]+@$symbol\\(/m", $ir) !== $demand
		|| preg_match_all("/call [^@\n]+@$symbol\\(/", $ir) !== $direct_call
		|| substr_count($ir, 'call { i64, i64 } %adapter0(') !== (int)($source === $open)) {
		throw new \RuntimeException("Wrong shared probe or specialized child demand at edit $edit");
	}
}
