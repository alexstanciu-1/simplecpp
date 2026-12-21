<?php
declare(strict_types=1);
// Only SDK tooling loads this internal header. It grants no source imports.
[, $action, $root] = $argv;
$publication = "$root/current";
$publish = $action === 'publish';
if ($publish) {
    $dir = $argv[3];
    $contract = json_decode(file_get_contents($argv[5]), true, flags: JSON_THROW_ON_ERROR);
} else {
    $hash = trim(file_get_contents($publication));
    if (!preg_match('/^[a-f0-9]{64}$/D', $hash)) throw new RuntimeException('Invalid SDK generation');
    $dir = "$root/$hash";
    $contract = json_decode(file_get_contents(__DIR__ . '/provider.json'), true, flags: JSON_THROW_ON_ERROR);
}
$files = [];
foreach (['provider.a','string.hpp','boot.hpp','scpp/string.hpp','scpp/string/type.hpp'] as $name) {
    if (!is_file("$dir/$name")) throw new RuntimeException("Missing SDK file $name");
    $files[$name] = hash_file('sha256', "$dir/$name");
}
$interface = "$dir/interface.json";
$target = PHP_OS_FAMILY . '-' . php_uname('m') . '-lp64';
if ($publish) {
    $bytes = json_encode(['schema'=>1,'target'=>$target,'contract'=>$contract,'backend'=>$argv[4],'files'=>$files], JSON_THROW_ON_ERROR);
    $hash = hash('sha256', $bytes);
    file_put_contents($interface, $bytes);
    $lock = fopen("$root/publish.lock", 'c');
    if (!flock($lock, LOCK_EX)) throw new RuntimeException('SDK lock failed');
    if (!is_dir("$root/$hash") && !rename($dir,"$root/$hash")) throw new RuntimeException('SDK rename failed');
    $dir = "$root/$hash";
    $interface = "$dir/interface.json";
}
$bytes = file_get_contents($interface);
$api = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
if ($hash !== hash('sha256',$bytes) || $api['schema'] !== 1 || $api['target'] !== $target
    || $api['contract'] !== $contract || $files !== $api['files']) throw new RuntimeException('Incompatible string SDK');
if ($publish) {
    if (file_put_contents("$root/pending",$hash) !== 64 || !rename("$root/pending",$publication)) throw new RuntimeException('SDK publication failed');
}
echo "$dir\n";
