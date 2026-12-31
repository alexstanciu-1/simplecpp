<?php

declare(strict_types=1);

// Shared record callbacks cover copy, drop, commit and assignment independent of type count.
// On demand. Increase nominal diversity without changing the workload per record.
putenv('SCPP_COMPACT_BUFFER=1');
$reference = in_array('--concrete', $argv, true);
require_once __DIR__ . '/../specialize.php';
$root = $argv[1];
$iterations = (int)($argv[2] ?? 2);
if (!is_dir("$root/app")) mkdir("$root/app", 0777, true);
file_put_contents("$root/app/module.json", '{"name":"app","general_api":true,"sources":["ops.phs","main.phs"]}');
$ops = preg_replace('/^export /m', '', file_get_contents(__DIR__ . '/records.inc'));
file_put_contents("$root/app/ops.phs", $reference ? specialize_fixture($ops) : $ops);
$types = $body = '';
for ($i = 1; $i <= 8; ++$i) {
	$types .= "struct Row$i { public int \$id; public string \$text; }\n";
	$body .= str_replace('@', (string)$i, <<<'PHS'
$row@ Row@;
$row@->id=$turn;
$row@->text="an allocation-backed string for the record benchmark";
$box@ Box<Row@>;
$box@[]=$row@;
$box@[]=$row@;
$read@=$box@[0];
$box@[1]=$read@;
$copy@=$box@;
$last@=$copy@[1];
if ($last@->id!==$turn || $last@->text!==$row@->text) {return 1;}

PHS);
	if (!in_array($i, [1, 4, 8], true)) continue;
	file_put_contents("$root/app/main.phs", $types . '$turn=0; while($turn<' . $iterations . '){' . $body . '$turn+=1;} echo $turn;');
	$dir = "$root/Row$i";
	foreach (['cpp', 'llvm'] as $backend) {
		$command = [PHP_BINARY, __DIR__ . '/../../../tools/lowered_ir.php', $backend, "$root/app/module.json", "$dir/$backend"];
		passthru(implode(' ', array_map('escapeshellarg', $command)), $status);
		if ($status) throw new RuntimeException("Emission failed for $i $backend");
	}
	$cpp_ops = file_get_contents("$dir/cpp/app/ops.cpp");
	$ops = file_get_contents("$dir/llvm/app/ops.ll");
	$llvm = file_get_contents("$dir/llvm/app/main.ll");
	$cpp = file_get_contents("$dir/cpp/app/main.cpp");
	$file = "$dir/llvm/runtime_bindings.cpp";
	$native = is_file($file) ? file_get_contents($file) : '';
	$counts = [
		substr_count($ops, 'define void @scpp_g_'),
		preg_match_all('/^define .*@fn_/m', $ops),
		preg_match_all('/^static void (?:acquire|release|copy|drop)_r_Row/m', $cpp),
		preg_match_all('/^define internal void @g\.(?:copy|drop)\.r_Row/m', $llvm),
		substr_count($native, 'extern "C" const scpp_ir::sequence_layout g_buffer_r_Row'),
		substr_count($llvm, 'define internal void @g.record.'),
		substr_count($llvm, 'ptr @scpp_record_copy, ptr @scpp_record_move'),
	];
	if (preg_match_all('/^extern .*void scpp_g_.*\{$/m', $cpp_ops) !== $counts[0]
		|| preg_match_all('/^void fn_.*\{$/m', $cpp_ops) !== $counts[1])
		throw new RuntimeException("C++ and LLVM disagree on method sharing for $i");
	if ($reference && ($counts[0] || $counts[1] !== 3 * $i)) throw new RuntimeException("Expected concrete control for $i");
	echo "Rows $i ", implode(' ', $counts), "\n";
	if (!$reference && !in_array('--baseline', $argv, true) && $counts !== [3, 0, 0, 0, 0, 4, $i])
		throw new RuntimeException("Unexpected record implementations for $i");
}
