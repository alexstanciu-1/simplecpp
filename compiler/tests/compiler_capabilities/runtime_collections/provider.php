<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../../boot.php';

/** Mirror the SDK publisher's private grants only for the runner's isolated provider and vector control. */
function collection_fixture(string $path): compilation_session
{
	$session = (new Module_Loader())->load($path);
	$manifest = $session->entry->manifest;
	$control = $manifest === realpath('control/module.json');
	if (!$control && ($manifest !== realpath('lib/module.json') || $session->type_availability->library !== 'collections')) {
		throw new \RuntimeException('Expected the private collection fixture');
	}
	foreach ($session->entry->sources as $unit) {
		$name = basename($unit->disk_path);
		if ($name === 'vector.phs' || (!$control && $name === 'hash.phs')) $session->authorize_buffer_operations($unit);
	}
	return $session;
}
