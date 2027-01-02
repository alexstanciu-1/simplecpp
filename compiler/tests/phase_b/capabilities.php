<?php

declare(strict_types=1);
namespace scpp\compiler;

require $argv[1] . '/compiler/boot.php';
$catalog = json_decode(file_get_contents($argv[1] . '/compiler/metadata/fundamental.json'), true, flags: JSON_THROW_ON_ERROR);
$inventory = [
	'constraints'=>type_registry::GENERIC_FLAGS,
	'implications'=>type_registry::GENERIC_IMPLICATIONS,
	'collections'=>type_registry::COLLECTION_ROLES,
	'storage'=>type_registry::COLLECTION_TRANSPORT,
	'builders'=>type_registry::BUILDER_OPERATIONS,
	'operations'=>$catalog['operations'],
	'providers'=>$catalog['scalar_providers'],
	'conversions'=>$catalog['checked_conversions'],
	'output'=>type_registry::INTEGER_PHP_OUTPUT,
	'condition'=>type_registry::INTEGER_CONDITION,
	'unary'=>array_column(type_registry::INTEGER_UNARY, 'name'),
	'updates'=>array_column(type_registry::INTEGER_UPDATES, 'name'),
];
foreach ($catalog['types'] as $name => $facts) {
	$type = type_registry::resolve($name);
	if (!$type || !type_registry::is_integer_provider($type)) continue;
	foreach (['nullable', 'result'] as $family) $facts[$family] = type_registry::specialize($family, $type)?->diagnostic_name();
	$inventory['integers'][$name] = $facts;
}
foreach (binary_operator::cases() as $op) {
	foreach (['same'=>[true, true], 'left'=>[true, false], 'right'=>[false, true]] as $shape => [$left, $right]) {
		foreach ([false, true] as $compound) {
			if ($result = type_registry::integer_guarantee($op, $left, $right, $compound))
				$inventory[$compound ? 'compound' : 'binary'][$shape][$op->name] = $result;
		}
	}
}
foreach (conversion_context::cases() as $context) {
	foreach (['from'=>false, 'to'=>true] as $role => $to) {
		if ($code = type_registry::integer_conversion($context, $to)) $inventory['casts'][$context->name][$role] = $code;
	}
}
echo json_encode($inventory, JSON_THROW_ON_ERROR);
