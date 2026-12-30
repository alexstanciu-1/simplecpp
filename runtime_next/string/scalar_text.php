<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/sdk_plan.php';
require_once dirname(__DIR__, 2) . '/compiler/host/sdk_text.php';

/** Bind the reviewed scalar algorithms to the SDK's string object. Result payloads
 * use this same storage, with no production runtime object participating in the link.
 * @return array<string,string>
 */
function publish_scalar_text(string $dir, string $root): array
{
    [$plan] = sdk_runtime_plan($root);
    $plan = sdk_native_text($plan);
    $groups = [];
    [$header, $body] = \Scpp\Api\renderStringOperations($plan, $groups);
    $facade = "#define SCPP_SDK_SCALAR_TEXT 1\n" . file_get_contents("$dir/scpp/string.hpp");
    Library_Build::write("$dir/scpp/string.hpp", $facade
        . "#include <scpp/str/find.hpp>\n#include <scpp/str/starts_with.hpp>\n" . $header);
    $access = \Scpp\Api\template('strings/string_own', ['n'=>'string', 'count'=>'int64'])
        . \Scpp\Api\template('strings/string_classic_storage', ['n'=>'string']);
    $body .= \Scpp\Api\template('strings/php_decimal_int64');
    $files = ['src/runtime.cpp'=>''];
    // The byte slice already has an SDK definition. The 64-bit hash belongs
    // to the separately enabled numeric module.
    foreach (['text_helpers', 'text_builders'] as $family) {
        $plan[$family] = array_filter($plan[$family],
            static fn(array $binding): bool => in_array($binding['header'], Sdk_Text::HEADERS, true));
    }
    \Scpp\Api\renderStringAdapters($plan, $files);
    \Scpp\Api\renderTextHelpers($plan, $files);
    // The exported implementation and installed C++ consumers share the very
    // same aggregate. Its implicit special members use ordinary buffer owners.
    require_once "$root/compiler/05_backend/emit_cpp/unit.php";
    $files['public/scpp/detail/builder_storage.hpp'] = "#pragma once\n#include <scpp/string.hpp>\n#include <scpp/detail/buffer_boot.hpp>\n"
        . file_get_contents("$root/compiler/05_backend/native/compact_buffer.hpp");
    foreach ($plan['text_builders'] as $name => $builder) {
        $members = '';
        foreach (library_value::from($name)->fields() as $field => $slot) {
            $type = $slot === 'i64' ? 'int64_t' : Scalar_Cpp::owner_type($slot);
            $members .= "    $type f_$field{};\n";
        }
        $files['public/' . $builder['header']] = "#pragma once\n#include <scpp/detail/builder_storage.hpp>\n"
            . "\nnamespace scpp {\nstruct $name {\n$members};\n}\n" . lowered_layout::storage_checks($name);
    }
    \Scpp\Api\renderStringable($plan, $files);
    foreach (Sdk_Text::HEADERS as $name) {
        if (!is_dir(dirname("$dir/$name"))) mkdir(dirname("$dir/$name"), 0777, true);
        $content = $files["public/$name"] ?? file_get_contents("$root/runtime/generated/public/$name");
        Library_Build::write("$dir/$name", $content);
    }
    // The SDK already defines integer narrowing. The dispatch table also calls the checked floating family.
    if (sdk_boxed($plan) && isset($plan['checked_conversions'])) {
        $plan['checked_conversions']['functions'] = array_filter($plan['checked_conversions']['functions'],
            static fn(array $op): bool => $op['implementation'] === 'floating_integer_cast');
        \Scpp\Api\renderCheckedConversions($plan, $groups, $body);
    }
    $source = <<<CPP
#include "boot.hpp"
#include <scpp/string.hpp>
#include <scpp/carriers.hpp>
#include <scpp/carriers/result_or_false_int64.hpp>
#include <scpp/value_error.hpp>
#include <sequence/sequence_semantics.hpp>
#include <sequence/carrier_semantics.hpp>
#include <sequence/utf8_codepoints.hpp>
#include <numeric/scalar_semantics.hpp>
#include <charconv>
#include <algorithm>
namespace scpp {
namespace detail {
struct string_access {
    static std::string_view read(const string& value) noexcept {
        return {value.data(), static_cast<size_t>(value.size())};
    }
    $access
};
}
$body
}
extern "C" {
#include "$root/compiler/05_backend/emit_llvm/native/result_or_false_string.inc"
}

CPP;
    Library_Build::write("$dir/scalar_text.cpp", $source . $files['src/runtime.cpp']);
    return ['scalar_text.o'=>'scalar_text.cpp'];
}

/** Build the ordinary structural writer with only the installed leaves.
 * @return array<string,string>
 */
function publish_diagnostic_output(string $dir, string $root): array
{
    [$plan] = sdk_runtime_plan($root);
    $files = [];
    \Scpp\Api\renderStructuralEncoder($plan, $files, boxedLeaves: sdk_boxed($plan));
    if (!$files) return [];
    foreach ($files as $name => $body) {
        $path = str_starts_with($name, 'public/') ? substr($name, 7) : basename($name);
        Library_Build::write("$dir/$path", $body);
    }
    return ['var_dump.o'=>"$root/runtime/src/output/var_dump.cpp"];
}
