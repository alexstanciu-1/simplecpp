<?php
declare(strict_types=1);
namespace Scpp\Api;

/** Resolve a whole optional module's type, carrier and operation declarations before either backend renders them. */
function prepareResourceModules(object $publication, array &$plan): void {
    $catalogs = object($publication->resource_modules ?? (object)[]);
    requireThat(!isset($catalogs['filesystem']), 'Filesystem resources belong to the filesystem publication');
    requireThat(!isset($catalogs['boxed_php']), 'Boxed PHP operations belong to the boxed publication');
    if (isset($publication->filesystem->resources)) $catalogs['filesystem'] = $publication->filesystem->resources;
    if (isset($publication->boxed->php_operations)) {
        requireThat(isset($plan['string_functions']['urldecode']), 'PHP query helpers require urldecode');
        $catalogs['boxed_php'] = (object)['types' => (object)[], 'operations' => $publication->boxed->php_operations];
    }
    foreach ($catalogs as $module => $catalog) {
        requireThat(in_array($module, ['io', 'process', 'curl', 'mysqli', 'ui', 'webview', 'fcgi', 'filesystem', 'boxed_php'], true), 'Unknown resource module');
        fields($catalog, ['types', 'operations', 'constants', 'hashes']);
        $base = match ($module) {
            'filesystem' => substr($plan['filesystem']['header'], 0, -4) . '/',
            'boxed_php' => 'scpp/php/',
            default => "scpp/$module/",
        };
        $types = [];
        foreach (object(at($catalog, 'types')) as $name => $type) {
            requireThat(preg_match('/^[a-z][a-z_0-9]*$/D', $name) === 1, 'Invalid module type');
            fields($type, ['fields', 'carriers', 'copy', 'affinity']);
            if (property_exists($type, 'copy')) {
                requireThat(!isset($type->fields) && $type->copy === 'retain', 'Invalid handle copy convention');
                $plan['copyable'][$name] = true;
            }
            $header = $base . $name . '.hpp';
            $record = ['header' => $header, 'module' => "runtime-$module", 'strategy' => 'module_value'];
            if (property_exists($type, 'affinity')) {
                requireThat(in_array($module, ['ui', 'webview'], true) && isset($type->copy) && $type->affinity === 'ui', 'Invalid handle affinity');
                $record['affinity'] = $type->affinity;
            }
            if (isset($type->fields)) {
                $record['fields'] = object($type->fields);
                foreach ($record['fields'] as $field => $identity) {
                    requireThat(preg_match('/^[a-z][a-z_0-9]*$/D', $field) === 1, 'Invalid record field');
                    moduleFunctionTypeExport($plan, $identity);
                }
            }
            $plan['resource_types'][$name] = $record;
            $types[$name] = $header;
            foreach (names(at($type, 'carriers')) as $family) {
                requireThat(in_array($family, ['result','result_or_false','result_or_bool','nullable'], true), 'Unsupported module carrier');
                $prototype = array_column($plan['carriers'], null, 'name')[$family . '_string'] ?? null;
                requireThat($prototype !== null, 'Missing carrier prototype');
                $carrier = $family . '_' . $name;
                $types[$carrier] = $base . $carrier . '.hpp';
                $plan['resource_carriers'][$carrier] = ['name' => $carrier, 'payload' => $name, 'header' => $types[$carrier]] + $prototype;
            }
        }
        $hashes = [];
        foreach (listValue($catalog->hashes ?? []) as $request) {
            fields($request, ['value', 'key']);
            $value = textValue(at($request, 'value'));
            $key = textValue(at($request, 'key'));
            requireThat(isset($plan['resource_types'][$value], $types[$value]) && !isset($plan['resource_types'][$value]['fields']),
                'Hash value must be an owning handle from its resource module');
            $prototype = null;
            foreach ($plan['hashes']['specializations'] ?? [] as $hash) {
                if ($hash['key'] === $key && $hash['value'] === 'int64') $prototype = $hash;
            }
            requireThat($prototype !== null && $key === 'string', 'Resource hashes require the published string-key baseline');
            $name = 'hash_' . $value . '_' . $key;
            requireThat(!isset($plan['resource_hashes'][$name]), 'Duplicate resource hash');
            $methods = [];
            foreach ($prototype['methods'] as $method) {
                if ($method['name'] === 'find') continue;
                if ($method['name'] === 'at') $method['result'] = $value;
                if ($method['name'] === 'set') $method['arguments'][1] = $value;
                $methods[] = $method;
            }
            $header = $base . $name . '.hpp';
            $hashes[$name] = $plan['resource_hashes'][$name] = array_replace($prototype, compact('name', 'value', 'methods', 'header', 'module'));
        }
        $ops = [];
        foreach (listValue(at($catalog, 'operations')) as $row) {
            fields($row, ['native','general','php','parameters','result','required','dispatch','method','constructor','property','slot_pack','value_tail','borrowed_local','fresh_owner','retains_receiver','retains_slots','mutable_parameters']);
            $native = textValue(at($row, 'native'));
            requireThat(preg_match('/^[a-z][a-z_0-9]*$/D', $native) === 1 && !isset($ops[$native]), 'Invalid or duplicate module operation');
            $params = listValue(at($row, 'parameters'));
            requireThat(count($params) <= 32, 'Too many module function parameters');
            $required = $row->required ?? count($params);
            requireThat(is_int($required) && $required >= 0 && $required <= count($params), 'Invalid module arity');
            $includes = [];
            $mask = 0;
            $result = textValue(at($row, 'result'));
            foreach ([...$params, $result] as $index => $id) {
                if ($id === 'void') {
                    requireThat($index === count($params), 'Void cannot be a module parameter');
                    continue;
                }
                if (isset($plan['resource_types'][$id])) $includes[] = $plan['resource_types'][$id]['header'];
                elseif (isset($types[$id])) $includes[] = $types[$id];
                else $includes[] = providerHeader($plan['submodules'], moduleFunctionTypeExport($plan, $id)['provider']);
                if ($index < count($params) && !in_array($id, ['int64','bool_t'], true)) $mask |= 1 << $index;
            }
            $mutable = 0;
            foreach (listValue($row->mutable_parameters ?? []) as $index) {
                requireThat(is_int($index) && $index >= 0 && $index < $required && $index < 32
                    && !($mutable & (1 << $index)), 'Invalid mutable module parameter');
                $mutable |= 1 << $index;
            }
            $mask &= ~$mutable;
            $header = $base . $native . '.hpp';
            $surfaces = [];
            foreach (['general','php'] as $surface) {
                foreach (names($row->{$surface} ?? []) as $name) {
                    requireThat(preg_match('/^[a-z][a-z_0-9]*$/D', $name) === 1, 'Invalid module source name');
                    $surfaces[] = "$surface:func:$name";
                }
            }
            $slotPack = $row->slot_pack ?? false;
            requireThat(is_bool($slotPack) && (!$slotPack || ($module === 'mysqli' && $native === 'bind_param'
                && $params === ['mysqli_stmt','string'] && $result === 'bool_t')), 'Unknown borrowed-slot signature');
            $borrowedLocal = $row->borrowed_local ?? null;
            requireThat($borrowedLocal === null || (is_int($borrowedLocal) && $borrowedLocal >= 0
                && $borrowedLocal < $required && ($mask & (1 << $borrowedLocal))), 'Borrowed local requires a const reference parameter');
            // Preserve declaration order for physical argument tags. names() sorts its return value.
            $valueTail = listValue($row->value_tail ?? []);
            names($valueTail);
            foreach ($valueTail as $type) moduleFunctionTypeExport($plan, $type);
            $freshOwner = $row->fresh_owner ?? false;
            $retainsReceiver = $row->retains_receiver ?? true;
            $retainsSlots = listValue($row->retains_slots ?? []);
            requireThat(is_bool($freshOwner) && (!$freshOwner || isset($plan['resource_carriers'][$result]) || isset($plan['resource_types'][$result])), 'Fresh owner requires a resource result');
            requireThat(is_bool($retainsReceiver) && ($retainsReceiver || isset($row->method)), 'Receiver effect requires a method');
            requireThat($slotPack === ($retainsSlots !== []) && count(array_unique($retainsSlots)) === count($retainsSlots), 'Slot pack requires retained slot types');
            foreach ($retainsSlots as $type) moduleFunctionTypeExport($plan, $type);
            if (isset($row->method) || isset($row->property)) {
                requireThat(isset($types[$params[0] ?? '']), 'Receiver must belong to the module');
            }
            if (isset($row->method)) {
                requireThat(preg_match('/^[a-z][a-z_0-9]*$/D', $row->method) === 1, 'Invalid module method');
                $surfaces[] = "php:{$params[0]}:{$row->method}";
            }
            if (isset($row->constructor)) {
                requireThat(isset($types[$result]) && $row->constructor === $result, 'Invalid module constructor');
                $surfaces[] = "php:new:$result";
            }
            if (isset($row->property)) {
                requireThat(count($params) === 1, 'Property requires exactly one receiver');
                foreach (names(is_string($row->property) ? [$row->property] : $row->property) as $field) {
                    requireThat(preg_match('/^[a-z][a-z_0-9]*$/D', $field) === 1, 'Invalid module property');
                    $surfaces[] = "php:property:{$params[0]}:$field";
                    $plan['resource_types'][$params[0]]['properties'][$field] = $result;
                }
            }
            requireThat($surfaces !== [], 'Missing module operation surface');
            $dispatch = $row->dispatch ?? null;
            requireThat($dispatch === null || (is_int($dispatch) && $dispatch >= 0 && $dispatch < $required), 'Invalid module overload index');
            $ops[$native] = compact('params','result','mutable','mask','header','includes','required','surfaces','dispatch','slotPack','valueTail','borrowedLocal','freshOwner','retainsReceiver','retainsSlots');
        }
        $constants = object($catalog->constants ?? (object)[]);
        $declared = $constants;
        foreach ($declared as $name => $value) {
            if (is_string($value)) $value = $declared[$value] ?? null;
            requireThat(preg_match('/^[A-Z][A-Z0-9_]*$/D', $name) && is_int($value), 'Invalid module constant or alias');
            $constants[$name] = $value;
        }
        $plan['resource_modules'][$module] = compact('ops','types','constants','hashes');
    }
}

