<?php
declare(strict_types=1);
namespace Scpp\Api;

/**
 * Contracts of the implemented declaration groups, adjacent to their assembly owner.
 * These describe template requirements and exported binding roles, not C++ ABI signatures.
 * Provider placement remains metadata-owned; scalar membership comes from canonical metadata.
 */
function declarationGroups(mixed $metadata): array {
    $core = array_values(array_intersect(names(at($metadata, 'core_integers')), array_keys(object(at($metadata, 'types')))));
    fields(at($metadata, 'scalar_providers'), ['core', 'numeric']);
    $contracts = [
        'string' => ['requires' => ['bool_t'], 'types' => ['string'], 'bindings' => []],
        'output' => ['requires' => [], 'types' => [], 'bindings' => [
            ['operand' => 'int64', 'strategy' => 'integer'], ['operand' => 'string', 'strategy' => 'bytes'],
            ['operand' => 'string', 'strategy' => 'string']]],
    ];
    $groups = [
        'scalar_core' => ['requires' => [],
            'types' => array_merge($core, array_keys(object(at($metadata, 'values'))), [textValue(at($metadata->floating, 'type'))]),
            'bindings' => [], 'provider' => textValue(at($metadata->scalar_providers, 'core'))],
        'scalar_numeric' => ['requires' => [],
            'types' => array_values(array_diff(array_keys(object(at($metadata, 'types'))), $core)),
            'bindings' => [], 'provider' => textValue(at($metadata->scalar_providers, 'numeric'))],
    ];
    foreach (object($metadata->boxed->providers ?? (object)[]) as $family => $provider) {
        requireThat(in_array($family, ['mixed', 'dynamic'], true), 'Unknown boxed provider family');
        $groups[$family] = ['requires' => [], 'types' => [], 'bindings' => [], 'provider' => textValue($provider)];
    }
    if (isset($metadata->carriers)) {
        $groups['carriers'] = ['requires' => [], 'types' => [], 'bindings' => [], 'provider' => textValue(at($metadata->carriers, 'provider'))];
    }
    if (isset($metadata->hash)) {
        $groups['hashes'] = ['requires' => [], 'types' => [], 'bindings' => [], 'provider' => textValue(at($metadata->hash, 'provider'))];
    }
    if (isset($metadata->vector)) {
        $groups['vectors'] = ['requires' => [], 'types' => [], 'bindings' => [], 'provider' => textValue(at($metadata->vector, 'provider'))];
    }
    if (isset($metadata->checked_conversions)) {
        $groups['conversions'] = ['requires' => [], 'types' => [], 'bindings' => [], 'provider' => textValue(at($metadata->checked_conversions, 'provider'))];
    }
    foreach ($contracts as $name => $contract) {
        // Scalar-only preparation may omit the string family entirely.
        if ($name === 'string' && !isset($metadata->string)) continue;
        $contract['provider'] = textValue(at(at($metadata, $name), 'provider'));
        $groups[$name] = $contract;
    }
    return $groups;
}

/** Resolve canonical runtime identities and existing public spellings, without inspecting representations.
 * Declaration groups own placement; exports do not choose construction or extraction.
 */
function typeExports(mixed $metadata, array $nodes, array $groups): array {
    $owners = [];
    foreach ($groups as $group => $contract) {
        foreach ($contract['types'] as $identity) {
            requireThat(!array_key_exists($identity, $owners), 'Ambiguous type declaration owner');
            $owners[$identity] = $group;
        }
    }
    $aliases = object(at($metadata, 'integer_aliases'));
    $exports = [];
    foreach (listValue(at($metadata, 'type_exports')) as $row) {
        fields($row, ['identity', 'name', 'declaration_group']);
        $identity = textValue(at($row, 'identity'));
        requireThat(array_key_exists($identity, $owners), 'Unknown type export: ' . $identity);
        requireThat(!isset($exports[$identity]), 'Duplicate type export: ' . $identity);
        $name = textValue(at($row, 'name'));
        requireThat(preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name) === 1, 'Invalid public type name');
        requireThat(($aliases[$name] ?? $name) === $identity, 'Public type name is not declared for export: ' . $identity);
        $group = textValue(at($row, 'declaration_group'));
        requireThat($owners[$identity] === $group, 'Incompatible type export declaration group');
        $provider = $groups[$group]['provider'];
        requireThat(isset($nodes[$provider]), 'Unknown type export provider: ' . $provider);
        $exports[$identity] = ['symbol' => 'scpp::' . $name, 'provider' => $provider];
    }
    ksort($exports, SORT_STRING);
    return $exports;
}

