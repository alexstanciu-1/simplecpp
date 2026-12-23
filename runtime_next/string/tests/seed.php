<?php
declare(strict_types=1);
namespace scpp\compiler;
require_once __DIR__ . '/../private_unit.php';
[, $mode, $dir] = $argv;
[, , , $body] = private_unit(__DIR__, "$root/build/clang/native-layout/facts.json", $mode);
file_put_contents("$dir/ops." . ($mode === 'cpp' ? 'cpp' : 'll'), $body);
[, , , $storage] = private_unit(__DIR__ . '/../src', "$root/build/clang/native-layout/facts.json", $mode);
file_put_contents("$dir/storage." . ($mode === 'cpp' ? 'cpp' : 'll'), $storage);
