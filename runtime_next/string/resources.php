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
    foreach ($catalog['ops'] as $native => $operation) {
        foreach ([...$operation['params'], $operation['result']] as $type) {
            if (isset($plan['resource_modules'][$alias]['types'][$type]) && !isset($catalog['types'][$type])) {
                throw new \RuntimeException("Incomplete SDK resource selection for $alias/$type");
            }
        }
        foreach ($operation['surfaces'] as $surface) {
            if ($operation['dispatch'] === null) {
                $keys[] = $surface;
                continue;
            }
            $arity = count($operation['params']);
            $group = runtime_functions::resolve($surface);
            $symbol = '::scpp::' . \Scpp\Api\resourceNamespace($alias) . '::' . $native;
            foreach ($group->by_arity[$arity] ?? [] as $variant) {
                if ($variant->symbol !== $symbol) continue;
                $selector = $variant->parameters[$group->argument_index]->name;
                $keys[] = "overload:$arity:$selector:$surface";
                continue 2;
            }
            throw new \RuntimeException("Missing SDK overload for $alias/$native");
        }
    }
    $plan['resource_modules'] = [$alias=>$catalog];
    $files = [];
    // Embedded lists stay private to the module. Only the checked compact copy crosses into user code.
    $projections = '';
    foreach (array_keys($selected) as $name) {
        foreach ($plan['resource_types'][$name]['fields'] ?? [] as $field => $storage) {
            if ($storage !== 'vector_string') continue;
            $key = "field:$name:$field";
            $keys[] = $key;
            $symbol = Sdk_Modules::profile($alias, ["type:$name", $key])[$key]['symbol'];
            $projections .= lowered_layout::storage_checks($name) . <<<CPP
extern "C" void $symbol(void* output, const void* input) {
    const auto& values = static_cast<const scpp::$name*>(input)->$field;
    scpp::sdk_detail::string_rows rows;
    rows.reserve(values.size());
    for (const auto& value : values) rows.append(value);
    rows.replace(output);
}

CPP;
        }
    }
    \Scpp\Api\renderResourceModules($plan, $files, literalFailure: 'scpp_boot::guard',
        fieldStorage: ['vector_string'=>['std::vector<string>', 'vector']], compactLists: true);
    if ($projections !== '') {
        $files["private/{$alias}_values.hpp"] .= "#include \"string_list.hpp\"\n" . $projections;
    }
    return [$files, $keys];
}