/** Publish concrete family identities from the validated specialization owner, not a second metadata inventory. */
function publishTypeExports(array &$plan, string $group, array $identities, array $placements = []): void {
    $provider = $plan['groups'][$group]['provider'];
    foreach ($identities as $identity) {
        requireThat(!isset($plan['type_exports'][$identity]), 'Duplicate published type export: ' . $identity);
        $plan['type_exports'][$identity] = ['symbol' => 'scpp::' . $identity, 'provider' => $placements[$identity] ?? $provider];
    }
    $plan['groups'][$group]['types'] = $identities;
    ksort($plan['type_exports'], SORT_STRING);
}

/** A semantic export requirement resolves to the same provider used by compiler name queries. */
function typeExport(array $plan, string $identity): array {
    requireThat(isset($plan['type_exports'][$identity]), 'Missing type export: ' . $identity);
    return $plan['type_exports'][$identity];
}

/**
 * The native owned-byte ABI has a length tag, payload and trailing zero.
 * The private long representation never crosses this boundary.
 */
function nativeStringAbi(object $abi, string $owner, string $symbol, string $header, object $semantic): array {
    literals($abi, ['profile' => 'inline_terminated_bytes_v2', 'lifecycle' => 'owned_copy_noexcept_move', 'empty_state' => 'inline']);
    $size = at($abi, 'size');
    $alignment = at($abi, 'alignment');
    $capacity = at($abi, 'inline_capacity');
    requireThat(is_int($size) && $size >= 16 && $alignment === 8 && $size % $alignment === 0
        && is_int($capacity) && $capacity < 255 && $size === $capacity + 2, 'Invalid native string ABI dimensions');
    $lifetime = at($semantic, 'lifetime');
    fields($lifetime, ['destruction', 'llvm_drop_binding']);
    literals($lifetime, ['destruction' => 'native_destructor']);
    $drop = textValue(at($lifetime, 'llvm_drop_binding'));
    requireThat(preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $drop) === 1, 'Invalid native destructor binding');
    $contract = ['owner' => $owner, 'symbol' => $symbol, 'profile' => $abi->profile, 'size' => $size,
        'alignment' => $alignment, 'inline_capacity' => $capacity, 'empty_state' => $abi->empty_state,
        'lifecycle' => $abi->lifecycle, 'drop' => $drop];
    return $contract + ['header' => $header, 'words' => intdiv($size, 8),
        'fingerprint' => hash('sha256', json_encode($contract, JSON_THROW_ON_ERROR))];
}

