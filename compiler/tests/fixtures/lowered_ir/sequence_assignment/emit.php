<?php

declare(strict_types=1);

use scpp\compiler\{Scalar_Cpp, Scalar_Llvm, lowered_sequence_assignment, scalar_function, scalar_place,
	scalar_return, scalar_signature, sequence_assignment};

require_once __DIR__ . '/../../../../boot.php';
require_once __DIR__ . '/../../../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../../../../05_backend/emit_cpp/unit.php';
require_once __DIR__ . '/../../../../05_backend/emit_llvm/unit.php';

// Supply both initialized slots from the native observer, including its throwing element layout.
$cpp = new Scalar_Cpp(true);
$llvm = new Scalar_Llvm(true);
foreach (sequence_assignment::cases() as $mode) {
	$fn = new scalar_function(new scalar_signature($mode->value, ['place', 'place'], null, true, ['sequence', 'sequence']));
	$fn->instructions[] = new lowered_sequence_assignment($mode, 'Tracked', new scalar_place('p0', 'sequence'), new scalar_place('p1', 'sequence'));
	$fn->return_kind = scalar_return::absent;
	echo $fn->dump();
	$cpp->function($fn);
	$llvm->function($fn);
}
file_put_contents($argv[1] . '/assign.cpp', $cpp->finish(false));
file_put_contents($argv[1] . '/assign.ll', $llvm->finish());
