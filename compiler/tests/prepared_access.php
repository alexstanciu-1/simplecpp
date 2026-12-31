<?php

declare(strict_types=1);

namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';

function prepare_access(string $body): prepared_entry
{
	$source = new source_file('access.phs', $body . ' return 0;', flavor::php);
	return (new Source_Frontend())->prepare($source, new entry_target(31));
}

/** Require the intended preparation failure even when a fixture has several constraints. */
function reject_access(string $body, string $reason): void
{
	try {
		prepare_access($body);
	}
	catch (diagnostic $error) {
		if (str_contains($error->getMessage(), $reason)) return;
		throw $error;
	}
	throw new \RuntimeException("Expected $reason for $body");
}

$record = 'struct Row { public int $n; } ';
$exception = 'class Special extends Exception {} ';
foreach ([
	'$x ?int=1;' => reset_intent::absence,
	$record . '$x shared<Row>=null;' => reset_intent::release,
	$record . '$x weak<Row>;' => reset_intent::release,
	$exception . '$x ?Special=null;' => reset_intent::release,
	'$x function<int()>;' => reset_intent::release,
] as $declaration => $intent) {
	[$local, $reset] = prepare_access($declaration . ' unset($x);')->body()->statements;
	$projection = $intent === reset_intent::absence ? value_projection::nullable : value_projection::plain;
	if ($reset->intent !== $intent || value_projection::resolve($local->type_def()) !== $projection) {
		throw new \RuntimeException("Wrong reset or comparison state for $declaration");
	}
}
foreach ([$record . '$x unique<Row>;', '$x ?Exception=null;', $exception . '$x = new Special();', '$x result<int>=3;'] as $declaration) {
	reject_access($declaration . ' unset($x);', 'Cannot unset storage of type');
}

foreach (['result'=>value_projection::checked, 'result_or_false'=>value_projection::false_sentinel,
	'result_or_bool'=>value_projection::bool_sentinel] as $family => $projection) {
	$entry = prepare_access('$x ' . $family . '<string>="ok"; $s=""; $s.=$x;');
	if (value_projection::resolve($entry->body()->statements[0]->type_def()) !== $projection) {
		throw new \RuntimeException("Lost $family alternative");
	}
	reject_access('$x ' . $family . '<int>=3; $s=""; $s.=$x;', 'Unsupported compound operands');
}

// A scoped word read is narrower than the set of fields the provider can load.
$entry = prepare_access('class Row {public int $n; public bool $ok; public byte $tag;} '
	. 'function make():Row {return new Row();} $a=make()->n; $b=make()->ok; $c=make()->tag; '
	. '$rows hash<Row,string>; $d=$rows["x"]->n;');
foreach ([0=>record_access::scoped_shared, 1=>record_access::scoped_shared,
	2=>record_access::temporary_shared, 4=>record_access::temporary_shared] as $position => $access) {
	if ($entry->body()->statements[$position]->initializer->field_access !== $access) {
		throw new \RuntimeException("Wrong receiver lifetime at position $position");
	}
}

echo "Prepared access checks passed\n";