/** Resolve catalog providers; publication demand never grants source-language admission. */
function submodulePlan(mixed $metadata): array {
    $nodes = [];
    $paths = [];
    foreach (object(at($metadata, 'submodules')) as $id => $row) {
        requireThat(preg_match('/^[a-z][a-z0-9_.]*$/D', $id) === 1, 'Invalid submodule identity');
        fields($row, ['module', 'header', 'requires', 'requires_exports', 'value_abi']);
        // Catalog presence does not activate optional publication or source availability.
        requireThat(in_array(textValue(at($row, 'module')), ['core', 'numeric', 'runtime-filesystem', 'runtime-regex'], true), 'Unavailable submodule module');
        $header = textValue(at($row, 'header'));
        requireThat(preg_match('~^scpp/[a-zA-Z0-9_]+(?:/[a-zA-Z0-9_]+)*\.hpp$~D', $header) === 1, 'Invalid submodule header');
        requireThat(!isset($paths[$header]), 'Conflicting submodule headers');
        $paths[$header] = true;
        $nodes[$id] = ['header' => $header, 'requires' => names(at($row, 'requires')), 'module' => textValue(at($row, 'module'))];
    }
    $groups = declarationGroups($metadata);
    $exports = typeExports($metadata, $nodes, $groups);
    $plan = ['nodes' => $nodes, 'groups' => $groups, 'type_exports' => $exports];
    foreach (object($metadata->submodules) as $id => $row) {
        if (!property_exists($row, 'value_abi')) continue;
        $abi = $row->value_abi;
        fields($abi, ['identity', 'profile', 'size', 'alignment', 'inline_capacity', 'empty_state', 'lifecycle']);
        $identity = textValue(at($abi, 'identity'));
        // Scalar-only publication retains the provider catalog but omits the string declaration.
        if ($identity === 'string' && !isset($groups[$identity])) continue;
        requireThat($identity === 'string' && $id === ($groups[$identity]['provider'] ?? null)
            && typeExport($plan, $identity)['provider'] === $id, 'Mismatched canonical provider: ' . $id);
        $plan['value_abi'][$identity] = nativeStringAbi($abi, $id, $exports[$identity]['symbol'], $nodes[$id]['header'], $metadata->string);
    }
    if (isset($groups['string'])) requireThat(isset($plan['value_abi']['string']), 'Missing canonical string provider ABI');
    foreach (object(at($metadata, 'submodules')) as $id => $row) {
        foreach (names($row->requires_exports ?? [], 'Duplicate export dependency') as $identity) {
            $provider = typeExport($plan, $identity)['provider'];
            if ($provider !== $id) $nodes[$id]['requires'][] = $provider;
        }
        $nodes[$id]['requires'] = array_values(array_unique($nodes[$id]['requires']));
        sort($nodes[$id]['requires'], SORT_STRING);
    }
    ksort($nodes, SORT_STRING);
    $closures = providerClosures($nodes);
    fields(at($metadata, 'output'), ['provider']);
    $plan['nodes'] = $nodes;
    $plan['closures'] = $closures;
    foreach ($plan['groups'] as $name => $group) {
        $id = $group['provider'];
        providerHeader($plan, $id);
        requireThat($nodes[$id]['module'] === ($name === 'scalar_numeric' ? 'numeric' : 'core'), 'Declaration group module mismatch');
        requireExportDependencies($plan, $id, $group['requires']);
    }
    $separate = [$groups['scalar_core']['provider'], $groups['scalar_numeric']['provider']];
    foreach ($groups as $name => $group) {
        if (!in_array($name, ['scalar_core', 'scalar_numeric'], true)) {
            requireThat(!in_array($group['provider'], $separate, true), 'Scalar declaration providers must remain independent');
        }
    }
    if (isset($groups['conversions'])) $separate[] = $groups['conversions']['provider'];
    requireThat(count(array_unique($separate)) === count($separate), 'Scalar and conversion providers must be separate');
    return $plan;
}

/** Validate one provider graph for catalog edges and selected declaration requirements. */
function providerClosures(array $nodes): array {
    $states = [];
    $closures = [];
    $visit = function (string $id) use (&$visit, &$states, &$closures, $nodes): void {
        requireThat(isset($nodes[$id]), 'Unknown submodule dependency: ' . $id);
        requireThat(($states[$id] ?? 0) !== 1, 'Cyclic submodule dependency: ' . $id);
        if (($states[$id] ?? 0) === 2) return;
        $states[$id] = 1;
        $closures[$id] = [];
        foreach ($nodes[$id]['requires'] as $dependency) {
            $visit($dependency);
            $closures[$id][$dependency] = true;
            $closures[$id] += $closures[$dependency];
        }
        $states[$id] = 2;
    };
    foreach (array_keys($nodes) as $id) $visit($id);
    foreach ($closures as &$closure) ksort($closure, SORT_STRING);
    unset($closure);
    ksort($closures, SORT_STRING);
    return $closures;
}

