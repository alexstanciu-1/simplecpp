<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Lowering_Publication, Module_Loader, Program_Frontend, Scalar_Cpp, Scalar_Llvm};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../../../05_backend/emit_cpp/unit.php';
require_once __DIR__ . '/../../../05_backend/emit_llvm/unit.php';

// Expanded provider publication only. Test concrete argument and return lowering as well as formation.
$root = $argv[1];
$modules = explode(' ', 'numeric ui webview mysqli io curl process filesystem json regex fcgi');
$types = explode(' ', 'regex_nullable_offset_capture regex_offset_capture json_pull_reader json_document json_node json_parse_error '
	. 'curl_handle curl_response fcgi_exchange fcgi_listener fcgi_request file_stream unix_connection unix_listener mysqli mysqli_batch '
	. 'mysqli_cursor mysqli_layout mysqli_result mysqli_stmt mysqli_transaction_state fragment_session function_fragment process_channel '
	. 'process_handle process_output ui_app ui_event ui_window webview file_lock_handle file_pin_handle file_stamp');
file_put_contents("$root/module.json", json_encode(['entry' => 'main.phs', 'general_api' => true, 'dependencies' => ['runtime' => ['modules' => $modules]]]));
$body = 'function slot<T>(T $x):T {return $x;} ';
foreach ($types as $type) $body .= "function check_$type($type \$x):$type {return slot<$type>(\$x);}\n";
file_put_contents("$root/main.phs", $body . 'return 0;');
$program = (new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
$units = (new Lowering_Publication($program, []))->finish();
foreach ([Scalar_Cpp::class, Scalar_Llvm::class] as $backend) {
	$text = '';
	foreach ($units as $unit) {
		$emitter = new $backend(true);
		$emitter->unit($unit);
		$text .= $emitter->finish();
	}
	foreach ($types as $type) {
		if (!str_contains($text, "fn_check_$type(")) throw new RuntimeException("Missing $type forwarding in $backend");
	}
	echo count($types) . " Element providers emitted by $backend\n";
}
