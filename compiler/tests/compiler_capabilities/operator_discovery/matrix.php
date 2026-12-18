<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Module_Loader, Program_Frontend};

require_once __DIR__ . '/../../../boot.php';

// Independent PHP expression expectations. Use a fresh temporary directory on the expanded publication.
$directory = $argv[1];
file_put_contents("$directory/module.json", '{"general_api":true,"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric","json","filesystem"]}}}');
$definitions = 'struct S {public int $n;} class C {public int $n;} enum E:int {case A=1;} enum P {case A; case B(string $text);} ';
$prepare = function (string $code) use ($directory, $definitions) {
	file_put_contents("$directory/main.phs", $definitions . $code . ' return 0;');
	return (new Program_Frontend())->prepare((new Module_Loader())->load("$directory/module.json"), new entry_target(31));
};
$groups = [
	'=== == < + truth' => 'int int8 int16 int32 byte uint16 uint32 float ?int ?float',
	'=== == truth' => 'bool ?bool C shared<S>',
	'=== == < . truth' => 'string ?string',
	'=== == <' => 'E',
	'truth' => 'P S value<C> unique<S> ?S Exception ?Exception function<int()>',
	'< + .' => 'mixed dynamic',
	'' => 'uint64 text_builder string_parts_builder weak<S> vector<int> hash<int,string> callback<int> json_document json_pull_reader file_stamp',
];
$count = $accepted = 0;
foreach ($groups as $operations => $names) {
	foreach (explode(' ', $names) as $type) {
		$allowed = explode(' ', $operations);
		$function = 'function probe(' . $type . ' $a, ' . $type . ' $b):int {';
		$prepare($function . 'return 0;}');
		foreach (['===', '==', '<', '+', '.', 'truth'] as $operator) {
			$body = $operator === 'truth' ? 'if ($a) {}' : '$v=$a ' . $operator . ' $b;';
			try {
				$prepare($function . $body . 'return 0;}');
				$ok = true;
			} catch (diagnostic|diagnostic_group $error) {
				$ok = false;
			}
			if ($ok !== in_array($operator, $allowed, true)) throw new RuntimeException("Unexpected admission for $type $operator");
			$count++;
			$accepted += (int)$ok;
		}
	}
}
echo "$count checked, $accepted admitted\n";