/** Resolve actual signature/declaration identities to provider dependencies. */
function exportProviders(array $plan, array $identities): array {
    $providers = [];
    foreach ($identities as $identity) $providers[typeExport($plan, $identity)['provider']] = true;
    $out = array_keys($providers);
    sort($out, SORT_STRING);
    return $out;
}

/** Validate intrinsic declaration requirements against the resolved metadata dependency graph. */
function requireExportDependencies(array $plan, string $provider, array $identities): void {
    foreach ($identities as $identity) {
        $dependency = typeExport($plan, $identity)['provider'];
        requireThat($dependency === $provider || isset($plan['closures'][$provider][$dependency]),
            "Provider $provider requires type export $identity");
    }
}

/** Resolve a provider without teaching consumers about header paths. */
function providerHeader(array $plan, string $provider): string {
    requireThat(isset($plan['nodes'][$provider]), 'Unknown submodule provider: ' . $provider);
    return $plan['nodes'][$provider]['header'];
}

/** Produce a private compiler-generation copy; source metadata remains unchanged. */
function compilerProviderMetadata(mixed $metadata, ?array $plan = null): object {
    $plan ??= submodulePlan($metadata);
    $copy = clone $metadata;
    $copy->compiler = clone $metadata->compiler;
    $copy->compiler->runtime_bindings = clone $metadata->compiler->runtime_bindings;
    foreach (object($copy->compiler->runtime_bindings) as $name => $binding) {
        if (($binding->kind ?? null) === 'type' || isset($binding->type_export)) {
            requireThat(($binding->kind ?? null) === 'type', 'Type export binding must have type kind');
            requireThat(!isset($binding->symbol) && !isset($binding->header) && !isset($binding->declaration_group),
                'Type binding has competing export ownership');
            $identity = textValue(at($binding, 'type_export'));
            requireThat(textValue(at($binding, 'identity')) === $identity, 'Incompatible type binding export');
            $export = typeExport($plan, $identity);
            $resolved = clone $binding;
            $resolved->symbol = $export['symbol'];
            $resolved->header = providerHeader($plan, $export['provider']);
            unset($resolved->type_export);
            $copy->compiler->runtime_bindings->{$name} = $resolved;
            continue;
        }
        $owner = null;
        foreach ($plan['groups'] as $group => $contract) {
            foreach ($contract['bindings'] as $export) {
                $matches = true;
                foreach ($export as $field => $value) {
                    if (($binding->{$field} ?? null) !== $value) $matches = false;
                }
                if (!$matches) continue;
                requireThat($owner === null || $owner === $group, 'Ambiguous declaration group export');
                $owner = $group;
            }
        }
        if ($owner === null) {
            requireThat(!isset($binding->declaration_group), 'Binding is not exported by a declaration group');
            continue; // Unmigrated bindings retain their existing header contracts.
        }
        requireThat(!isset($binding->header), 'Binding has both provider and header owners');
        requireThat(textValue(at($binding, 'declaration_group')) === $owner, 'Incompatible binding declaration group');
        $resolved = clone $binding;
        $resolved->header = providerHeader($plan, $plan['groups'][$owner]['provider']);
        unset($resolved->declaration_group);
        $copy->compiler->runtime_bindings->{$name} = $resolved;
    }
    return $copy;
}

const STRING_VECTOR_IMPLEMENTATIONS = ['split_bytes', 'join_bytes', 'parse_csv'];

function stringAdapterHeader(string $flavor, string $implementation): string {
    $file = in_array($implementation, STRING_VECTOR_IMPLEMENTATIONS, true) ? 'string_vectors' : 'string';
    return "scpp/$flavor/$file.hpp";
}

const STRING_VALUE_ERROR_IMPLEMENTATIONS = ['html_escape', 'increment_alnum', 'decrement_alnum', 'chunk_bytes', 'wrap_words', 'byte_set_tail', 'compare_prefix', 'pad_bytes', 'count_matches', 'split_bytes', 'parse_csv', 'find', 'rfind'];

