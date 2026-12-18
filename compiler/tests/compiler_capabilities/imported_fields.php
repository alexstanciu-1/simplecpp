<?php

declare(strict_types=1);

use scpp\compiler\type_registry;

require_once __DIR__ . '/../../boot.php';

/** Generate a single on-demand runtime driver outside the checkout for the active provider publication. */
if ($argc !== 2 || !mkdir($argv[1])) throw new RuntimeException('Supply a new output directory');
$modules = [];
$cases = [];
$calls = [];
foreach (array_keys(type_registry::MODULE_VALUE_HEADERS) as $type) {
	$module = type_registry::required_module($type);
	if ($module !== null) $modules[substr($module, strlen('runtime-'))] = true;
	foreach (['struct', 'class', 'value'] as $shape) {
		$id = count($cases);
		$kind = $shape === 'struct' ? 'struct' : 'class';
		$holder = "Holder$id";
		$receiver = $shape === 'value' ? "value<$holder>" : $holder;
		$initial = $shape === 'value' ? "value<Initial$id>" : "Initial$id";
		$cases[] = <<<PHS
$kind $holder { public $type \$item; }
$kind Initial$id {
    public $type \$item;
    public function __construct($type \$input, bool \$fail) {
        \$this->item = \$input;
        if (\$fail) { throw new Exception("rollback"); }
    }
}
function read$id($receiver \$source):$type { return \$source->item; }
function replace$id($receiver \$target, $type \$copy, $type \$transfer):void {
    \$target->item = \$copy;
    \$target->item = move(\$transfer);
}
function exercise$id():bool {
    \$source $receiver = new $holder();
    \$input = read$id(\$source);
    \$other $receiver = new $holder();
    replace$id(\$other, \$input, \$input);
    \$source = \$other;
    \$initialized $initial = new Initial$id(\$input, false);
    try {
        \$rollback $initial = new Initial$id(\$input, true);
    } catch (Exception \$expected) { return true; }
    return false;
}
PHS;
		$calls[] = "if (!exercise$id()) { echo \"$shape $type\"; return 1; }";
		if ($shape !== 'struct' || !type_registry::NATIVE_STORAGE[$type]['inert_default']) continue;
		$cases[] = <<<PHS
function produce$id($holder \$v, bool \$fail):result<$holder> {
    if (\$fail) {return new Exception("failure");}
    return \$v;
}
function forward$id($holder \$v):result<$holder> {return produce$id(\$v,false);}
function observe$id():bool {
    \$source $holder;
    \$slot ?$holder = null;
    \$slot = \$source;
    \$other = \$slot;
    unset(\$slot);
    if (isset(\$slot) || !isset(\$other)) {return false;}
    \$slot = move(\$other);
    \$slot = null;
    \$r = forward$id(\$source);
    if (!(take(\$a) = \$r)) {return false;}
    if (!(take(\$b) = \$r)) {return false;}
    if (take(\$a) = produce$id(\$b,true)) {return false;}
    \$slot = \$a;
    return isset(\$slot);
}
PHS;
		$calls[] = "if (!observe$id()) { echo \"carrier $type\"; return 2; }";
	}
}
if (!$cases) throw new RuntimeException('No native values published');
$manifest = ['entry' => 'main.phs', 'general_api' => true, 'dependencies' => ['runtime' => ['modules' => array_keys($modules)]]];
file_put_contents($argv[1] . '/module.json', json_encode($manifest, JSON_THROW_ON_ERROR));
file_put_contents($argv[1] . '/main.phs', implode("\n", [...$cases, ...$calls, 'echo "done"; return 0;']));
