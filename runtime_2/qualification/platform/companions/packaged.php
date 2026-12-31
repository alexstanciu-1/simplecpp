<?php

declare(strict_types=1);

use scpp\compiler\Sdk_Target;

require_once 'relocated sdk/compiler/metadata/sdk_target.php';
$root = realpath('relocated sdk/host-tools/runtime');
$service = 'sample';
$name = 'libexample.3.dylib';
$other = 'libsupport.1.dylib';
$receipt = "$root/manifest.json";
$reject = static function () use ($service, $name): void {
    try {
        Sdk_Target::packaged_libraries($service, $name);
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException('Unexpected acceptance of a broken packaged library');
};
$reject();
copy('arm64-15.dylib', "$root/$name");
copy($other, "$root/$other");
$files = [$name=>hash_file('sha256', "$root/$name"), $other=>hash_file('sha256', "$root/$other")];
$manifest = ['revision'=>1, 'files'=>$files, 'services'=>[$service=>[$name, $other]]];
file_put_contents($receipt, json_encode($manifest));
if (Sdk_Target::packaged_libraries($service, $name) !== ["$root/$name", "$root/$other", $receipt]) {
    throw new RuntimeException('Incomplete packaged library inputs');
}
file_put_contents("$root/$other", 'changed', FILE_APPEND);
$reject();
copy($other, "$root/$other");
copy($name, "$root/$name");
$manifest['files'][$name] = hash_file('sha256', "$root/$name");
file_put_contents($receipt, json_encode($manifest));
$reject();
echo "Relocated library closure and absolute install name checks passed\n";