/** A JSON output adapter is an existing consumer of the independent structural protocol. */
function needsStructuralEncoder(mixed $publication): bool {
    $requested = $publication->structural_encoder ?? false;
    requireThat(is_bool($requested), 'Invalid structural Encoder selection');
    return $requested || array_filter(names($publication->json->operations ?? []), fn($id) => str_starts_with($id, 'encode_')) !== [];
}

function needsStructuralDecoder(mixed $publication): bool {
    $requested = $publication->structural_decoder ?? false;
    requireThat(is_bool($requested), 'Invalid structural Decoder selection');
    return $requested || in_array('decode', names($publication->json->operations ?? []), true);
}

/** Most specific general helpers advertised by the provider, indexed by operation. */
function generalTransforms(mixed $provider): array {
    $contract = $provider->transform_domain ?? null;
    if ($contract === null) return [];
    fields($contract, ['kind', 'operations', 'publication']);
    $kind = textValue(at($contract, 'kind'));
    requireThat(in_array($kind, ['sequence', 'keyed', 'collection'], true), 'Invalid general transform domain');
    requireThat(preg_match('/^[a-z_]+\.[a-z_]+$/D', textValue(at($contract, 'publication'))) === 1,
        'Invalid general transform publication selector');
    $forms = [];
    foreach (names(at($contract, 'operations')) as $op) {
        requireThat(in_array($op, ['map', 'filter'], true), 'Unknown provider transform');
        $forms[$op] = $kind . '_' . $op;
    }
    return $forms;
}

/** A published provider admits its declared helpers and their general collection forms. */
function publishedTransforms(mixed $metadata, mixed $publication): array {
    $available = ['array_map' => true, 'array_filter' => true, 'in_array' => true];
    foreach (object($metadata) as $provider) {
        if (!isset($provider->transform_domain)) continue;
        $forms = generalTransforms($provider);
        [$group, $field] = explode('.', $provider->transform_domain->publication);
        $selection = $publication->{$group}->{$field} ?? null;
        if ($selection !== true && !(is_array($selection) && $selection !== [])) continue;
        foreach ($forms as $op => $form) {
            $available['collection_' . $op] = true;
            $available[$form] = true;
        }
    }
    return array_values(array_intersect($publication->collection_transforms ?? [], array_keys($available)));
}

