<?php
declare(strict_types=1);
namespace Scpp\Api;

/** Withdraw one permission from one active representation at a time. */
function checkIntegerGuarantees(object $metadata, array $facts): void {
    $metadata = compilerProviderMetadata($metadata);
    $types = registry($metadata, $facts);
    $definitions = compilerTypePlan($metadata, $facts, $types);
    $wordProvider = $metadata->source_types->int;
    $compiler = $metadata->compiler = compilerFamilyPlan($metadata, $definitions, $types);
    $strings = $metadata->string->operations;
    $comparisons = compilerComparisonPlan($compiler, $definitions, $strings);
    $binary = compilerBinaryPlan($compiler, $definitions, $comparisons, $types, $strings);
    $conversions = compilerConversionPlan($metadata, $definitions, $types, $facts);
    $promotions = compilerPromotionPlan($compiler, $conversions, $definitions, $binary);
    $unary = compilerUnaryPlan($compiler, $definitions);
    $updates = compilerUpdatePlan($compiler, $definitions);
    $conditions = compilerConditionPlan($compiler, $definitions);
    $inputs = compact('compiler', 'definitions', 'binary', 'promotions', 'unary', 'updates', 'conditions', 'wordProvider');
    $full = compilerIntegerGuarantees(...$inputs);
    foreach (['same', 'left', 'right'] as $side) {
        [$plain, $compound] = $full[$side];
        foreach (['add', 'subtract', 'multiply', 'divide', 'remainder', 'bit_and', 'bit_or', 'bit_xor'] as $op) {
            $result = $side === 'same' ? 'binder' : 'word';
            requireThat($plain[$op] === $result && $compound[$op] === $result, "Wrong $side arithmetic: $op");
        }
        foreach (['shift_left', 'shift_right'] as $op) {
            $result = $side === 'right' ? 'word' : 'binder';
            requireThat($plain[$op] === $result && $compound[$op] === $result, "Wrong $side shift: $op");
        }
        foreach (['equal', 'not_equal', 'less', 'less_equal', 'greater', 'greater_equal', 'identical', 'not_identical'] as $op) {
            requireThat($plain[$op] === 'boolean' && !isset($compound[$op]), "Wrong $side comparison: $op");
        }
        requireThat($plain['compare'] === 'word' && !isset($compound['compare'])
            && $plain['power'] === 'word' && $compound['power'] === 'word', "Wrong $side compare or power");
    }
    requireThat($full['condition'] && count($full['unary']) === 3 && count($full['updates']) === 2,
        'Incomplete unary, update or condition evidence');

    // Keep an unrelated transport definition out of the arithmetic intersection.
    $probe = $inputs;
    $probe['definitions']['uint64'] = ['strategy' => 'transport'];
    requireThat(compilerIntegerGuarantees(...$probe) === $full, 'Transport-only provider changed Integer');

    foreach (['int8', 'int16', 'int32', 'int64', 'uint8', 'uint16', 'uint32'] as $name) {
        foreach (['unary', 'updates'] as $family) {
            foreach ($full[$family] as $operator) {
                $probe = $inputs;
                $probe[$family][$name] = array_values(array_diff($probe[$family][$name], [$operator]));
                $expected = $full;
                $expected[$family] = array_values(array_diff($expected[$family], [$operator]));
                requireThat(compilerIntegerGuarantees(...$probe) === $expected, "Lost independence of $name $operator");
            }
        }
        $probe = $inputs;
        unset($probe['conditions'][$name]);
        $expected = $full;
        $expected['condition'] = false;
        requireThat(compilerIntegerGuarantees(...$probe) === $expected, "Missing condition grant ignored: $name");
    }

    // Compound assignment checks the destination before promotion. Removing
    // uint16 multiplication also removes T *= word, while both mixed products
    // and word *= T retain their independent permissions.
    $probe = $inputs;
    unset($probe['binary']['uint16']['multiply']);
    $expected = $full;
    unset($expected['same'][0]['multiply'], $expected['same'][1]['multiply'], $expected['left'][1]['multiply']);
    requireThat(compilerIntegerGuarantees(...$probe) === $expected, 'Incorrect multiplication guarantees after removing the uint16 operation');
    unset($probe['definitions']['uint16']);
    requireThat(compilerIntegerGuarantees(...$probe) === $full, 'Inactive provider constrained Integer');

    // Shift counts are directional. Missing byte counts for a word on
    // the left must not affect a byte shifted by a word or by itself.
    $probe = $inputs;
    $counts = &$probe['binary'][$wordProvider]['shift_left']['counts'];
    $counts = array_values(array_diff($counts, ['uint8']));
    unset($counts);
    $expected = $full;
    unset($expected['right'][0]['shift_left'], $expected['right'][1]['shift_left']);
    requireThat(compilerIntegerGuarantees(...$probe) === $expected, 'Shift count grant leaked across directions');

    // A single missing promotion affects only its orientation. Withdrawing
    // write-back alone must retain that orientation's ordinary operation.
    foreach (['left' => ['uint8', $wordProvider], 'right' => [$wordProvider, 'uint8']] as $side => [$left, $right]) {
        foreach ([false, true] as $writeOnly) {
            $probe = $inputs;
            foreach ($probe['promotions'][$left] as &$row) {
                if ($row['right'] !== $right) continue;
                if (!$writeOnly) $row['operators'] = array_values(array_diff($row['operators'], ['subtract']));
                $row['compound_operators'] = array_values(array_diff($row['compound_operators'], ['subtract']));
            }
            unset($row);
            $expected = $full;
            if (!$writeOnly) unset($expected[$side][0]['subtract']);
            unset($expected[$side][1]['subtract']);
            requireThat(compilerIntegerGuarantees(...$probe) === $expected, "Promotion direction lost: $side");
        }
    }
}
