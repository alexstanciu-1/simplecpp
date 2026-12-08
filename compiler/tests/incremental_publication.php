<?php

declare(strict_types=1);
namespace scpp\compiler {
	// Count contract serialization without adding production instrumentation.
	function json_encode(mixed $value, int $flags = 0, int $depth = 512): string|false
	{
		$GLOBALS['publication_contract_reads']++;
		return \json_encode($value, $flags, $depth);
	}
}
namespace {
require_once __DIR__ . '/../boot.php';
use scpp\compiler\{scope, Source_Frontend, Symbol_Publication, Dependency_Watches, flavor, source_file, change_status};
function verify(bool $ok, string $message): void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}
/** Counts dependency notifications independently of preparation. */
final class Publication_Observer implements \scpp\compiler\dependency_watcher
{
	public int $calls = 0;

	public function dependency_source_key(): string
	{
		return 'observer';
	}

	public function invalidate_dependencies(): void
	{
		++$this->calls;
	}
}

foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor) {
	$make = static function (string $path, string $name) use ($flavor): \scpp\compiler\ast_file_node {
		$header = $flavor === flavor::cpp ? 'void ' . $name . '()' : 'function ' . $name . '(): void';
		return (new Source_Frontend())->collect(new source_file($path, $header . '{}', $flavor));
	};
	$scope = new scope();
	$watches = new Dependency_Watches();
	$a = $make('a', 'shared');
	$b = $make('b', 'shared');
	$c = $make('c', 'shared');
	$other = $make('other', 'other');
	$GLOBALS['publication_contract_reads'] = 0;
	Symbol_Publication::changes(['a' => $a, 'other' => $other], [], $scope, $watches);
	verify($GLOBALS['publication_contract_reads'] === 2, 'Initial publication contracts');
	$entry = $scope->entry('func:shared');
	$other_entry = $scope->entry('func:other');
	$GLOBALS['publication_contract_reads'] = 0;
	Symbol_Publication::changes([], [], $scope, $watches);
	verify($GLOBALS['publication_contract_reads'] === 0, 'No-op inspected declaration contracts');
	verify($entry->status === change_status::none && $other_entry->status === change_status::none, 'Status reset');
	$replacement = $make('a', 'shared');
	$GLOBALS['publication_contract_reads'] = 0;
	Symbol_Publication::changes(['a' => $replacement], [$a], $scope, $watches);
	verify($GLOBALS['publication_contract_reads'] === 2, 'Replacement inspected unaffected contracts');
	verify($scope->entry('func:shared') === $entry && $entry->status === change_status::changed, 'Stable replacement');
	$a = $replacement;
	Symbol_Publication::changes(['c' => $c, 'b' => $b], [], $scope, $watches);
	[$na, $nb, $nc] = [$a->functions()[0], $b->functions()[0], $c->functions()[0]];
	verify($scope->declarations['func:shared'] === $na && $na->duplicate_element() === $nb
		&& $nb->duplicate_element() === $nc, 'Sorted duplicate insertion');
	$GLOBALS['publication_contract_reads'] = 0;
	Symbol_Publication::changes([], [$b], $scope, $watches);
	verify($GLOBALS['publication_contract_reads'] === 0, 'Ambiguous update inspected unrelated contracts');
	verify($na->duplicate_element() === $nc && $nb->duplicate_element() === null, 'Middle removal');
	Symbol_Publication::changes([], [$a], $scope, $watches);
	verify($entry->declaration() === $nc && $na->duplicate_element() === null, 'Duplicate recovery');
	Symbol_Publication::changes([], [$c], $scope, $watches);
	verify($entry->status === change_status::removed && $entry->declaration() === null, 'Tombstone');
	Symbol_Publication::changes([], [], $scope, $watches);
	verify($entry->status === change_status::removed, 'No-op lost tombstone');
	Symbol_Publication::changes(['b' => $b], [], $scope, $watches);
	verify($scope->entry('func:shared') === $entry && $entry->declaration() === $nb
		&& $entry->status === change_status::added, 'Stable reactivation');
	verify($scope->entry('func:other') === $other_entry && $other_entry->declaration() === $other->functions()[0]
		&& $other_entry->status === change_status::none, 'Unaffected symbol changed');
	// Full publication with an unchanged head must still detect a shorter or replaced tail.
	$pair = ['b' => $b, 'c' => $c, 'other' => $other];
	Symbol_Publication::completed($pair, $scope);
	verify($entry->status === change_status::changed && $nb->duplicate_element() === $nc, 'Full publication missed new tail');
	Symbol_Publication::completed($pair, $scope);
	verify($entry->status === change_status::none, 'Full publication changed an identical chain');
	$c = $make('c', 'shared');
	$pair['c'] = $c;
	Symbol_Publication::completed($pair, $scope);
	verify($entry->status === change_status::changed && $nb->duplicate_element() === $c->functions()[0],
		'Full publication missed replaced tail');
	Symbol_Publication::completed(['b' => $b, 'other' => $other], $scope);
	verify($entry->status === change_status::changed && $entry->declaration() === $nb, 'Full publication missed removed tail');

	// Absent and ambiguous both lack a fingerprint, but crossing that boundary must notify.
	$observer = new Publication_Observer();
	$watches->watch($entry, $observer);
	Symbol_Publication::changes(['c' => $c], [], $scope, $watches);
	Symbol_Publication::changes([], [$b, $c], $scope, $watches);
	verify($observer->calls === 2 && $entry->status === change_status::removed, 'Ambiguous-to-absent notification');
	Symbol_Publication::changes([], [], $scope, $watches);
	verify($observer->calls === 2, 'Empty update notified an observer');
	Symbol_Publication::changes(['c' => $c, 'b' => $b], [], $scope, $watches);
	verify($observer->calls === 3 && $entry->status === change_status::added, 'Absent-to-ambiguous notification');
	Symbol_Publication::changes([], [$b], $scope, $watches);
	verify($observer->calls === 4 && $scope->entry('func:shared') === $entry && $entry->declaration() === $c->functions()[0],
		'Removing ambiguous head did not restore surviving declaration');
}
// A parameter rename changes only name-dependent calls, for both publication entry points.
foreach (['full', 'changed'] as $path) {
	$frontend = new Source_Frontend();
	$collect = static fn(string $file, string $text) => $frontend->collect(new source_file($file, $text, flavor::php));
	$provider = static fn(string $name) => $collect('provider', 'function pick(int $' . $name . '):int { return $' . $name . '; }');
	$files = [
		'provider' => $provider('value'),
		'callers' => $collect('callers', 'function named():int { return pick(value: 7); } function positional():int { return pick(7); }'),
		'entry' => $collect('entry', 'return named();'),
	];
	$scope = Symbol_Publication::completed($files);
	$program = \scpp\compiler\Program_Preparation::prepare('entry', $files, new \scpp\compiler\entry_target(31), $scope);
	$watches = $program->dependencies;
	[$named, $positional] = $files['callers']->functions();
	foreach (['renamed', 'value'] as $parameter) {
		$old = $files['provider'];
		$files['provider'] = $provider($parameter);
		if ($path === 'full') Symbol_Publication::completed($files, $scope, $watches);
		else Symbol_Publication::changes(['provider' => $files['provider']], [$old], $scope, $watches);
		verify(!$named->body()->is_prepared() && $positional->body()->is_prepared(), "$path rename invalidation");
		\scpp\compiler\Function_Preparation::declarations($scope, $watches);
		try {
			\scpp\compiler\Function_Preparation::bodies($files['callers'], $scope, $watches);
			verify($parameter === 'value' && $named->body()->is_prepared(), "$path expected rename diagnostic");
		} catch (\scpp\compiler\diagnostic $error) {
			verify($parameter === 'renamed' && str_contains($error->getMessage(), 'Unknown named argument: value'),
				"$path unexpected diagnostic: " . $error->getMessage());
		}
	}
}
echo "Changed-source publication: selective contracts, stable slots, duplicates and recovery passed for all flavors\n";
}