/** Configure-time inventory for managed headers; full semantic preparation still validates publication. */
function publicationProviderHeaders(mixed $metadata, mixed $publication): array {
    $plan = submodulePlan($metadata);
    $aliases = object(at($metadata, 'integer_aliases'));
    $identities = array_map(fn(string $name): string => $aliases[$name] ?? $name, names(at($publication, 'types')));
    $integers = $identities;
    $identities = array_merge($identities, names(at($publication, 'values')));
    $providers = exportProviders($plan, $identities);
    foreach (['output', 'conversions', 'string', 'vectors', 'carriers', 'hashes'] as $group) {
        if (!isset($plan['groups'][$group]) || (in_array($group, ['string', 'vectors', 'carriers', 'hashes'], true) && !isset($publication->{$group}))) continue;
        $providers[] = $plan['groups'][$group]['provider'];
    }
    foreach (FUNCTION_MODULES as $family) {
        if (property_exists($publication, $family)) $providers[] = textValue(at(at($metadata, $family), 'provider'));
    }
    if ($publication->boxed->scalar_dispatch ?? false) {
        foreach ($publication->boxed->families as $family) $providers[] = $plan['groups'][$family]['provider'];
    }
    $headers = array_map(fn(string $id): string => providerHeader($plan, $id), array_unique($providers));
    if (!empty($publication->vectors->specializations) && isset($publication->hashes)
        && array_intersect($integers, concreteRecipe('collections/vector')->position_index_keys ?? [])) {
        foreach ($publication->carriers->specializations ?? [] as $carrier) {
            if ($carrier->family === 'nullable' && $carrier->payload === 'int64') {
                $headers[] = 'scpp/position_index.hpp';
                break;
            }
        }
    }
    if (isset($metadata->capabilities->to_string, $publication->string)) {
        $headers[] = 'scpp/to_string.hpp';
        if (array_diff($integers, $publication->string->explicit_formatters ?? [])) $headers[] = 'scpp/numeric/to_string.hpp';
    }
    $transforms = publishedTransforms($metadata, $publication);
    foreach (['map', 'filter'] as $op) {
        if (array_intersect(["array_$op", "collection_$op", "sequence_$op", "keyed_$op"], $transforms)) {
            $headers[] = "scpp/collection_$op.hpp";
        }
    }
    if (in_array('in_array', $publication->collection_transforms ?? [], true)) $headers[] = 'scpp/collection_scan.hpp';
    if (in_array('implode', $publication->string->functions ?? [], true)
        && in_array('string', array_column($publication->hashes->specializations ?? [], 'value'), true)) {
        $headers[] = 'scpp/php/implode_hash.hpp';
    }
    if (isset($publication->boxed->query_builder)) $headers[] = 'scpp/php/' . $publication->boxed->query_builder->name . '.hpp';
    foreach ($publication->boxed->php_operations ?? [] as $row) $headers[] = 'scpp/php/' . $row->native . '.hpp';
    foreach (array_keys(object($publication->cli_helpers ?? (object)[])) as $name) {
        $headers[] = cliHelperHeader($name);
        if ($name === 'environment') $headers[] = 'scpp/value_error.hpp';
    }
    foreach (names($publication->text_builders ?? []) as $name) {
        $headers[] = textHelperHeader($name);
        $headers[] = 'scpp/value_error.hpp';
    }
    foreach (names($publication->text_helpers ?? []) as $name) {
        $headers[] = textHelperHeader($name);
        if (in_array($name, ['string_byte_find', 'string_byte_find_if'], true)) $headers[] = 'scpp/value_error.hpp';
    }
    if (needsStructuralDecoder($publication)) $headers[] = 'scpp/decoder.hpp';
    if (needsStructuralEncoder($publication)) $headers[] = 'scpp/encoder.hpp';
    if (isset($publication->json)) {
        foreach (['document', 'pull_reader'] as $feature) {
            if ($publication->json->$feature ?? false) $headers[] = moduleOperationHeader($publication->json->header, $feature);
        }
        if (in_array('decode', names($publication->json->operations), true)) {
            $headers[] = moduleOperationHeader($publication->json->header, 'decode_record');
        }
        if (array_filter(names($publication->json->operations), fn($id) => str_starts_with($id, 'encode_'))) {
            $headers[] = moduleOperationHeader($publication->json->header, 'encode_record');
            $headers[] = moduleOperationHeader($publication->json->header, 'encode_fields');
            $headers[] = 'scpp/detail/json/record_output.hpp';
            $headers[] = 'scpp/detail/structure/record_fields.hpp';
        }
        foreach (names($publication->json->operations) as $id) {
            requireThat(isset(JSON_OPERATIONS[$id]), 'Unknown JSON operation');
            $headers[] = moduleOperationHeader(headerPath($publication->json->header), $id);
        }
    }
    if (isset($publication->datetime)) {
        $header = headerPath(at($publication->datetime, 'header'));
        foreach (names(at($publication->datetime, 'operations')) as $name) {
            requireThat(isset(DATETIME_SIGNATURES[$name]), 'Unknown datetime operation');
            $headers[] = moduleOperationHeader($header, $name);
        }
    }
    foreach (FUNCTION_MODULES as $family) {
        if (!isset($publication->{$family})) continue;
        $catalog = $metadata->{$family};
        if (($catalog->surface ?? null) !== 'general') continue;
        $header = providerHeader($plan, $catalog->provider);
        if ($family === 'filesystem' && isset($publication->filesystem->resources)) {
            $resources = $publication->filesystem->resources;
            foreach (object(at($resources, 'types')) as $name => $type) {
                requireThat(preg_match('/^[a-z][a-z_0-9]*$/D', $name) === 1, 'Invalid module type');
                $headers[] = moduleOperationHeader($header, $name);
                foreach (names($type->carriers ?? []) as $carrier) {
                    requireThat(in_array($carrier, ['result','result_or_false','result_or_bool','nullable'], true), 'Unsupported module carrier');
                    $headers[] = moduleOperationHeader($header, $carrier . '_' . $name);
                }
            }
            foreach (listValue(at($resources, 'operations')) as $operation) {
                $name = textValue(at($operation, 'native'));
                requireThat(preg_match('/^[a-z][a-z_0-9]*$/D', $name) === 1, 'Invalid module operation');
                $headers[] = moduleOperationHeader($header, $name);
            }
        }
        if ($family === 'regex') {
            foreach (array_merge($publication->regex->functions, $publication->regex->php_exposures ?? []) as $operation) {
                $group = $catalog->functions->$operation->overload ?? $catalog->php_exposures->$operation->overload ?? null;
                if ($group !== null && isset($catalog->php_overloads->$group->rule_inputs)) $headers[] = "scpp/php/{$group}_rules.hpp";
            }
            $variants = regexModeVariants($catalog, $publication->regex);
            if ($variants) {
                $headers[] = concreteRecipe('collections/hash')->indexed_probes->regex->header;
                $headers[] = moduleOperationHeader($header, 'flag_types');
            }
            foreach ($variants as $name => [$base]) {
                if ($base !== null) $headers[] = moduleOperationHeader($header, $name);
            }
            foreach ($publication->regex->callbacks ?? [] as $callback) {
                $definition = at($catalog->callbacks, $callback);
                foreach (regexCallbackRows($catalog, $publication->regex, $definition) as $row => $_) {
                    foreach (names(at($definition, 'subjects')) as $subject)
                        $headers[] = moduleOperationHeader($header, 'callback_row_' . $row . ($subject === 'string' ? '' : '_' . $subject));
                }
            }
        }
        foreach (names($publication->{$family}->functions) as $name) {
            requireThat(preg_match('/^[a-z][a-z_0-9]*$/D', $name) === 1, 'Invalid module function name');
            $headers[] = moduleOperationHeader($header, $name);
        }
        foreach (names($publication->{$family}->php_exposures ?? []) as $name) {
            requireThat(preg_match('/^[a-z][a-z_0-9]*$/D', $name) === 1, 'Invalid PHP function name');
            $alias = at($catalog->php_exposures, $name);
            if (isset($alias->false_result) || isset($alias->native_name) || isset($alias->optional_output)) $headers[] = "scpp/php/$name.hpp";
        }
    }
    if (isset($publication->vectors, $metadata->vector->reserve)) $headers[] = 'scpp/value_error.hpp';
    if (($publication->string->index_read ?? false) && isset($metadata->string->index_read->view_provider)) {
        $headers[] = providerHeader($plan, $metadata->string->index_read->view_provider);
    }
    if (isset($publication->string, $metadata->string->library_provider)) {
        $headers[] = providerHeader($plan, $metadata->string->library_provider);
    }
    foreach ($publication->carriers->specializations ?? [] as $carrier) {
        $identity = $carrier->family . '_' . $carrier->payload;
        if (isset($metadata->carriers->specialization_providers->$identity))
            $headers[] = providerHeader($plan, $metadata->carriers->specialization_providers->$identity);
    }
    foreach ($publication->string->functions ?? [] as $name) {
        $function = at($metadata->string->functions, $name);
        if (isset($function->signatures->php->header)) $headers[] = headerPath($function->signatures->php->header);
        if (isset($metadata->string->search_policy_provider) && in_array($function->implementation, ['find', 'rfind'], true))
            $headers[] = providerHeader($plan, $metadata->string->search_policy_provider);
        if (isset($function->direct_provider)) $headers[] = providerHeader($plan, $function->direct_provider);
        if (in_array($function->implementation, STRING_VALUE_ERROR_IMPLEMENTATIONS, true)) $headers[] = 'scpp/value_error.hpp';
        if (!($function->flavor_adapters ?? false)) continue;
        $flavors = $function->flavors ?? ['php', ...array_keys((array)($function->members ?? []) + (array)($function->free_names ?? []))];
        foreach ($flavors as $flavor) $headers[] = stringAdapterHeader($flavor, $function->implementation);
    }
    $headers = array_values(array_unique($headers));
    sort($headers, SORT_STRING);
    return $headers;
}