function resourceNamespace(string $module): string {
    if ($module === 'boxed_php') return 'php';
    if ($module === 'filesystem') return 'fs';
    return in_array($module, ['mysqli','webview'], true) ? $module . '_api' : $module;
}

function renderResourceModules(array $plan, array &$files, ?string $literalFailure = null, array $fieldStorage = [], bool $compactLists = false): void {
    foreach ($plan['resource_modules'] ?? [] as $module => $catalog) {
        $bridge = $defs = BANNER;
        foreach ($catalog['types'] as $name => $header) {
            $h = BANNER . "#pragma once\n";
            if (isset($plan['resource_carriers'][$name])) {
                $carrier = $plan['resource_carriers'][$name];
                [$decl, $impl] = renderCarrier($plan, $carrier, $literalFailure);
                $h .= includeHeader($plan['carriers_header']) . includeHeader($catalog['types'][$carrier['payload']]) . "namespace scpp {\n$decl}\n";
                $defs .= includeHeader($header) . "namespace scpp {\n$impl}\n";
            } elseif (isset($plan['resource_types'][$name]['fields'])) {
                $decl = '';
                $includes = [];
                foreach ($plan['resource_types'][$name]['fields'] as $field => $id) {
                    if (isset($fieldStorage[$id])) {
                        [$storage, $include] = $fieldStorage[$id];
                        $includes[$include] = true;
                        $decl .= "    $storage $field{};\n";
                        continue;
                    }
                    $export = moduleFunctionTypeExport($plan, $id);
                    $includes[providerHeader($plan['submodules'], $export['provider'])] = true;
                    $decl .= "    $id $field{};\n";
                }
                foreach (array_keys($includes) as $include) $h .= includeHeader($include);
                $h .= "namespace scpp { struct $name {\n$decl}; }\n";
            } else {
                $h .= template('resources/handle', ['name' => $name]);
                $bridge .= includeHeader($header) . template('resources/access', ['name' => $name]);
                $release = isset($plan['resource_types'][$name]['affinity'])
                    ? '{ if (!detail::ui_thread()) std::terminate(); delete state_; }' : 'delete state_;';
                $defs .= template('resources/lifecycle', ['name' => $name, 'release' => $release]);
            }
            $files['public/' . $header] = $h;
        }
        foreach ($catalog['ops'] as $native => $op) {
            if ($op['slotPack']) {
                $files['public/' . $op['header']] = BANNER . template('mysqli/bind_param', []);
                $bridge .= includeHeader($op['header']);
                continue;
            }
            if ($op['valueTail']) {
                $files['public/' . $op['header']] = BANNER . template("$module/$native", [
                    'list_include' => $compactLists ? '' : includeHeader('scpp/vectors.hpp'),
                    'list_input' => $compactLists ? 'const void*' : 'const vector_int64&',
                ]);
                $bridge .= includeHeader($op['header']);
                continue;
            }
            $params = [];
            foreach ($op['params'] as $i => $id) {
                $params[] = match (true) {
                    (bool) ($op['mutable'] & (1 << $i)) => "scpp::$id&",
                    (bool) ($op['mask'] & (1 << $i)) => "const scpp::$id&",
                    default => "scpp::$id",
                };
            }
            $decl = '';
            for ($i = $op['required']; $i <= count($params); ++$i) {
                $return = $op['result'] === 'void' ? 'void' : '[[nodiscard]] scpp::' . $op['result'];
                $decl .= "$return $native(" . implode(', ', array_slice($params, 0, $i)) . ");\n";
            }
            $files['public/' . $op['header']] = moduleHeaderBody($op['includes'], 'scpp::' . resourceNamespace($module), $decl);
            $bridge .= includeHeader($op['header']);
        }
        foreach ($catalog['hashes'] as $hash) {
            $header = $hash['header'];
            [$decl, $impl] = renderHashTypes($plan, [$hash], false);
            $files['public/' . $header] = BANNER . "#pragma once\n"
                . includeHeader($catalog['types'][$hash['value']]) . includeHeader($plan['hashes']['header']) . $decl;
            $defs .= includeHeader($header) . includeHeader('scpp/detail/hash_storage.hpp') . $impl;
        }
        if ($module === 'boxed_php') continue;
        $prefix = $module === 'filesystem' ? 'filesystem_locks' : $module;
        $files["private/{$prefix}_provider.hpp"] = "#pragma once\n" . $bridge;
        $files["private/{$prefix}_values.hpp"] = includeHeader('carrier_semantics.hpp') . $defs;
    }
}

