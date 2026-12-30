<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once dirname(__DIR__, 4) . '/boot.php';
require_once dirname(__DIR__, 4) . '/types/library_record.php';

/** Fail on accidental acceptance or a diagnostic from a different stage. */
function reject(\Closure $check, string $reason): void
{
	try {
		$check();
	} catch (\RuntimeException $error) {
		if (str_contains($error->getMessage(), $reason)) return;
		throw $error;
	}
	throw new \RuntimeException("Missing rejection for $reason");
}

/** @return array<string,array> */
function publish(string $root, string $source, bool $grant = true): array
{
	file_put_contents("$root/table.phs", $source);
	$session = (new Module_Loader())->load("$root/module.json");
	if ($grant) foreach ($session->entry->sources as $unit) $session->authorize_buffer_operations($unit);
	$program = (new Program_Frontend())->prepare($session, new entry_target(31));
	return Library_Record::headers($program);
}

/** A real interface generation with an empty archive. This test never invokes a linker.
 * @param array<string,array> $rows @param array<string,string> $requires */
function installed(string $root, array $rows, array $requires = []): compilation_session
{
	$archive = "!<arch>\n";
	$pin = hash('sha256', $archive);
	$bytes = json_encode(['module'=>'testlib', 'schema'=>1, 'target'=>library_package::target(), 'value_abis'=>library_package::VALUE_ABIS,
		'functions'=>[], 'records'=>$rows, 'archives'=>[$pin], 'requires'=>$requires], JSON_THROW_ON_ERROR);
	$generation = hash('sha256', $bytes);
	$dir = "$root/$generation";
	if (!is_dir($dir)) {
		mkdir($dir);
		file_put_contents("$dir/interface.json", $bytes);
		file_put_contents("$dir/$pin.a", $archive);
	}
	$package = library_package::load($root, 'testlib', $generation);
	$session = (new Module_Loader())->load("$root/client/module.json");
	$session->configure_library(null, [], $package->providers, array_map(static fn(array $row): array => ['testlib', $row], $package->records));
	return $session;
}

/** @return array<string,bool> */
function observations(string $root, string $source): array
{
	file_put_contents("$root/table.phs", $source);
	$session = (new Module_Loader())->load("$root/module.json");
	foreach ($session->entry->sources as $unit) $session->authorize_buffer_operations($unit);
	$program = (new Program_Frontend())->prepare($session, new entry_target(31));
	$family = $program->files['table.phs']->declaration_nodes[0];
	$observed = [];
	foreach ($family->methods as $name => $method) {
		$body = $method->shared_body->body();
		$first = $body->statements[0];
		$read = match ($name) {
			'clear' => null,
			'observe' => $body->statements[2]->body->statements[0]->initializer,
			'read' => $first->value,
			'hash' => $first->value->operand,
			default => $first->value->left,
		};
		if ($read !== null) $observed[$name] = $read->borrowed;
	}
	return $observed;
}

/** Compare settled dependencies, physical places, projections and source values after recovery.
 * @return list<array> */
function calls(ast_file_node $file): array
{
	$result = [];
	foreach ($file->main()->body()->statements as $statement) {
		if (!$statement instanceof ast_local_declaration || !($value = $statement->initializer) instanceof ast_call_expression) continue;
		$target = $value->implementation();
		if (!$target instanceof generic_call_binding || !$target->shared_plan?->record) throw new \RuntimeException('Expected an installed shared call');
		$result[] = [$target->name(), $target->shared_plan->record->interface_data(), $target->return_type_def()->name,
			array_map(static fn(ast_expression $arg) => $arg->constant(), $value->arguments)];
	}
	if (!$result) throw new \RuntimeException('Missing installed calls');
	return $result;
}

Generic_Policy::select_compact(true);
$root = ($argv[1] ?? sys_get_temp_dir()) . '/sparse-' . bin2hex(random_bytes(6));
mkdir("$root/client", 0777, true);
register_shutdown_function(static function () use ($root): void {
	$files = new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS);
	foreach (new \RecursiveIteratorIterator($files, \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
		if ($entry->isDir()) rmdir($entry->getPathname());
		else unlink($entry->getPathname());
	}
	rmdir($root);
});
file_put_contents("$root/module.json", '{"kind":"library","name":"testlib","sources":["table.phs"]}');
file_put_contents("$root/client/module.json", '{"name":"example","sources":["client.phs"],"entry":"client.phs"}');
$client = file_get_contents(__DIR__ . '/client.phs');
file_put_contents("$root/client/client.phs", $client);
$source = file_get_contents(__DIR__ . '/composition.phs');
$observer = file_get_contents(__DIR__ . '/observer.phs');
$rows = publish($root, $source . $observer);
if ($rows['DenseOnly']['storage'] !== 'compact32' || $rows['DenseOnly']['fields'] !== ['items'=>'T']
	|| $rows['SparseProducts']['fields']['items']['element']['fields'] !== [
		'first'=>['binder'=>'Y'], 'stamp'=>['fixed'=>'int'], 'second'=>['binder'=>'X'], 'original'=>['binder'=>'Y']])
	throw new \RuntimeException('Incorrect canonical field order or legacy profile');