/** Resolve the effective graph once all published declarations and signatures are prepared. */
function finalizePublicationProviders(array &$plan): void {
    $providers = &$plan['submodules'];
    $published = exportProviders($providers, array_column(array_merge($plan['types'], $plan['values']), 'name'));
    $published[] = $providers['groups']['output']['provider'];
    foreach ($plan['string_functions'] ?? [] as $binding) {
        if (!isset($binding['direct_provider'])) continue;
        $published[] = $binding['direct_provider'];
        $plan['string_library']['requires'][] = $binding['direct_provider'];
    }
    foreach ($plan['carriers'] ?? [] as $carrier) $published[] = typeExport($providers, $carrier['name'])['provider'];
    foreach (['string', 'string_view', 'string_library', 'search_policy', 'checked_conversions', 'vector_publication', 'carrier_publication', 'hash_publication', 'regex_capture_publication', 'regex_mode_publication', 'filesystem', 'regex'] as $family) {
        if (!isset($plan[$family])) continue;
        $declaration = $plan[$family];
        $id = $declaration['provider'];
        $published[] = $id;
        foreach ($declaration['requires'] as $dependency) {
            if ($dependency !== $id && !isset($providers['closures'][$id][$dependency])) {
                $providers['nodes'][$id]['requires'][] = $dependency;
            }
        }
    }
    if (isset($plan['boxed_dispatch'])) {
        foreach ($plan['boxed']['families'] as $family) {
            $id = typeExport($providers, $family['name'])['provider'];
            $published[] = $id;
            foreach (exportProviders($providers, ['int64', 'bool_t', 'float64', 'string']) as $dependency) {
                if ($dependency !== $id) $providers['nodes'][$id]['requires'][] = $dependency;
            }
        }
    }
    foreach ($providers['nodes'] as &$node) {
        $node['requires'] = array_values(array_unique($node['requires']));
        sort($node['requires'], SORT_STRING);
    }
    unset($node);
    $providers['closures'] = providerClosures($providers['nodes']);
    $providers['published'] = array_values(array_unique($published));
    sort($providers['published'], SORT_STRING);
    foreach ($providers['published'] as $id) {
        foreach ($providers['nodes'][$id]['requires'] as $dependency) {
            requireThat(in_array($dependency, $providers['published'], true), 'Submodule dependency is not published: ' . $dependency);
        }
    }
}

