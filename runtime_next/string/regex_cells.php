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

/**
 * Follow the same generated capture bindings as the ordinary PCRE2 archive.
 * Publish a selector only when the configured compiler exposes this exact row.
 * @param array<string,string> $bridges
 */
function sdk_regex_bindings(string $root, array &$bridges): string
{
    [$plan] = sdk_runtime_plan($root);
    $code = '';
    foreach ($plan['regex_mode_bindings'] ?? [] as $name => $mode) {
        if ($mode['keys'] !== 'numbered') continue;
        $function = $plan['regex']['functions'][$name];
        $key = "php:func:{$function['overload']}";
        $group = runtime_functions::resolve($key);
        if (!$group instanceof runtime_overloads) throw new \RuntimeException("Missing capture overload $key");
        $symbol = "scpp_sdk_$name";
        $found = false;
        foreach ($group->by_arity as $arity => $variants) {
            foreach ($variants as $variant) {
                if ($variant->symbol !== "::scpp::regex::$name") continue;
                $selector = $variant->parameters[$group->argument_index]->name;
                $bridges["overload:$arity:$selector:$key"] = $symbol;
                $found = true;
            }
        }
        if (!$found) throw new \RuntimeException("Missing capture signature $name");
        $cell = $mode['cell'];
        $flags = $mode['flags'];
        $single = $mode['order'] === 'single';
        $layout = $single ? '' : ', const void* layout';
        $body = $single ? 'row output;' : 'capture_table output(layout);';
        $order = $single ? 'single' : 'both';
        $actual = str_starts_with($mode['order'], 'fixed_') ? "(flags | $flags)" : 'flags';
        $deliver = $single ? 'output.replace(dest);' : 'output.publish(dest, result.has_value());';
        $code .= <<<CPP

extern "C" void $symbol(void* present, void* payload, const void* pattern, const void* subject,
    void* dest, scpp::int64 flags, scpp::int64 offset$layout) {
    using namespace scpp::regex;
    using row = scpp::sdk_detail::staged_rows<scpp::$cell>;
    $body
    auto result = collect_flagged<capture_order::$order, false, $flags, scpp::$cell, row, row>(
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
