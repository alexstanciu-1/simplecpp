<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/sdk_plan.php';

/** One physical inventory for native declarations and fixed service publication.
 * @return array<string,array>
 */
function sdk_value_carriers(array $plan, bool $boxed): array
{
    $active = [];
    foreach ($plan['carriers'] as $row) {
        $kind = \Scpp\Api\carrierPayload($plan, $row['payload'])['kind'];
        if ($kind === 'scalar' || $kind === 'string' || ($kind === 'boxed' && $boxed)) $active[$row['name']] = $row;
    }
    return $active;
}

/** Keep the configured source families and error identities. Applications supply
 * their own aggregate layout for collection payloads. Boxes have no optional module dependency.
 * @return array<string,string>
 */
function publish_value_carriers(string $dir, string $root): array
{
    [$plan] = sdk_runtime_plan($root);
    $active = sdk_value_carriers($plan, sdk_boxed($plan));
    foreach ($active as $name => $row) {
        if (isset($row['error_identity_peers'])) {
            $active[$name]['error_identity_peers'] = array_intersect($row['error_identity_peers'], array_keys($active));
        }
    }
    $plan['carriers'] = array_values($active);
    $groups = [];
    [$header, $body] = \Scpp\Api\renderCarriers($plan, $groups, literalFailure: 'scpp_boot::guard');
    $includes = "#pragma once\n#include <scpp/core/scalars.hpp>\n#include <scpp/numeric/scalars.hpp>\n#include <scpp/string.hpp>\n";
    if (sdk_boxed($plan)) $includes .= "#include <scpp/boxed.hpp>\n";
    foreach ($groups as $group) {
        $path = \Scpp\Api\providerHeader($plan['submodules'], $group['provider']);
        if (!is_dir(dirname("$dir/$path"))) mkdir(dirname("$dir/$path"), 0777, true);
        Library_Build::write("$dir/$path", file_get_contents("$root/runtime/generated/public/$path"));
        $includes .= "#include <$path>\n";
    }
    Library_Build::write("$dir/scpp/carriers.hpp", $includes . $header);
    $source = <<<CPP
#include "boot.hpp"
#include <scpp/carriers.hpp>
#include <sequence/carrier_semantics.hpp>
namespace scpp {
$body
}
#include "$root/compiler/05_backend/emit_llvm/native/nullable_string.inc"
extern "C" {
#include "$root/compiler/05_backend/emit_llvm/native/scalar_results.inc"
}
CPP;
    if (sdk_boxed($plan)) $source .= "\n#include \"$root/compiler/05_backend/emit_llvm/native/boxed_results.inc\"\n";
    else $source .= "\n#include \"$root/compiler/05_backend/emit_llvm/native/carrier_checked.inc\"\n";
    Library_Build::write("$dir/value_carriers.cpp", $source);
    return ['value_carriers.o'=>'value_carriers.cpp'];
}
