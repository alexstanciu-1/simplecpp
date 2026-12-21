<?php
declare(strict_types=1);

use scpp\compiler\{Program_Frontend, Program_Loader, entry_target, flavor};

require dirname(__DIR__, 3) . '/boot.php';
$dir = sys_get_temp_dir() . '/exports-' . bin2hex(random_bytes(6));
mkdir($dir);
try {
	$cases = [
		['export function answer(int $x): int { return $x; }', null],
		['export function answer(int &$x): int { return $x; }', 'Unsupported export parameter'],
		['export function answer(int $x = 0): int { return $x; }', 'Unsupported export parameter'],
		['export function answer(): string { return "x"; }', 'Unsupported export'],
		['export function answer<T>(T $x): T { return $x; }', null],
		['export function answer<T>(T &$x): T { return $x; }', 'Unsupported export parameter'],
		['export function answer<T>(T $x): int { return 1; }', 'Unsupported generic export'],
		['export struct X {}', 'Expected individual function export'],
		['export { }', 'Expected individual function export'],
		['export namespace X {}', 'Expected individual function export'],
		['global $x int = 1;', 'Unsupported library initialization'],
		['return 1;', 'Top-level executable statements'],
	];
	$cases[] = ['export int answer(int x) { return x; }', null, flavor::cpp];
	$cases[] = ['export function answer(x: int): int { return x; }', null, flavor::js];
	$cases[] = ["export def answer(x: int) -> int:\n    return x\n", null, flavor::python];
	foreach ($cases as $case) {
		[$body, $error] = $case;
		$syntax = $case[2] ?? flavor::php;
		$path = 'ops.' . $syntax->source_extension();
		file_put_contents("$dir/$path", $body);
		$s = Program_Loader::modules(['lib'=>['root'=>$dir, 'sources'=>[$path=>$syntax], 'dependencies'=>[]]], 'lib', library:true);
		$s->configure_library('lib', []);
		try {
			$p = (new Program_Frontend())->prepare($s, new entry_target(31));
			if ($error !== null || !$p->entry->file->declarations['func:answer']->exported || $s->entry->entry !== null) {
				throw new LogicException("Unexpected admission: $body");
			}
		} catch (RuntimeException $e) {
			if ($error === null || !str_contains($e->getMessage(), $error)) throw $e;
		}
	}
	echo count($cases) . " library declaration cases passed\n";
} finally {
	foreach (glob("$dir/ops.*") as $file) unlink($file);
	rmdir($dir);
}
