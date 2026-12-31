<?php

declare(strict_types=1);

use scpp\compiler\Llvm_Macho;

require_once $argv[1] . '/compiler/host/llvm_macho.php';
$name = 'libexample.3.dylib';
if (!Llvm_Macho::binary('arm64.o', true) || !Llvm_Macho::library('arm64-15.dylib', $name)
    || Llvm_Macho::library('arm64-15.dylib', 'libexample.2.dylib')
    || Llvm_Macho::binary('arm64-15.dylib', false)) {
    throw new RuntimeException('Unexpected Mach-O type or install name');
}
foreach (['arm64.o', 'arm64-16.dylib', 'x86_64-15.dylib', 'short.dylib'] as $path) {
    if (Llvm_Macho::library($path, $name)) throw new RuntimeException("Unexpected companion $path");
}
echo "Mach-O link input checks passed\n";
