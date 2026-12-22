<?php
declare(strict_types=1);
namespace scpp\compiler;

// Private SDK publisher. Use the same prepared definitions and layout contracts as ordinary calls.
$root = dirname(__DIR__, 2);
require_once "$root/compiler/boot.php";
require_once "$root/compiler/05_backend/lowering/scalars.php";
require_once "$root/compiler/05_backend/emit_cpp/unit.php";
require_once "$root/compiler/05_backend/emit_llvm/unit.php";
require_once "$root/compiler/06_native/target.php";

function check(bool $valid, string $where): void
{
    if (!$valid) throw new \RuntimeException("Invalid SDK string binding: $where");
}

/** The SDK chooses support bindings. Application manifests cannot supply them. */
function private_unit(string $source, string $facts, string $mode): array
{
    check(in_array($mode, ['cpp','llvm'], true) && Generic_Policy::compact_buffers(), 'target');
    library_package::check_target($facts);
    $session = (new Module_Loader())->load("$source/module.json");
    $program = (new Program_Frontend())->prepare($session, Native_Target::load($facts));
    $units = (new Lowering_Publication($program))->finish();
    check(count($units) === 1, 'one private unit');
    $unit = reset($units);
    return emit_storage($program, $unit, $mode);
}

function emit_storage(prepared_program $program, structured_unit $unit, string $mode): array
{
    $emitter = $mode === 'cpp'
        ? new Scalar_Cpp(true, sequence_header: "#include \"storage.hpp\"\n", literal_failure: 'scpp_boot::raise')
        : new Scalar_Llvm(true);
    $emitter->unit($unit);
    return [$program, $unit, $emitter, $emitter->finish()];
}
