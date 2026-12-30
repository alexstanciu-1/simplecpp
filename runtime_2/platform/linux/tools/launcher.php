<?php

declare(strict_types=1);

use scpp\compiler\Developer_Command;
use scpp\compiler\Sdk_Target;

require_once __DIR__ . '/host.php';

array_shift($argv);
$root = dirname(__DIR__);
verify_identity($root, $manifest['native']);
if ($argv[0] === 'scpp-selector') {
    verify_identity($root, ['scpp-selector.php' => $manifest['entry_points']['scpp-selector.php']]);
    require "$root/scpp-selector.php";
}
$args = array_slice($argv, 1);
$split = array_search('--', $args, true);
$option = null;
$arm = in_array('--target=linux-arm64', array_slice($args, 0, $split === false ? null : $split), true);
if ($manifest['machine'] === 'x86_64' && $manifest['profile'] === 'core' && ($arm || $args === ['targets'])) {
    require_once __DIR__ . '/targets.php';
    try {
        $lock = target_lock(LOCK_SH);
        $base = "$root/targets";
        $id = target_selection($base)['active'];
        if ($id !== null) {
            $option = target_record("$base/$id", $manifest, $id);
            if ($arm) $root = "$base/$id";
        }
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage() . "\n");
        exit(1);
    }
}
require_once "$root/compiler/host/developer.php";
if ($arm && $option !== null) Sdk_Target::select_sysroot("$root/sysroot");
$status = Developer_Command::run($args, runtime_2: true, host_tools: __DIR__ . '/bin');
if ($status === 0 && $args === ['targets'] && $option !== null) echo "linux-arm64 ", $option['triple'], "\n";
exit($status);
