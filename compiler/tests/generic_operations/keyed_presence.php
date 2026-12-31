<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once ($argv[1] ?? dirname(__DIR__, 3)) . '/compiler/boot.php';
Generic_Policy::select_projected_locals(isset($argv[1]));
$publication = new Symbol_Publication();
$source = new source_file('keyed.phs', 'function provider<T>(T $x):T { return $x; } return 8;', flavor::php);
$file = (new Source_Frontend())->collect($source, $publication);
$files = ['entry'=>$file];
$symbols = $publication->publish($files);
Program_Preparation::prepare('entry', $files, new entry_target(31), $symbols);
$family = $symbols->entry('func:provider');
$fn = $family->declaration();
$binders = record_projection::body_binders($fn);
$projection = new record_projection();
if (!$projection->require_presence($binders[0], $binders)) throw new \RuntimeException('Missing presence projection');
$header = $projection->interface_data();
$old = (new record_projection())->interface_data() + ['present_values'=>[0=>true]];
foreach ([$header, $old] as $data) {
	$loaded = record_projection::installed($data);
	if ($loaded->interface_data() !== $data) throw new \RuntimeException('Map presence changed on installation');
	foreach ([type_int64::instance(), type_nullable_int64::instance(), type_nullable_bool_t::instance(), type_nullable_string::instance()] as $type) {
		$binding = generic_call_binding::bind($family, $fn, [$type]);
		$expected = $type === type_int64::instance() || ($data === $header && (isset($argv[1]) || $type !== type_nullable_string::instance()));
		if (!$binding || $loaded->supplies($binding, []) !== $expected) throw new \RuntimeException("Invalid map presence provider for $type->name");
	}
}