/** Render the finalized publication graph; implementation-only includes stay in source files. */
function assembleSubmodules(array $plan, array $groups, array &$files): void {
    $content = [];
    $system = [];
    foreach ($groups as $group) {
        $id = $group['provider'];
        $content[$id][] = $group['declarations'];
        foreach ($group['system'] as $header) $system[$id][$header] = true;
    }
    $published = array_keys($content);
    sort($published, SORT_STRING);
    requireThat($published === $plan['published'], 'Rendered declaration providers disagree with prepared publication');
    foreach ($content as $id => $declarations) {
        $node = $plan['nodes'][$id];
        $path = 'public/' . $node['header'];
        requireThat(!isset($files[$path]), 'Submodule conflicts with an existing public header');
        $includes = [];
        foreach ($node['requires'] as $dependency) {
            $header = providerHeader($plan, $dependency);
            $includes[$header] = true;
        }
        ksort($includes, SORT_STRING);
        $text = BANNER . "#pragma once\n";
        $native = array_keys($system[$id] ?? []);
        sort($native, SORT_STRING);
        foreach ($native as $header) $text .= "#include <$header>\n";
        foreach (array_keys($includes) as $header) $text .= includeHeader($header);
        $files[$path] = $text . implode("\n", $declarations);
    }
}