function compilerResourceCases(?array $runtime, array $types): array {
    $cases = [];
    foreach ($runtime['resource_modules'] ?? [] as $module => $catalog) {
        $namespace = resourceNamespace($module);
        $types['void'] = 'void';
        $groups = [];
        foreach ($catalog['ops'] as $native => $op) {
            $args = array_map(fn($t) => "type_{$types[$t]}::instance()", $op['params']);
            foreach ($op['surfaces'] as $key) {
                $name = substr($key, strrpos($key, ':') + 1);
                $member = str_starts_with($key, 'php:') && !str_starts_with($key, 'php:func:') && !str_starts_with($key, 'php:new:') ? ', free_receiver: true' : '';
                if ($op['mutable']) $member .= ", reference_mask: {$op['mutable']}";
                if ($op['freshOwner']) $member .= ', fresh_owner: true';
                if (!$op['retainsReceiver'] && str_starts_with($member, ', free_receiver: true')) $member .= ', retains_receiver: false';
                if ($op['retainsSlots']) {
                    $accepted = array_map(fn($t) => "type_{$types[$t]}::class => true", $op['retainsSlots']);
                    $member .= ', retained_slot_types: [' . implode(', ', $accepted) . ']';
                }
                if ($op['borrowedLocal'] !== null) $member .= ", borrowed_local: {$op['borrowedLocal']}";
                if ($op['valueTail']) {
                    $accepted = array_map(fn($t) => "type_{$types[$t]}::class => true", $op['valueTail']);
                    $member .= ', value_tail_types: [' . implode(', ', $accepted) . ']';
                }
                $require = $module === 'boxed_php' ? '' : ", required_module: 'runtime-$module', service_name: '$module:$native'";
                $call = "new runtime_function('$name', [" . implode(', ', $args) . "], type_{$types[$op['result']]}::instance(), '::scpp::$namespace::$native', '{$op['header']}', required_parameters: {$op['required']}, const_reference_mask: {$op['mask']}$require$member)";
                $groups[$key][] = [$op, $call];
            }
        }
        foreach ($groups as $key => $rows) {
            [[$op,$call]] = $rows;
            if (count($rows) > 1) {
                $variants = [];
                $index = $op['dispatch'];
                $arity = count($op['params']);
                foreach ($rows as [$row,$binding]) {
                    requireThat($index !== null && $index === $row['dispatch'] && $arity === count($row['params']) && $arity === $row['required'], 'Incompatible module overloads');
                    $type = $types[$row['params'][$index]];
                    requireThat(!isset($variants[$type]), 'Duplicate module overload');
                    $variants[$type] = "type_$type::class => $binding";
                }
                $context = isset($variants['vector_string']) ? ", list_context: type_vector_string::instance()" : '';
                $call = "new runtime_overloads([$arity => [" . implode(', ', $variants) . "]], argument_index: $index$context, required_module: 'runtime-$module')";
            }
            $cases[] = "\t\t\t'$key' => \$bindings[\$key] ??= $call,";
        }
    }
    return $cases;
}
