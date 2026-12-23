<?php
declare(strict_types=1);
namespace Scpp\Api;

require_once __DIR__ . '/../php/input.php';
require_once __DIR__ . '/../php/submodules.php';

$bytes = file_get_contents(__DIR__ . '/../../../runtime/metadata/runtime.json');
$metadata = json_decode($bytes, flags: JSON_THROW_ON_ERROR);
$plan = submodulePlan($metadata);
$abi = $plan['value_abi']['string'];
requireThat($abi['owner'] === $metadata->string->provider && $abi['symbol'] === 'scpp::string'
    && $abi['header'] === providerHeader($plan, $abi['owner']) && $abi['size'] === 24
    && $abi['alignment'] === 8 && $abi['words'] === 3 && $abi['inline_capacity'] === 22
    && $abi['drop'] === 'scpp_string_drop', 'Published string ABI changed');

foreach (['missing', 'duplicate', 'identity', 'owner', 'profile', 'size', 'alignment', 'capacity', 'lifetime', 'empty', 'drop'] as $case) {
    $bad = json_decode($bytes, flags: JSON_THROW_ON_ERROR);
    $node = $bad->submodules->{$abi['owner']};
    $storage = $node->value_abi;
    switch ($case) {
        case 'missing': unset($node->value_abi); break;
        case 'duplicate': $bad->submodules->{'str.library'}->value_abi = $storage; break;
        case 'identity': $storage->identity = 'bool_t'; break;
        case 'owner': $bad->string->provider = 'str.library'; break;
        case 'profile': $storage->profile = 'unknown'; break;
        case 'size': $storage->size = 32; break;
        case 'alignment': $storage->alignment = 4; break;
        case 'capacity': $storage->inline_capacity = 23; break;
        case 'lifetime': $storage->lifecycle = 'trivial'; break;
        case 'empty': $storage->empty_state = 'null'; break;
        case 'drop': $bad->string->lifetime->llvm_drop_binding = 'drop()'; break;
    }
    try {
        submodulePlan($bad);
        throw new \LogicException("Accepted invalid string contract: $case");
    } catch (\RuntimeException $expected) {
    }
}
// A partial catalog can retain dormant providers without publishing their value ABI.
$partial = json_decode($bytes, flags: JSON_THROW_ON_ERROR);
unset($partial->string);
$partial->type_exports = array_values(array_filter($partial->type_exports, fn($row) => $row->identity !== 'string'));
foreach ($partial->submodules as $id => $row) {
    if (in_array('string', $row->requires_exports ?? [], true)) unset($partial->submodules->$id);
}
requireThat(!isset(submodulePlan($partial)['value_abi']['string']), 'Dormant provider granted storage');
// A header relocation changes compilation inputs without changing the binary contract.
$provider = $metadata->submodules->{$abi['owner']};
$provider->header = 'scpp/alternate/text.hpp';
$moved = submodulePlan($metadata)['value_abi']['string'];
requireThat($moved['header'] === $provider->header && $moved['fingerprint'] === $abi['fingerprint'], 'Header relocation changed ABI');
// Synthetic physical change only. Never publish this layout into the production SDK.
$provider->value_abi->size = 32;
$provider->value_abi->inline_capacity = 30;
$wide = submodulePlan($metadata)['value_abi']['string'];
requireThat($wide['words'] === 4 && $wide['fingerprint'] !== $abi['fingerprint'], 'Layout change lost');
echo "Canonical string provider validation passed\n";
