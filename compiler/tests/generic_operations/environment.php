<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = $argv[1] ?? dirname(__DIR__, 2);
require_once $compiler . '/boot.php';
require_once $compiler . '/05_backend/lowering/scalars.php';

$services = ['generic-storage'=>'descriptor', 'canonical-string'=>'text'];
$owner = new structured_unit(services: $services);
$owner->requirements->need('owner-only');
$owner->requirements->use_runtime_form();
$body = $owner->requirements->for_body();
if ($body->all() || $body->uses_runtime_form || !$body->provides('canonical-string') || $body->optional('absent', 'probe')) {
	throw new \RuntimeException('A shared body must inherit only the available services');
}
$body->need('generic-storage', 'child');
$body->need('canonical-string', 'child copy');
$body->use_json_structural();
$body->use_runtime_form();
$body->use_runtime_query();

if ($owner->requirements->all() !== ['owner-only'=>''] || $owner->requirements->uses_runtime_query) {
	throw new \RuntimeException('Gathering body requirements modified the owner');
}

// The first consumer already has its own diagnostic site and an extra optional service.
$expanded = $services + ['integer-output'=>'print'];
$first = new structured_unit(services: $expanded);
$first->requirements->need('generic-storage', 'caller');
$first->requirements->merge($body);
$first->requirements->merge($body);
if (!$first->requirements->optional('integer-output', 'caller echo') || $body->provides('integer-output')
	|| $first->requirements->all() !== ['generic-storage'=>'caller', 'canonical-string'=>'child copy', 'integer-output'=>'caller echo']) {
	throw new \RuntimeException('Replay replaced the first origin or changed the service catalog');
}
$first->requirements->validate($expanded, 'first.phs');

// A second consumer must still require the removed service, including its original diagnostic site.
$reduced = ['generic-storage'=>'descriptor'];
$second = new structured_unit(services: $reduced);
$second->requirements->merge($body);
if ($second->requirements->optional('canonical-string', 'caller copy') || $second->requirements->all() !== $body->all()) {
	throw new \RuntimeException('The first consumer or the source catalog leaked into the second unit');
}
try {
	$second->requirements->validate($reduced, 'second.phs', 'Runtime 2');
	throw new \LogicException('A missing replayed requirement was accepted');
} catch (\RuntimeException $error) {
	if ($error->getMessage() !== 'Unavailable in Runtime 2: canonical-string (child copy) in second.phs') throw $error;
}

$restored = new structured_unit(services: $services);
$restored->requirements->merge($body);
$restored->requirements->merge(new Runtime_Requirements());
$restored->requirements->validate($services, 'second.phs');
$body->need('later');
foreach ([$first, $second, $restored] as $unit) {
	$uses = $unit->requirements;
	if (!$uses->uses_json_structural || !$uses->uses_runtime_form || !$uses->uses_runtime_query || isset($uses->all()['later'])) {
		throw new \RuntimeException('Lost a feature flag or retained a mutable dependency on the body');
	}
}
echo "Shared requirements, independent services and diagnostic origins passed\n";
