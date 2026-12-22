<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/sdk_plan.php';

/** Render only the selected module values and operations. Keep carrier declarations
 * with their payload. Never pull an unrelated collection specialization into a provider.
 * @param list<string> $types @param list<string> $operations
 * @return array{array<string,string>,list<string>}
 */
function sdk_resource_files(array $plan, string $alias, array $types, array $operations): array
{
    $catalog = $plan['resource_modules'][$alias];
    $keys = [];
    $selected = [];
    foreach ($types as $name) {
        if (!isset($catalog['types'][$name], $plan['resource_types'][$name])) {
            throw new \RuntimeException("Missing SDK resource $alias/$name");
        }
        $keys[] = 'type:' . $name;
        $selected[$name] = true;
    }
    foreach ($catalog['types'] as $name => $_) {
        $payload = $plan['resource_carriers'][$name]['payload'] ?? $name;
        if (!isset($selected[$payload])) unset($catalog['types'][$name]);
    }
    $catalog['hashes'] = [];
    $catalog['ops'] = array_intersect_key($catalog['ops'], array_flip($operations));
    if (count($catalog['ops']) !== count($operations)) throw new \RuntimeException("Missing SDK operation for $alias");
    foreach ($catalog['ops'] as $operation) {
        foreach ([...$operation['params'], $operation['result']] as $type) {
            if (isset($plan['resource_modules'][$alias]['types'][$type]) && !isset($catalog['types'][$type])) {
                throw new \RuntimeException("Incomplete SDK resource selection for $alias/$type");
            }
        }
        array_push($keys, ...$operation['surfaces']);
    }
    $plan['resource_modules'] = [$alias=>$catalog];
    $files = [];
    \Scpp\Api\renderResourceModules($plan, $files, literalFailure: 'scpp_boot::raise');
    return [$files, $keys];
}
