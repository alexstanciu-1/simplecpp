<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/sdk_plan.php';

/** Publish only the configured cell declarations. The installed collection library owns the containers.
 * @return list<string>
 */
function publish_regex_cells(string $dir, string $root): array
{
    [$plan] = sdk_runtime_plan($root);
    $records = $plan['regex_records'] ?? [];
    if (!$records) return [];
    $header = $plan['regex_mode_publication']['header'];
    $keys = [];
    foreach ($records as $name => $record) {
        if ($record['header'] !== $header) throw new \RuntimeException('Inconsistent capture cell header');
        $keys[] = "type:$name";
    }
    $bytes = "#pragma once\n#include <scpp/carriers.hpp>\n" . \Scpp\Api\renderRegexCells($plan);
    if (!is_dir(dirname("$dir/$header"))) mkdir(dirname("$dir/$header"), 0777, true);
    Library_Build::write("$dir/$header", $bytes);
    return $keys;
}

/** Select only the arities published for this provider symbol and operand.
 * @return list<string>
 */
function sdk_regex_overloads(array $plan, string $name, ?string $operand = null): array
{
    $function = $plan['regex']['functions'][$name];
    $key = "php:func:{$function['overload']}";
    $group = runtime_functions::resolve($key);
    if (!$group instanceof runtime_overloads) throw new \RuntimeException("Missing capture overload $key");
    $keys = [];
    foreach ($group->by_arity as $arity => $variants) {
        foreach ($variants as $variant) {
            if ($variant->symbol !== "::scpp::regex::$name") continue;
            $selector = $variant->parameters[$group->argument_index]->name;
            if ($operand === null || $operand === $selector) $keys[] = "overload:$arity:$selector:$key";
        }
    }
    if (!$keys) throw new \RuntimeException("Missing capture signature $name");
    return $keys;
}

/**
 * Follow the same generated capture bindings as the ordinary PCRE2 archive.
 * Publish a selector only when the configured compiler exposes this exact row.
 * @param array<string,string> $bridges
 */
function sdk_regex_bindings(string $root, array &$bridges): string
{
    [$plan, $metadata] = sdk_runtime_plan($root);
    $code = '';
    $modes = $plan['regex_mode_bindings'] ?? [];
    foreach ($metadata->regex->capture_operations as $name => [$order, $keys]) {
        if (isset($plan['regex']['functions'][$name])) {
            $modes[$name] = compact('order', 'keys') + ['cell'=>'string', 'flags'=>0];
        }
    }
    foreach ($modes as $name => $mode) {
        $symbol = "scpp_sdk_$name";
        foreach (sdk_regex_overloads($plan, $name) as $overload) $bridges[$overload] = $symbol;
        $cell = $mode['cell'];
        $flags = $mode['flags'];
        $named = $mode['keys'] === 'named';
        $order = str_replace('fixed_', '', $mode['order']);
        $single = $order === 'single';
        $columns = $named && $order === 'columns';
        $layout = $single ? '' : ', const void* layout';
        $map = $named && ($single || $columns);
        $dest = $map ? 'void* k, void* v, void* h, void* b' : 'void* dest';
        $row = $named ? "scpp::sdk_detail::staged_map<scpp::$cell, scpp::string>" : 'column';
        $body = match (true) {
            $single => 'row output;',
            $columns => 'scpp::sdk_detail::staged_map<column, scpp::string> output; capture_table adapted(layout);',
            default => 'capture_table output(layout);',
        };
        $actual = str_starts_with($mode['order'], 'fixed_') ? "(flags | $flags)" : 'flags';
        $deliver = match (true) {
            $columns => 'output.replace_columns(k, v, h, b, adapted);',
            $map => 'output.replace(k, v, h, b);',
            $single => 'output.replace(dest);',
            default => 'output.publish(dest, result.has_value());',
        };
        $validate = $flags ? '' : match (true) {
            $columns => 'if (flags != 0 && flags != 1) throw scpp::ValueError("preg_match_all named columns require PREG_PATTERN_ORDER");',
            $named && !$single => 'if (flags != 2) throw scpp::ValueError("preg_match_all named rows require PREG_SET_ORDER");',
            $single => 'validate_match_flags(flags, false);',
            default => 'validate_match_flags(flags, true);',
        };
        $keyed = $named ? 'true' : 'false';
        $code .= <<<CPP

extern "C" void $symbol(void* present, void* payload, const void* pattern, const void* subject,
    $dest, scpp::int64 flags, scpp::int64 offset$layout) {
    using namespace scpp::regex;
    using column = scpp::sdk_detail::staged_rows<scpp::$cell>;
    using row = $row;
    $validate
    $body
    auto result = collect_flagged<capture_order::$order, $keyed, $flags, scpp::$cell, row, column>(
        input_text(pattern), input_text(subject), output, $actual, offset);
    $deliver
    publish_match_count(present, payload, result);
}

CPP;
    }
    if (isset($plan['regex']['functions']['preg_split_offsets'])) {
        $bridges['php:func:preg_split_offsets'] = 'scpp_regex_split_offsets';
        $code .= <<<CPP

extern "C" void scpp_regex_split_offsets(void* present, void* output, void*, const void* pattern,
    const void* subject, scpp::int64 limit, scpp::int64 flags) {
    validate_limit(limit);
    scpp::sdk_detail::staged_rows<scpp::regex_offset_capture> fields;
    fields.finish(present, output, scpp::regex::collect_split(fields, input_text(pattern), input_text(subject),
        limit, flags, [](scpp::string field, scpp::int64 start) { return scpp::regex_offset_capture{std::move(field), start}; }));
}
CPP;
    }
    return $code;
}
