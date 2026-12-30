<?php

declare(strict_types=1);
namespace scpp\compiler;

[$script, $target, $work, $clang, $ar] = $argv;
$compiler = "$work/compiler";
require_once "$compiler/boot.php";
require_once "$compiler/host/native_build.php";
require_once "$compiler/host/library.php";
require_once "$compiler/05_backend/lowering/scalars.php";
require_once "$compiler/05_backend/emit_llvm_2/renderer.php";
require_once "$compiler/06_native/target.php";

set_exception_handler(static function (\Throwable $error): never {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
});

Llvm2_Target::select_embedded($target);
$facts_file = "$compiler/generated/target.json";
$facts = Llvm2_Target::facts($facts_file);
$triple = $facts['triple'];
$layout = $facts['layout'];
$format = $target === 'linux-x86_64' ? 'elf' : Embedded_Target::binding($target)['format'];

$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O2'], 'runtime_sources'=>['collections']]);
$inputs = "$work/source";
$module = 'runtime-embedded-smoke';
Library_Build::write("$inputs/module.json", json_encode([
    'name'=>$module, 'kind'=>'library', 'sources'=>['observation.phs', 'smoke.phs'],
], JSON_THROW_ON_ERROR));

/** Keep the bridge bound to the exact ordinary Runtime 2 value and failure convention. */
function embedded_observation_adapter(string $symbol): string
{
    return <<<IR

define hidden i64 @scpp_embedded_authored_observe(i64 %ready) {
entry:
  %outcome = call { i64, i64 } @$symbol(i64 %ready)
  %status = extractvalue { i64, i64 } %outcome, 1
  %value = extractvalue { i64, i64 } %outcome, 0
  %ok = icmp eq i64 %status, 0
  br i1 %ok, label %success, label %failed
success:
  ret i64 %value
failed:
  %tag = and i64 %status, 3
  %kind = sub i64 %tag, 1
  %has_owner = icmp ult i64 %kind, 2
  %bits = and i64 %status, -4
  %owner = inttoptr i64 %bits to ptr
  %release = select i1 %has_owner, ptr %owner, ptr null
  call void @release(ptr %release)
  ret i64 -1
}

IR;
}

/** Execute one tool and report its diagnostics with the failed step. */
function embedded_tool(array $arguments, string $work): string
{
    $result = Native_Build::execute($arguments, $work);
    if ($result->exit_code !== 0) {
        throw new \RuntimeException("Embedded tool failed: {$arguments[0]}\n{$result->stdout}\n{$result->stderr}");
    }
    return $result->stdout;
}

/** Validate the type of every input before publishing the archive. */
function embedded_check_object(string $path, string $format, string $target, string $triple): void
{
    $header = file_get_contents($path, length: 32);
    if (!is_string($header) || strlen($header) !== 32) throw new \RuntimeException('Incomplete embedded object');
    $machine = match (strstr($triple, '-', true)) {
        'x86_64' => 62,
        'aarch64', 'arm64' => 183,
        default => throw new \RuntimeException('Unsupported embedded machine'),
    };
    if ($format === 'coff') {
        if ($machine !== 62 || substr($header, 0, 2) !== "\x64\x86" || substr($header, 16, 2) !== "\x00\x00") {
            throw new \RuntimeException("Wrong COFF object for $target");
        }
        return;
    }
    $valid = $format === 'elf'
        ? substr($header, 0, 7) === "\x7fELF\x02\x01\x01" && substr($header, 16, 4) === pack('vv', 1, $machine)
        : $machine === 183 && substr($header, 0, 8) === "\xcf\xfa\xed\xfe\x0c\x00\x00\x01" && substr($header, 12, 4) === "\x01\x00\x00\x00";
    if (!$valid) throw new \RuntimeException("Wrong object format or architecture for $target");
}

$header = "target datalayout = \"$layout\"\ntarget triple = \"$triple\"\n";
Library_Build::write("$work/probe.c", '/* target layout */');
$probe = embedded_tool([$clang, "--target=$triple", '-x', 'c', '-S', '-emit-llvm', '-o', '-', 'probe.c'], $work);
// Windows NDK Clang may write the target header in text mode.
if (!str_contains(str_replace("\r\n", "\n", $probe), $header)) {
    preg_match_all('/^target (?:datalayout|triple) = .+$/m', $probe, $clang_facts);
    $reported = implode("\n", $clang_facts[0]);
    throw new \RuntimeException("Clang does not support the selected embedded target facts.\nExpected:\n$header"
        . "Reported:\n$reported");
}

$config->with_storage(static function () use ($config, $facts_file, $work, $inputs, $module): void {
    $libraries = new Library_Build($config, $facts_file, "$work/dependencies", true);
    $session = $libraries->session($inputs, $work);
    $session->authorize_native_operations(native_abi_package::scalar_services("$inputs/observation.json", "$inputs/observation.h"));
    $program = (new Program_Frontend())->prepare($session, Native_Target::load($facts_file));
    $units = (new Lowering_Publication($program))->finish();
    $symbol = 'fn_' . library_function::identity($module, 'observe_embedded_smoke', true);
    $checked = "define { i64, i64 } @$symbol(i64 %p0)";
    $found = false;
    $index = 0;
    foreach ($units as $path => $unit) {
        $ir = (new Llvm2_Renderer(archive: true))->render($unit, $path);
        $unit->requirements->validate($session->services, $path);
        if (str_contains($ir, $checked)) {
            if ($found || !str_contains($ir, 'define internal void @release(ptr ')) {
                throw new \RuntimeException('Unexpected embedded failure retirement ABI');
            }
            $found = true;
            $ir .= embedded_observation_adapter($symbol);
        }
        Library_Build::write("$work/observation-$index.ll", $ir);
        $index++;
    }
    if (!$found) throw new \RuntimeException('Unexpected authored embedded observation ABI');
    Library_Build::write("$work/text.ll", Llvm2_Target::text()['ir']);
});

$codegen = $format === 'coff' ? ['-march=x86-64-v2'] : ['-fPIC'];
$objects = [];
foreach (glob("$work/*.ll") as $ir_file) {
    $ir = file_get_contents($ir_file);
    if (!str_contains($ir, $header)) throw new \RuntimeException('Incompatible embedded LLVM input target');
    $object = basename($ir_file, '.ll') . '.o';
    embedded_tool([$clang, "--target=$triple", ...$codegen, '-O2', '-Werror=override-module', '-c', $ir_file, '-o', $object], $work);
    embedded_check_object("$work/$object", $format, $target, $triple);
    $objects[] = $object;
}
$host = 'embedded_smoke.o';
embedded_tool([$clang, "--target=$triple", '-ffreestanding', '-std=c17', '-Wall', '-Wextra', '-Werror', ...$codegen,
    '-O2', '-c', "$inputs/embedded_smoke.c", '-o', $host], $work);
embedded_check_object("$work/$host", $format, $target, $triple);
$objects[] = $host;
$archive = 'libscpp_embedded_smoke_v1.a';
embedded_tool([$ar, 'rcs', "bundle/$archive", ...$objects], $work);

copy("$inputs/embedded_smoke.h", "$work/bundle/embedded_smoke.h");
Library_Build::write("$work/bundle/manifest.json", json_encode([
    'target'=>$target, 'triple'=>$triple, 'object_format'=>$format, 'abi'=>Llvm2_Target::abi(),
    'archive'=>$archive, 'sha256'=>hash_file('sha256', "$work/bundle/$archive"),
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
