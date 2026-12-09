<?php

declare(strict_types=1);

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/lowering/scalars.php';

use scpp\compiler\{Lowering_Publication, Program_Frontend, application_collection_type, callback_type_definition,
	entry_target, flavor, source_file};

function verify(bool $ok, string $message): void
{
	if (!$ok) throw new RuntimeException($message);
}

$source = 'class Result { public int $id = 0; } class Item { public int $id = 1; }'
	. ' class Box { public int $id = 2; }'
	. 'function inspect(callback<vector<Item>,vector<Box>> $worker, vector<Box> $items):Result {return new Result();}'
	. 'return 0;';
$program = (new Program_Frontend())->prepare_sources('main.phs',
	['main.phs' => new source_file('main.phs', $source, flavor::php)], new entry_target(31));
$signature = $program->files[$program->entry_path]->functions()[0];
$callback = $signature->parameters[0]->type_def();
verify($callback instanceof callback_type_definition, 'Expected a nested callback signature');
$result = $callback->result;
$input = $callback->inputs[0];
verify($result instanceof application_collection_type && $input instanceof application_collection_type,
	'Expected concrete callback collections');
verify($signature->parameters[1]->type_def() === $input, 'Repeated collection lost its canonical identity');
verify(array_values($result->concrete_types()) !== array_values($input->concrete_types()),
	'Independent nested element contracts must keep separate identities');

// Publish a supported nested callback contract in a provider unit with no reference to its body.
$provider = 'class Result {public int $id = 0;} '
	. 'function inspect(callback<Result,vector<int>> $worker, vector<int> $items):Result {return new Result();}';
$prepared = (new Program_Frontend())->prepare_sources('main.phs', [
	'main.phs' => new source_file('main.phs', 'return 8;', flavor::php),
	'provider.phs' => new source_file('provider.phs', $provider, flavor::php),
], new entry_target(31));
$publication = new Lowering_Publication($prepared);
$symbol = $publication->units['provider.phs']->symbols['func:inspect'];
$callback = $symbol->contract->callbacks[0];
verify($symbol->contract->owner_result_payload === 'Result' && $callback->owner_result_payload === 'Result',
	'Expected both the outer and nested owner-result contract');
verify($callback->inputs === ['snapshot'] && $callback->parameter_types === ['vector']
	&& $symbol->contract->parameter_types[1] === $callback->parameter_types[0],
	'Callback and outer signature must publish the same sequence storage');
$publication->finish(['main.phs' => true]);
verify(!isset($symbol->body), 'Publishing a callback contract must leave the unrelated provider body unloaded');

echo "Nested signature identity and body-independent publication passed\n";
