<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once dirname(__DIR__, 3) . '/compiler/05_backend/emit_llvm_2/worker_host.php';

echo Llvm2_Worker_Host::ir();
foreach (Llvm2_Worker_Host::storage_types() as $name => $type) {
	echo "\ndefine i64 @probe_{$name}_size() {\n  ret i64 ptrtoint (ptr getelementptr ($type, ptr null, i32 1) to i64)\n}\n";
	echo "define i64 @probe_{$name}_alignment() {\n  ret i64 ptrtoint (ptr getelementptr ({i8, $type}, ptr null, i32 0, i32 1) to i64)\n}\n";
}
