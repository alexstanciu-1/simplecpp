<?php

declare(strict_types=1);

// Shared record callbacks cover copy, drop, commit and assignment independent of type count.
// On demand. Generate a single-module client of the installed-library fixture.
putenv('SCPP_COMPACT_BUFFER=1');
putenv('SCPP_SHARED_GENERICS=unified');
$root = $argv[1];
$depth = (int)($argv[2] ?? 4);
if (!is_dir("$root/app")) mkdir("$root/app", 0777, true);
file_put_contents("$root/app/module.json", '{"name":"app","general_api":true,"sources":["ops.phs","main.phs"]}');
file_put_contents("$root/app/ops.phs", preg_replace('/^export /m', '', file_get_contents(__DIR__ . '/records.inc')));
foreach (['Box', 'Dict'] as $family) {
	$map = $family === 'Dict';
	$type = 'string';
	$value = '"managed text longer than the inline limit"';
	$source = '';
	for ($i = 1; $i <= $depth; ++$i) {
		$type = "$family<$type" . ($map ? ',int>' : '>');
		$x = '$x' . $i;
		$key = $map ? '1' : '0';
		$source .= "$x $type; $x" . ($map ? '[1]' : '[]') . "=$value; \$copy$i=$x; \$read$i={$x}[$key];\n";
		$value = $x;
		if (!in_array($i, [1, 2, 4, $depth], true)) continue;
		$probe = "\$p$i=\$copy$i;";
		for ($j=$i; $j>0; --$j) $probe .= "\$p" . ($j-1) . "=\$p{$j}[$key];";
		$body = $source . $probe . 'if ($p0 !== "managed text longer than the inline limit") {return 1;}';
		$iterations = (int)($argv[3] ?? 2);
		file_put_contents("$root/app/main.phs", '$turn=0; while($turn<' . $iterations . '){' . $body . '$turn+=1;} echo $turn;');
		$dir = "$root/$family$i";
		foreach (['cpp', 'llvm'] as $backend) {
			$command = [PHP_BINARY, __DIR__ . '/../../../tools/lowered_ir.php', $backend, "$root/app/module.json", "$dir/$backend"];
			exec(implode(' ', array_map('escapeshellarg', $command)), $output, $status);
			if ($status) throw new RuntimeException("Emission failed for $family$i $backend");
		}
		$cpp = file_get_contents("$dir/cpp/app/main.cpp");
		$llvm = file_get_contents("$dir/llvm/app/main.ll");
		$ops = file_get_contents("$dir/llvm/app/ops.ll");
		$file = "$dir/llvm/runtime_bindings.cpp";
		$native = is_file($file) ? file_get_contents($file) : '';
		$counts = [
			substr_count($ops, 'define void @scpp_g_'),
			preg_match_all('/^static void (?:acquire|release|copy|drop)_r_Q/m', $cpp),
			preg_match_all('/^define internal void @g\.(?:copy|drop)\.r_Q/m', $llvm),
			substr_count($native, 'extern "C" void scpp_stored_r_Q'),
			substr_count($native, 'struct r_Q'),
		];
		if (!in_array('--baseline', $argv, true)) {
			if ($counts !== [$map ? 3 : 2, 0, 0, 0, 0]) throw new RuntimeException("Unexpected implementations for $family$i");
			if ($i > 1 && (substr_count($llvm, 'define internal void @g.record.') !== 4
				|| substr_count($llvm, 'ptr @scpp_record_copy, ptr @scpp_record_move') !== $i-1))
				throw new RuntimeException("Unexpected descriptor sharing for $family$i");
		}
		echo "$family $i ", implode(' ', $counts), "\n";
	}
}
