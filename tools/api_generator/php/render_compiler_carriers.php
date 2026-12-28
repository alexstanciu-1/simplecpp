<?php
declare(strict_types=1);
namespace Scpp\Api;

/** Generate all carrier families through one payload/export path; inactive or unpublished payloads stay unavailable. */
function compilerCarrierTypes(?array $runtime, array $definitions, ?object $policy): array {
    $writes = [];
    if ($policy !== null) {
        fields($policy, ['flavor', 'operands', 'strategies', 'alternate', 'write_back']);
        literals($policy, ['flavor' => 'php', 'operands' => 'operand_participation',
            'alternate' => 'checked_extraction', 'write_back' => 'wrap_after_scalar_operation']);
        $writes = array_flip(names(at($policy, 'strategies')));
        requireThat(!array_diff(array_keys($writes), ['integer', 'floating', 'string']), 'Unsupported nullable write strategy');
    }
    $code = "<?php\ndeclare(strict_types=1);\nnamespace scpp\\compiler;\n\n// Generated from validated runtime publication. Do not edit.\n";
    $payloads = [];
    foreach ($definitions as $identity => $definition) {
        $payloads[$identity] = ['class' => 'type_' . $definition['class']];
    }
    foreach ($runtime['vectors'] ?? [] as $vector) {
        if (isset($definitions[$vector['element']])) $payloads[$vector['name']] = ['class' => 'type_' . $vector['name']];
    }
    if (isset($runtime['boxed_dispatch'])) {
        foreach ($runtime['boxed']['families'] as $box) $payloads[$box['name']] = ['class' => 'type_' . $box['name']];
    }
    if ($runtime['private_boxed_json_probe'] ?? false) {
        $payloads['mixed'] = ['class' => 'type_mixed'];
        $payloads['dynamic'] = ['class' => 'type_dynamic'];
    }
    foreach ([...($runtime['hash_carriers'] ?? []), ...($runtime['regex_carriers'] ?? [])] as $carrier) {
        $payloads[$carrier['payload']] = ['class' => 'type_' . $carrier['payload']];
    }
    $cases = [];
    $literals = [];
    $typeNames = [];
    $collectionHeaders = [];
    $collections = array_fill_keys(array_merge(array_column($runtime['vectors'] ?? [], 'name'),
        array_column($runtime['hashes']['specializations'] ?? [], 'name')), true);
    foreach ($runtime['carrier_sentinels'] ?? [] as $state => $sentinel) {
        $class = 'type_' . $sentinel['literal'];
        $name = var_export($sentinel['literal'], true);
        $stateValue = var_export($state, true);
        $code .= "\n/** Explicit carrier alternate-state token; never an ordinary boolean payload. */\nfinal class $class extends carrier_sentinel_type_definition\n{\n"
            . "\tprivate static ?self \$instance = null;\n\tprivate function __construct() { parent::__construct($name, $stateValue); }\n"
            . "\tpublic static function instance(): self { return self::\$instance ??= new self(); }\n}\n";
        $literals[] = "\t\t\t$name => $class::instance(),";
    }
    foreach ([...($runtime['carriers'] ?? []), ...($runtime['hash_carriers'] ?? []), ...($runtime['json_carriers'] ?? []), ...($runtime['regex_carriers'] ?? []), ...($runtime['resource_carriers'] ?? [])] as $carrier) {
        $payload = $payloads[$carrier['payload']] ?? null;
        if ($payload === null) continue;
        $export = isset($carrier['header']) ? ['symbol' => 'scpp::' . $carrier['name']] : typeExport($runtime['submodules'], $carrier['name']);
        $class = 'type_' . $carrier['name'];
        $typeNames[$carrier['family'] . '<' . $carrier['payload'] . '>'] = $typeNames[$carrier['name']] = $carrier['name'];
        $sentinelCases = [];
        foreach ($runtime['carrier_sentinels'] ?? [] as $state => $sentinel) {
            if (array_key_exists($state, $carrier['states'])) {
                $sentinelCases[] = "\t\t\t" . var_export($state, true) . ' => ' . var_export($sentinel['factory'], true) . ',';
            }
        }
        $valuePresence = $carrier['presence']['value'];
        $hasTrueState = array_key_exists('true', $carrier['states']);
        $truePresence = $hasTrueState ? 'carrier.' . $carrier['presence']['true'] . '()' : 'false';
        $presenceExpression = $hasTrueState
            ? "'([&]() { const auto &carrier = ' . \$value . '; return carrier.{$valuePresence}() || {$truePresence}; }())'"
            : "'(' . \$value . ').{$valuePresence}()'";
        // Published nullable carriers use the generated owning lifecycle for every admitted payload.
        // Their storage contract is independent of the collection that consumes it.
        $nullable = $carrier['family'] === 'nullable';
        $strategy = $definitions[$carrier['payload']]['strategy'] ?? null;
        $presence = $nullable && in_array($strategy, ['integer', 'floating', 'boolean', 'string'], true);
        $storable = $nullable && $carrier['lifecycle'] === 'owned_copy_move_resets_source_to_default';
        if ($nullable && isset($collections[$carrier['payload']])) {
            requireThat($storable && $carrier['payload_access'] === 'value' && $valuePresence === 'has_value'
                && count($carrier['states']) === 2 && array_key_exists('empty', $carrier['states'])
                && !$sentinelCases && !$hasTrueState && $export['symbol'] === 'scpp::' . $carrier['name'],
                'Unsupported published optional collection contract');
            $storage = $carrier['name'];
            $collectionHeaders[$storage] = $carrier['header'] ?? providerHeader($runtime['submodules'], $export['provider']);
            $field = var_export($carrier['instance_field'], true);
            $same = var_export($carrier['homogeneous_coalescing'] ?? false, true);
            $implicit = var_export($carrier['extraction'] === 'implicit_checked_one_layer_value_copy', true);
            $cases['nullable'][] = "\t\t\t" . $payload['class'] . "::instance() => published_collection_optional::of(\$element, '$storage', $field, $same, $implicit),";
            continue;
        }
        $code .= strtr(readFile(__DIR__ . '/../templates/carriers/carrier_type.php.tpl'), [
            '@ordinary_presence@' => $presence ? ' implements ordinary_presence_type' : '',
            '@storage_traits@' => ($storable && isset($writes[$strategy]) ? "\tuse writable_nullable_payload;\n" : '')
                . (($carrier['homogeneous_coalescing'] ?? false) ? "\tuse homogeneous_coalescing;\n" : '')
                . (($carrier['checked_payload_operators'] ?? false) ? "\tuse checked_payload_operators;\n" : '')
                . ($storable && isset($runtime['vectors']) ? "\tuse collection_specializations;\n" : '')
                . ($storable ? "\tuse concrete_value_storage;\n\n" : ''),
            '@instance_field@' => $carrier['instance_field'] ? 'true' : 'false',
            '@sentinel_cases@' => implode("\n", $sentinelCases),
            '@presence_expression@' => $presenceExpression,
            '@encoding@' => isset($runtime['structural_encoder'][$carrier['name']])
                ? "\n\tpublic function structural_encoding(): ?encoding_shape { return encoding_shape::leaf; }\n" : '',
            '@presence@' => $valuePresence,
            '@true_presence@' => $truePresence,
            '@dispatch_label_type@' => in_array($carrier['family'], ['nullable', 'result'], true) ? '$this->payload_type' : '$this',
            '@coalesce@' => $carrier['family'] === 'nullable' && count($carrier['states']) === 2 && array_key_exists('value', $carrier['states']) && array_key_exists('empty', $carrier['states']) ? 'true' : 'false',
            '@base@' => $carrier['family'] === 'nullable' ? 'nullable_type_definition' : 'result_type_definition',
            '@implicit@' => $carrier['extraction'] === 'implicit_checked_one_layer_value_copy' ? 'true' : 'false',
            '@access@' => $carrier['payload_access'],
            '@class@' => $class, '@family@' => var_export($carrier['family'], true),
            '@payload@' => $payload['class'], '@cpp@' => var_export($export['symbol'], true),
            '@header@' => ($carrier['header'] ?? null) === '' ? '' : var_export($carrier['header'] ?? providerHeader($runtime['submodules'], $export['provider']), true),
        ]);
        $cases[$carrier['family']][] = "\t\t\t" . $payload['class'] . "::instance() => $class::instance(),";
    }
    return [$code, $cases, $literals, $typeNames, $collectionHeaders];
}

