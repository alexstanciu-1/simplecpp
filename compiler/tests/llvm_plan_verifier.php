<?php

declare(strict_types=1);
namespace scpp\compiler;
require_once __DIR__ . '/../boot.php';

putenv('SCPP_LLVM_BACKEND=fresh');
Llvm_Backend::selected();
$contracts = new Llvm_Contracts(new Llvm_Module_Inputs());
$entry = $contracts->signature(null);
$plan = new Function_Plan($entry, null, [], $contracts);
Llvm_Verify::check($plan);
$return = $plan->steps[0];
$value = $return->value;
$address = new Plan_Value(Plan_Kind::address, '%address');
$ref = new Function_Abi('probe', new Abi_Slot(null), [new Abi_Slot(null, true)]);
$invalid = [
	[new \scpp\compiler\Plan_Native('retain', [$address]), $return],
	[new \scpp\compiler\Plan_Native('drop', [$address]), $return],
	[],
	[new Plan_Jump('absent')],
	[new Plan_Label('bad'), $return],
	[$return, $return],
	[new Plan_Branch($value, 'entry', 'entry')],
	[new Plan_Store($value, $value), $return],
	[new Plan_Load($address, $address), $return],
	[new Plan_Binary($value, 'eq', $value, $value), $return],
	[new Plan_Field($address, $address, 0), $return],
	[new Plan_Call($value, $ref, []), $return],
	[new Plan_Call($value, $ref, [$value]), $return],
	[new Plan_Call($address, $ref, [$address]), $return],
	[new Plan_Return($address)],
];
foreach ($invalid as $i => $steps) {
	$plan->steps = $steps;
	try {
		Llvm_Verify::check($plan);
	} catch (\LogicException) {
		continue;
	}
	throw new \RuntimeException("Invalid plan accepted at $i");
}
