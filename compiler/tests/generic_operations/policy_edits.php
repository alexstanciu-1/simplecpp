<?php

declare(strict_types=1);
namespace scpp\compiler;

// Keep caller visibility enabled so removing a shared implementation must also retire its inline copies.
putenv('SCPP_GENERIC_VISIBILITY=visible');
$function = 'function keep<T>(T $x):T where T:Element {return $x;}';
$record = 'data struct Cell<A> { public A $value; public function read<B>(B $n):A {return $this->value;} }';
$main = '$p Cell<int> = {value:3}; echo keep<int>(7),$p->read<int>(1); return 8;';
$specialized_function = "#[Specialize]\n" . $function;
$specialized_record = str_replace('public function', "#[Specialize]\npublic function", $record);
$capture = str_replace('return $this->value;', '$saved=$this->value; $read=fn(int $ignored):A=>$saved; return $read(0);', $record);
$defaulted = str_replace(['int $ignored', '$read(0)'], ['int $ignored=0', '$read()'], $capture);
$variadic = str_replace('int $ignored', 'int ...$ignored', $capture);
$specialized_capture = str_replace('public function', "#[Specialize]\npublic function", $variadic);
$changes = [
	[$function . "\n" . $record, $main, null],
	[$specialized_function . "\n" . $record, $main, null],
	[str_replace('return $x;', 'return $x+$x;', $specialized_function) . "\n" . $record, $main, 'Unsupported binary'],
	[$specialized_function . "\n" . $record, $main, null],
	[$specialized_function . "\n" . $specialized_record, $main, null],
	[$function . "\n" . $specialized_record, $main, null],
	[$function . "\n" . $capture, $main, null],
	[$function . "\n" . $defaulted, $main, null],
	[$function . "\n" . $variadic, $main, 'Unavailable shared implementation for Cell::read<A=int64, B=int64>'],
	[$function . "\n" . $specialized_capture, $main, null],
	[$function . "\n" . $record, $main, null],
];
$unchanged_through = array_key_last($changes);
$probe = 'data struct Probe<A> { public A $value; public function select<B>(B $x):B { return $x; } }';
foreach (['int>(1)', '?string>(null)', 'int>(1)'] as $binding) {
	$model = $function . "\n" . $record . "\n" . $probe . "\n"
		. 'function run():void { $p Probe<int>={value:7}; $copy=$p->select<' . $binding . '; }';
	$changes[] = [$model, 'run(); ' . $main, $binding[0] === '?' ? 'Unavailable descriptor for Probe::select<A=int64, B=nullable<string>>' : null];
}

$work = sys_get_temp_dir() . '/scpp-policy-' . bin2hex(random_bytes(8));
mkdir($work);
array_splice($argv, 1, 0, [$work]);
try {
	// The driver checks diagnostics, retained output on failure, caller identity, fresh units and no-op builds.
	require __DIR__ . '/../collection_edit_check.php';

	// Check the selected symbols independently. Fresh and retained builds could agree on the wrong policy.
	$prefix = $sdk ? 'fn_g.' : 'scpp_g_';
	$manifest = $sdk ? 'llvm-manifest.json' : 'manifest.json';
	foreach ($changes as $edit => [$source, , $error]) {
		if ($error) continue;
		$specialized = str_contains($source, $specialized_function);
		$method = str_contains($source, $specialized_record) || str_contains($source, $specialized_capture);
		$base = "$work/fresh-$edit";
		$data = json_decode(file_get_contents("$base/$manifest"), true, flags: JSON_THROW_ON_ERROR);
		$checked = [];
		foreach ($data['sources'] as $name => $path) {
			$unit = basename($name);
			if (!in_array($unit, ['main.phs', 'types.phs'], true)) continue;
			$text = file_get_contents("$base/$path");
			if (str_contains($text, $prefix . 'keep(') === $specialized
				|| str_contains($text, 'generic_internal_4_keep_internal_64_') !== $specialized
				|| str_contains($text, $prefix . 'Q_4_Cell_member_4_read(') === $method
				|| str_contains($text, 'generic_method_internal_4_read_internal_64_') !== $method) {
				throw new \RuntimeException("Wrong generic policy in $unit at edit $edit");
			}
			$checked[$unit] = true;
		}
		if (count($checked) !== 2) throw new \RuntimeException("Missing caller or declaration at edit $edit");
	}
} finally {
	$files = new \RecursiveDirectoryIterator($work, \FilesystemIterator::SKIP_DOTS);
	foreach (new \RecursiveIteratorIterator($files, \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
		if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
		else unlink($file->getPathname());
	}
	rmdir($work);
}