/** Publish shared operand participation and the equality group that consumes it. */
function compilerPeerEquality(mixed $carriers, array $promotions, array $binary, bool $checkedPayloadOperators = false): string {
    $template = readFile(__DIR__ . '/../templates/carriers/peer_equality.php.tpl');
    $rule = $carriers->peer_equality ?? null;
    $participation = $carriers->operand_participation ?? null;
    $published = [];
    if ($participation !== null) {
        fields($participation, ['families', 'carrier', 'plain']);
        literals($participation, ['carrier' => 'payload_type', 'plain' => 'own_type']);
        foreach (names(at($participation, 'families')) as $name) {
            requireThat(isset(CARRIER_FAMILIES[$name]), 'Unknown carrier family: ' . $name);
            $published[] = var_export($name, true);
        }
    }
    $projection = "\treturn \$type->operand_payload();";
    if (count($published) !== count(CARRIER_FAMILIES)) {
        $families = implode(', ', $published);
        $checked = $checkedPayloadOperators ? ' && !$type->checked_payload_operators()' : '';
        $projection = "\tif (\$type instanceof carrier_type_definition && !in_array(\$type->family, [$families], true)$checked) return null;\n" . $projection;
    }
    $template = str_replace('@projection@', $projection, $template);
    if ($rule === null) return str_replace('@dispatch@', "\treturn null;", $template);
    requireThat($published !== [], 'Equality requires published carrier operands');
    fields($rule, ['flavor', 'operands', 'payloads', 'evaluation', 'states', 'operators', 'result_observations']);
    literals($rule, ['operands' => 'operand_participation',
        'evaluation' => 'snapshot_left_then_right', 'states' => 'match_alternate_state']);
    $flavor = textValue(at($rule, 'flavor'));
    requireThat(in_array($flavor, ['php', 'cpp', 'js', 'python'], true), 'Unknown peer equality flavor');
    $arms = [];
    $operators = fields(at($rule, 'operators'), ['equal', 'identical']);
    foreach ($operators as $positive => $inverse) {
        requireThat($inverse === 'not_' . $positive, 'Invalid inverse equality operator');
        $arms[$positive] = "\t\tbinary_operator::$positive, binary_operator::$inverse => binary_operator::$positive,";
    }
    requireThat($arms !== [], 'Empty peer equality rule');
    ksort($arms, SORT_STRING);
    $mixed = compilerMixedPeerBindings(at($rule, 'payloads'), $operators, $promotions, $binary);
    $observations = '';
    if (isset($rule->result_observations)) {
        $obs = $rule->result_observations;
        fields($obs, ['families', 'strict_null']);
        literals($obs, ['strict_null' => 'active_value']);
        $resultFamilies = names(at($obs, 'families'));
        $protocols = array_diff(array_keys(CARRIER_FAMILIES), ['nullable']);
        requireThat(array_diff($resultFamilies, $protocols) === [], 'Null comparison requires result families');
        $families = array_intersect($published, array_map(static fn($f) => var_export($f, true), $resultFamilies));
        $list = implode(', ', $families);
        $observe = count($families) === count($protocols) ? '$carrier->result_protocol() !== null'
            : "\$carrier instanceof carrier_type_definition && in_array(\$carrier->family, [$list], true)";
        $observations = "\t\$carrier = \$left instanceof carrier_type_definition ? \$left : \$right;\n"
            . "\tif ($observe) {\n"
            . "\t\t\$peer = \$carrier === \$left ? \$right : \$left;\n"
            . "\t\tif (\$peer === type_null::instance()) return new prepared_peer_equality(\$comparator, type_bool::instance(), observation: result_observation::null_payload);\n\t}\n";
    }
    $dispatch = "\tif (\$flavor !== flavor::$flavor) return null;\n"
        . "\t\$comparator = match (\$operator) {\n" . implode("\n", $arms) . "\n\t\tdefault => null,\n\t};\n"
        . "\tif (\$comparator === null) return null;\n"
        . $observations
        . "\t\$left = carrier_operand_payload(\$left);\n\t\$right = carrier_operand_payload(\$right);\n"
        . "\tif (\$left !== null && \$left === \$right) return new prepared_peer_equality(\$comparator, \$left);\n"
        . implode("\n", $mixed) . "\n\treturn null;";
    return str_replace('@dispatch@', $dispatch, $template);
}