$target = new entry_target(31);
$frontend = new Program_Frontend();
$session = installed($root, $rows);
$program = $frontend->prepare($session, $target);
foreach ($program->files as $file) {
	if ($file->type_availability->buffer_operations) throw new \RuntimeException('Import granted private operations');
}
reject(fn() => publish($root, $source, false), 'sparse_buffer');
reject(fn() => publish($root, 'data struct Raw { private sparse_buffer<int> $data;
	public function size():int { return __runtime_sparse_count($this->data); } }'), 'shared record projection');
reject(fn() => publish($root, str_replace('private sparse_buffer', 'public sparse_buffer', $source)), 'private runtime field');
reject(fn() => publish($root, str_replace('7, "stamp"', '7, "missing"', $source)), 'declared sparse member');
reject(fn() => publish($root, str_replace('$stamp, $x, $y);', '$stamp, $x);', $source)), 'product arity');
reject(fn() => publish($root, str_replace('$stamp, $x, $y);', '$stamp, $y, $x);', $source)), 'field mismatch');
reject(fn() => publish($root, str_replace('items, $this->plan)', 'items, $this->items)', $source)), 'compact relocation plan');

$expected = ['read'=>false, 'hash'=>true, 'direct'=>true, 'sibling'=>false, 'observe'=>true];
if (observations($root, $observer) !== $expected) throw new \RuntimeException('Invalid synchronous observation proof');
Generic_Policy::select_sparse(true, true, false);
if (array_filter(observations($root, $observer))) throw new \RuntimeException('Owned control borrowed a slot');
Generic_Policy::select_sparse(true, true, true);
foreach (['$n = $this->clear();', '$n = __runtime_sparse_replace($this->items, 0, $x);',
	'$n = $this->read();', '$n = $item;', '$count = $count / $i;'] as $barrier) {
	$body = str_replace('if (__scpp_key_equal', "$barrier if (__scpp_key_equal", $observer);
	if (observations($root, $body)['observe']) throw new \RuntimeException("Borrow crossed $barrier");
}

$edits = [
	['fields', 'items', 'owner', 'dense'],
	['fields', 'items', 'element', 'fields', 'second', 'binder', 'Y'],
	['fields', 'items', 'element', 'fields', 'stamp', 'fixed', 'bool'],
	['fields', 'items', 'element', 'fields', 'first', 'binder', 'Unknown'],
	['fields', 'nested', 'element', 'fields', 'payload', 'fields', 'original', 'binder', 'Missing'],
	['fields', 'items', 'element', 'fields', array_reverse($rows['SparseProducts']['fields']['items']['element']['fields'], true)],
	['fields', array_reverse($rows['SparseProducts']['fields'], true)],
	['methods', 'seed', 'projection', 'places', []],
	['methods', 'seed', 'projection', 'providers', 'layoutmember1', ['member2', 'buffer']],
	['methods', 'seed', 'projection', 'sparse', 'member1', 1, ['stamp', 1]],
	['methods', 'seed', 'projection', 'vectors', 'items', 'word'],
	['methods', 'seed', 'parameters', 'x', ['X','reference']],
	['methods', 'first', 'binder', 0],
	['methods', 'first', 'symbol', 'foreign'],
	['methods', 'first', 'writes', [true]],
	['roles', ['Map'=>['X', 'Y']]],
	['storage', 'compact32'],
];
foreach ($edits as $edit) {
	$invalid = $rows;
	$value = array_pop($edit);
	$slot = &$invalid['SparseProducts'];
	foreach ($edit as $key) $slot = &$slot[$key];
	$slot = $value;
	unset($slot);
	reject(fn() => $frontend->prepare(installed($root, $invalid), $target), 'Invalid');
}
reject(fn() => installed($root, $rows, ['testlib'=>str_repeat('f', 64)]), 'Invalid dependency identity');
reject(fn() => installed($root, $rows, ['other'=>'unpinned']), 'Invalid dependency identity');

$product = 'Product_' . hash('sha256', 'SparseProducts/items');
foreach ([
	'$x sparse_buffer<int>;' => 'sparse_buffer',
	'$x SparseValues<int>; $y = $x->items;' => 'private',
	'$x = __runtime_sparse_count(0);' => '__runtime_sparse_count',
	'$x ' . $product . '<int,int>;' => $product,
	'$x SparseProducts<bool,int>; $n = $x->second();' => 'Unavailable installed member storage',
] as $body => $message) {
	file_put_contents("$root/client/client.phs", $body);
	reject(fn() => $frontend->prepare(installed($root, $rows), $target), $message);
}

$previous = $header = $initial = null;
$stamp = time();
foreach ([$client, $client, str_replace('seed(42)', 'seed(44)', $client), '$broken SparseMissing<int>;', $client] as $revision) {
	file_put_contents("$root/client/client.phs", $revision);
	touch("$root/client/client.phs", ++$stamp);
	$session = (new Incremental_Frontend())->collect(installed($root, $rows), $previous);
	$header ??= $session->library_headers;
	if ($session->library_headers !== $header) throw new \RuntimeException('Rebuilt unmodified private headers');
	$previous = $session;
	if (str_contains($revision, 'SparseMissing')) {
		reject(fn() => Incremental_Preparation::prepare($session, $target), 'SparseMissing');
		reject(fn() => $frontend->prepare(installed($root, $rows), $target), 'SparseMissing');
		Generation_Cleanup::failed($session);
		continue;
	}
	Incremental_Preparation::prepare($session, $target);
	$fresh = $frontend->prepare(installed($root, $rows), $target);
	$current = $session->files()[$session->entry_key()];
	$facts = calls($current);
	$initial ??= $facts;
	if ($facts !== calls($fresh->entry->file) || ($revision === $client) !== ($facts === $initial))
		throw new \RuntimeException('Stale installed call after client edit');
}
echo "Sparse preparation, publication and recovery passed\n";
