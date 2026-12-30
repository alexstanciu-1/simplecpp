<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Each independently published archive owns its sampler and checks the selected target headers. */
function datetime_sample_service(string $clang): native_abi_package
{
	$probe = __DIR__ . '/clock_abi.c';
	$target = Llvm2_Target::facts()['triple'];
	$check = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		'-fsyntax-only', $probe], __DIR__);
	if ($check->exit_code !== 0) {
		throw new \RuntimeException("Incompatible Runtime 2 host clock ABI\n" . $check->stderr);
	}
	$clock = Llvm2_Target::datetime_clock();
	return native_abi_package::record_service('sample.phs', $probe,
		['scpp\\native\\time\\read_realtime'=>$clock['realtime'], 'scpp\\native\\time\\read_monotonic'=>$clock['monotonic']],
		Llvm2_Target::facts()['external']['datetime_clock_gettime'],
		'datetime\\ClockSample', $clock['timespec_bytes'], $clock['timespec_alignment'],
		['seconds'=>$clock['seconds_offset'], 'nanos'=>$clock['nanos_offset']], 'datetime-clock');
}
