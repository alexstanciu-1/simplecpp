<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once dirname(__DIR__, 3) . '/boot.php';
require_once dirname(__DIR__, 3) . '/host/sdk.php';
require_once dirname(__DIR__, 3) . '/host/library.php';

// Supply an installed SDK root and a fresh disposable cache directory.
[, $root, $cache] = $argv;
$selection = ['root'=>realpath($root), 'sha256'=>trim(file_get_contents("$root/current"))];
$dir = Installed_Sdk::resolve($selection);
if (!mkdir($cache)) throw new \RuntimeException('Expected a new cache');
$base = Installed_Sdk::headers($dir, $cache);
$provider = "$base/scpp/detail/physical_storage.hpp";
$original = file_get_contents($provider);
if ($original === false) throw new \RuntimeException('Missing provider');
file_put_contents($provider, "// stale\n", FILE_APPEND);
try {
	Installed_Sdk::headers($dir, $cache);
	throw new \RuntimeException('Reused damaged storage provider');
}
catch (\RuntimeException $error) {
	if ($error->getMessage() !== 'Incompatible cached SDK header') throw $error;
}
file_put_contents($provider, $original);
if (Installed_Sdk::headers($dir, $cache) !== $base) throw new \RuntimeException('Recovery drift');
echo "Provider pin, cached header rejection and recovery passed\n";
