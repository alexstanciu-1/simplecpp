<?php

declare(strict_types=1);

use scpp\compiler\{Element_Provider, Generic_Capabilities, type_registry};

require_once __DIR__ . '/../../../boot.php';

$modules = [];
$cases = [];
foreach (type_registry::MODULE_VALUE_HEADERS + type_registry::BUILDER_HEADERS as $name => $_) {
	$type = type_registry::resolve($name);
	if (!$type->supports_all(Generic_Capabilities::ELEMENT) || !Element_Provider::range($type))
		throw new RuntimeException("Incomplete native provider $name");
	$module = type_registry::required_module($name);
	if ($module !== null) $modules[substr($module, strlen('runtime-'))] = true;
	$id = count($cases);
	$cases[] = <<<PHS
struct Input$id { public $name \$item; }
function exercise$id():void {
    \$source Input$id;
    \$slots buffer<$name,2,64>;
    \$slots->construct_next(\$source->item);
    \$slots->grow_to(6);
    \$saved=\$slots->read_initialized(0);
    \$slots->construct_next(\$saved);
    \$slots->replace_initialized(0,\$saved);
    \$slots->erase(0);
    \$slots->compact(0);
    \$slots->reset();
    \$rows buffer<Input$id,2>;
    \$rows->construct_next(\$source);
    \$rows->grow_to(8);
    \$rows->replace_initialized(0,\$source);
    \$restored=\$rows->read_initialized(0);
    \$rows->reset();
}
exercise$id();
PHS;
}
if (!$cases || !mkdir($argv[1])) throw new RuntimeException('Expected native profiles and a fresh output directory');
$manifest = ['entry'=>'main.phs', 'general_api'=>true, 'dependencies'=>['runtime'=>['modules'=>array_keys($modules)]]];
file_put_contents($argv[1] . '/module.json', json_encode($manifest, JSON_THROW_ON_ERROR));
file_put_contents($argv[1] . '/main.phs', implode("\n", $cases) . "\nreturn 0;\n");
echo count($cases), " native element profiles\n";