/** Emit carrier payload recipes from the same normalized scalar plans used by plain comparisons. */
function compilerMixedPeerBindings(mixed $payloads, array $operators, array $promotions, array $binary): array {
    fields($payloads, ['matching_types', 'scalar_pairs']);
    literals($payloads, ['matching_types' => true]);
    literals($payloads, ['scalar_pairs' => 'admitted_scalar_comparisons']);
    $mixed = [];
    if (isset($operators['identical'])) {
        $strict = false;
        foreach ($binary as $bindings) {
            if (!isset($bindings['identical']['identity_peers'])) continue;
            requireThat($bindings['identical']['different_result'] === false, 'Unsupported scalar identity policy');
            $strict = true;
        }
        if ($strict) {
            $mixed[] = "\tif (\$comparator === binary_operator::identical && \$left !== null && \$right !== null\n"
                . "\t\t&& type_registry::strict_scalar_identity_peer(\$left)\n"
                . "\t\t&& \$left->binary_result(\$operator, \$right) === type_bool::instance()) return new prepared_peer_equality(\$comparator, null);";
        }
    }
    $selected = array_merge(array_keys($operators), array_values($operators));
    $grouped = false;
    foreach ($promotions as $rows) foreach ($rows as $row) {
        if (!array_intersect($row['operators'], $selected)) continue;
        requireThat($row['result'] === 'bool_t', 'Peer comparison must return bool');
        $grouped = true;
    }
    if ($grouped) {
        array_unshift($mixed, <<<'PHP'
	if ($comparator === binary_operator::equal && $left !== null && $right !== null) {
		$execution = type_registry::numeric_promotion($left, $right, $operator, false, $lc, $rc);
		if ($execution !== null) return new prepared_peer_equality($comparator, $execution, $lc, $rc);
	}
PHP);
    }
    return $mixed;
}
