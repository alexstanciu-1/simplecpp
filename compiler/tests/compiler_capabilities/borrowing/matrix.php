<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Lowering_Publication, Module_Loader, Program_Frontend, Scalar_Cpp, Scalar_Llvm};

require_once __DIR__ . '/../../../boot.php';
foreach (['lowering/scalars', 'emit_cpp/unit', 'emit_llvm/unit'] as $file) {
	require_once __DIR__ . '/../../../05_backend/' . $file . '.php';
}

// Run on demand with a fresh temporary directory. The expanded publication also needs its native headers.
$root = $argv[1];
mkdir($root . '/input');
mkdir($root . '/objects');
$providers = ($argv[2] ?? '') === 'providers';
$modules = $providers ? 'numeric ui webview mysqli io curl process filesystem json regex fcgi' : 'numeric json io filesystem';
$manifest = $root . '/input/module.json';
file_put_contents($manifest, json_encode(['entry' => 'main.phs', 'general_api' => $providers,
	'dependencies' => ['runtime' => ['modules' => explode(' ', $modules)]]]));
$prefix = 'struct S { public int $n; } class C { public int $n; } enum E:int {case A=1;} enum P {case A; case B(string $text);} ';
$all = 'int int8 uint16 float bool string null E S C value<C> shared<S> unique<S> weak<S> ?int ?string vector<int> hash<int,string> '
	. 'mixed dynamic json_document json_pull_reader Exception text_builder';
$imports = 'regex_nullable_offset_capture regex_offset_capture json_pull_reader json_document json_node json_parse_error curl_handle curl_response '
	. 'fcgi_exchange fcgi_listener fcgi_request file_stream unix_connection unix_listener mysqli mysqli_batch mysqli_cursor mysqli_layout mysqli_result '
	. 'mysqli_stmt mysqli_transaction_state fragment_session function_fragment process_channel process_handle process_output ui_app ui_event ui_window '
	. 'webview file_lock_handle file_pin_handle file_stamp';
$groups = ['read write return' => $providers ? $imports : $all];
if (!$providers) {
	$groups += ['read write' => 'P', 'read' => 'fixed_array<byte,3> function<int(int)>', 'write' => 'cursor<items>',
		'' => 'void never ?S result<int> result_or_bool<int> result_or_false<int> segment<int> callback<int,int>'];
}
$accepted = $rejected = 0;
foreach ($groups as $permissions => $types) {
	foreach (explode(' ', $types) as $type) {
		$source = $prefix . ($type === 'cursor<items>' ? 'function items():Iterator<int> {yield 1;} ' : '');
		$cases = [];
		foreach (['read' => 'const ', 'write' => ''] as $mode => $qualifier) {
			$param = $qualifier . $type . ' &$v';
			$pair = 'function useIt(' . $param . '):void {} function f(' . $param . '):void ';
			$cases[$mode] = $pair . '{useIt($v);}';
			$cases[$mode . '-alias'] = $pair . '{$a =& $v; useIt($a);}';
		}
		$cases['return'] = 'function &pick(' . $param . '):' . $type . ' {return $v;} function f(' . $param . '):void {$a =& pick($v);}';
		foreach ($cases as $shape => $body) {
			$key = $type . ':' . $shape;
			$expected = in_array(explode('-', $shape)[0], explode(' ', $permissions), true);
			file_put_contents($root . '/input/main.phs', $source . $body . ' return 0;');
			$module = (new Module_Loader())->load($manifest);
			try {
				$program = (new Program_Frontend())->prepare($module, new entry_target(31));
			} catch (diagnostic|diagnostic_group $error) {
				if ($expected) throw new RuntimeException($key, previous: $error);
				echo $key, " rejected ", $error->getMessage(), "\n";
				++$rejected;
				continue;
			}
			if (!$expected) throw new RuntimeException('Unexpected admission ' . $key);
			$units = (new Lowering_Publication($program, []))->finish();
			foreach (['cpp' => new Scalar_Cpp(true), 'll' => new Scalar_Llvm(true)] as $ext => $emitter) {
				foreach ($units as $unit) $emitter->unit($unit);
				file_put_contents($root . '/objects/' . $key . '.' . $ext, $emitter->finish());
			}
			echo $key, " emitted\n";
			++$accepted;
		}
	}
}
echo "Emitted $accepted, rejected $rejected\n";
