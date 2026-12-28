<?php

declare(strict_types=1);
namespace scpp\compiler;

[$script, $stage, $caller_path, $worker_path, $stubs_path] = $argv;
require_once "$stage/compiler/boot.php";
require_once "$stage/compiler/05_backend/emit_llvm_2/worker_binding.php";

echo Llvm2_Worker_Binding::ir(file_get_contents($worker_path), file_get_contents($stubs_path),
	wrap: true, caller: file_get_contents($caller_path));
