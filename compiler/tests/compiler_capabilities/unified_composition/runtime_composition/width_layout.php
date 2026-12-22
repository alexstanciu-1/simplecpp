<?php
declare(strict_types=1);

use scpp\compiler\sequence_header;

require_once __DIR__ . '/../../../../05_backend/lowering/sequence_header.php';

foreach ([
	[sequence_header::compact, 1, 1, 0, 16, 8, null, 4294967295],
	[sequence_header::retained, 1, 1, 0, 24, 8, null, 4294967295],
	[sequence_header::wide, 1, 1, 0, 24, 8, null, PHP_INT_MAX],
	[sequence_header::wide, 1, 1, 23, 24, 8, 23, PHP_INT_MAX],
    [sequence_header::compact, 1, 1, 1, 24, 8, 23, 4294967295],
    [sequence_header::compact, 1, 1, 127, 128, 8, 127, 4294967295],
    [sequence_header::wide, 1, 1, 128, 144, 8, 143, PHP_INT_MAX],
	[sequence_header::compact, 8, 8, 4, 40, 8, 39, 4294967295],
	[sequence_header::wide, 24, 8, 2, 56, 8, 55, intdiv(PHP_INT_MAX, 24)],
	[sequence_header::wide, 64, 64, 2, 192, 64, 191, intdiv(PHP_INT_MAX, 64)],
] as [$policy, $stride, $align, $n, $size, $alignment, $tag, $maximum]) {
	if ($policy->layout($stride, $align, $n) !== compact('size','alignment','tag','maximum'))
		throw new RuntimeException("Invalid layout for $policy->name, $stride, $n");
}
try {
	sequence_header::wide->layout(1, 1, PHP_INT_MAX);
	throw new RuntimeException('Missing overflow check');
} catch (OverflowException) {}
