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
    if (!$valid) throw new \UnexpectedValueException("Invalid SDK string binding: $where");
}

/** The SDK chooses support bindings. Application manifests cannot supply them. */
function private_unit(string $source, string $facts, string $mode, bool $runtime_guards = false): array
{
    check(in_array($mode, ['cpp','llvm'], true) && Generic_Policy::compact_buffers(), 'target');
    library_package::check_target($facts);
    $session = (new Module_Loader())->load("$source/module.json");
    $program = (new Program_Frontend())->prepare($session, Native_Target::load($facts));
    $units = (new Lowering_Publication($program))->finish();
    check(count($units) === 1, 'one private unit');
    $unit = reset($units);
    return emit_storage($program, $unit, $mode, $runtime_guards);
}

function emit_storage(prepared_program $program, structured_unit $unit, string $mode, bool $runtime_guards = false): array
{
    $emitter = $mode === 'cpp'
        ? new Scalar_Cpp(true, sequence_header: "#include \"storage.hpp\"\n", literal_failure: $runtime_guards ? 'scpp_boot::guard' : 'scpp_boot::raise')
        : new Scalar_Llvm(true, $runtime_guards ? 'scpp_sdk_runtime_guard' : 'scpp_cleanup_throw');
    $emitter->unit($unit);
    return [$program, $unit, $emitter, $emitter->finish()];
}

/** One private algorithm for standard integer-key append. Read the compact key prefix synchronously. */
function bind_ordinal(string $dir, string $root, string $facts, string $mode): array
{
    [, $unit, , $body] = private_unit("$root/runtime_next/src/ordinal", $facts, $mode, runtime_guards: true);
    $sig = $unit->symbols['func:next_index']->contract;
    check($sig->inputs === ['view'] && $sig->parameter_types === ['sequence'] && $sig->output === 'i64'
        && !$sig->void, 'next index');
    $name = 'fn_' . $sig->name;
    if ($mode === 'llvm') {
        $body .= "\ndefine void @scpp_next_index(ptr %out, ptr %keys) {\n  %key = call i64 @$name(ptr %keys)\n"
            . "  store i64 %key, ptr %out\n  ret void\n}\n";
        Library_Build::write("$dir/ordinal.ll", $body);
        return ['ordinal.o'=>'ordinal.ll'];
    }
    // A caller can be LLVM. The storage supplied by the ABI is only a header.
    $body .= <<<CPP

extern "C" void scpp_next_index(void* out, const void* input) {
    using namespace scpp_ir;
    buffer_owner<int64_t> keys;
    struct release_view {
        buffer_header& header;
        ~release_view() { header = {}; }
    } guard{keys};
    static_cast<buffer_header&>(keys) = *static_cast<const buffer_header*>(input);
    *static_cast<int64_t*>(out) = scpp_scalar::$name(keys);
}
CPP;
    Library_Build::write("$dir/ordinal.cpp", $body);
    return ['ordinal.o'=>'ordinal.cpp'];
}
