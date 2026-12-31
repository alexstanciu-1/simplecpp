<?php

declare(strict_types=1);

use scpp\compiler\Host_Path;

require_once __DIR__ . '/target_install.php';
require_once __DIR__ . '/android.php';

/** Windows locks a regular file. Only the targets directory needs write access. */
function target_lock(int $mode)
{
	$file = dirname(__DIR__) . '/targets/.lock';
	$handle = Host_Path::is_canonical($file) && is_file($file) ? @fopen($file, $mode === LOCK_SH ? 'rb' : 'r+b') : false;
	if (!$handle || !flock($handle, $mode)) throw new RuntimeException('Cannot lock the packaged target directory');
	return $handle;
}

function installed_android(array $args, array $host): ?array
{
	$split = array_search('--', $args, true);
	$flags = array_slice($args, 0, $split === false ? null : $split);
	$selections = array_values(array_filter($flags, static fn(string $arg): bool => str_starts_with($arg, '--target=')));
	$selected = count($selections) === 1 ? substr($selections[0], 9) : '';
	if ($args !== ['targets'] && !str_starts_with($selected, 'android-')) return null;
	$lock = target_lock(LOCK_SH);
	$base = android_base(dirname(__DIR__) . '/targets');
	$id = target_selection($base)['active'];
	$row = $id === null ? null : android_record("$base/$id", $host, $id);
	if ($args === ['targets']) return $row;
	if (!isset($row['targets'][$selected])) throw new RuntimeException('Expected an installed Android SDK target');
	if (count($args) !== 2 || !in_array('doctor', $args, true)) {
		throw new RuntimeException('Embedded Android targets use manage-target android export and an external NDK');
	}
	android_doctor("$base/$id", $row, $selected);
	exit(0);
}
