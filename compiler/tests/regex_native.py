"""Compile both regex result shapes and check module removal/recovery through the native bundle."""
from source_suffix import source_suffix
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

from app_namespace_native import artifacts, invoke
from extends_native import source_edit

root = Path(__file__).resolve().parents[2]

driver = r'''
require $argv[1];
$p = new scpp\compiler\Incremental_Project($argv[2], $argv[3], new scpp\compiler\entry_target(31), $argv[4]);
while (fgets(STDIN) !== false) {
    try { $r = $p->run(); } catch (Throwable $e) { $r = ['error'=>$e->getMessage()]; }
    echo json_encode($r, JSON_THROW_ON_ERROR), "\n";
}
'''


def fixture(flavor):
    statements = []
    def local(name, type_name, expr):
        declarations = {'php': f'${name} {type_name}', 'cpp': f'{type_name} {name}', 'js': f'let {name}: {type_name}'}
        statements.append(declarations[flavor] + ' = ' + expr + ';')
        return ('$' if flavor == 'php' else '') + name

    statements.append('if (string_grapheme_count("A🇷🇴B") !== 3 || string_grapheme_slice("A🇷🇴B", 1, 1) !== "🇷🇴") { return 99; }')
    for name, pattern, subject, expected in [
        ('hit', '/(a)(b)/i', 'xABy', 1), ('miss', '/c/', 'ab', 0),
        ('nul', '/a\\0b/', 'xa\\0by', 1), ('pastnul', '/b$/', 'a\\0b', 1),
        ('emptyMatch', '//', '', 1), ('paired', '{a{2}}', 'aa', 1),
        ('escaped', '/a\\\\/b/', 'a/b', 1), ('invalid', '/[/', 'a', None),
        ('modifier', '/a/q', 'a', None), ('badUtf', '/./u', None, None),
    ]:
        text = f'"{subject}"' if subject is not None else 'string_byte_from_int(255)'
        args = f'("{pattern}", {text})'
        for function, scalar, result in [('regex_test', 'bool', 'result<bool>')] + (
                [('preg_match', 'int', 'result_or_false<int>')] if flavor == 'php' else []):
            key = name + function
            owner = local(key, result, function + args)
            if expected is None:
                statements.append(f'if (is_success({owner})) {{ return 2; }}')
            else:
                statements.append(f'if (!is_success({owner})) {{ return 3; }}')
                value = local(key + 'Value', scalar, owner)
                want = str(expected) if scalar == 'int' else ('true' if expected else 'false')
                statements.append(f'if ({value} !== {want}) {{ return 4; }}')
    for prefix in (['regex', 'preg'] if flavor == 'php' else ['regex']):
        local(prefix + 'Jit', 'bool', prefix + '_jit_available()')
        for suffix, args, expected in [('Plain', '"a.b/"', r'a\\.b/'), ('Delimited', '"a.b/", "/"', r'a\\.b\\/')]:
            value = local(prefix + suffix, 'string', f'{prefix}_quote({args})')
            statements.append(f'if ({value} !== "{expected}") {{ return 8; }}')
    if flavor == 'php':
        statements.append(r'''
$literal string = preg_replace("/(a)/", "$1!", "aa", 1);
if ($literal !== "a!a") { return 44; }
$mark string = "!";
$format function<string(vector<string>)> = fn($row) => $row[0] . $mark;
$rewritten string = regex_replace_callback("/a/", $format, "aa", 1);
if ($rewritten !== "a!a") { return 36; }
$rules hash<function<string(vector<string>)>,string> = ["/a/" => $format, "/!/" => fn($row) => "b"];
if (!(take($rewritten) = regex_replace_callback_array($rules, "aa", 1))) { return 211; }
if ($rewritten !== "aba") { return 37; }
$render function<string(mixed)> = fn($row) => (string)$row[1];
if (!(take($rewritten) = preg_replace_callback("/(a)b/", $render, "ab"))) { return 211; }
if ($rewritten !== "a") { return 38; }
$phpRules hash<function<string(mixed)>,string> = ["/(a)b/" => $render];
if (!(take($rewritten) = preg_replace_callback_array($phpRules, "abab"))) { return 211; }
if ($rewritten !== "aa") { return 39; }
if (!(take($rewritten) = regex_replace_callback("/(?:|a)/", fn($row) => "$1", "a"))) { return 211; }
if ($rewritten !== "$1$1$1") { return 40; }
$throwing function<string(vector<string>)> = function(vector<string> $row):string { throw new Exception("callback"); };
$caught bool = false;
try { regex_replace_callback("/a/", $throwing, "a"); } catch (Exception $failure) {
    $caught = $failure->get_message() === "callback";
}
if (!$caught) { return 41; }
$identity function<string(mixed)> = fn($row) => (string)$row[0];
$stopOnB function<string(mixed)> = function(mixed $row):string {
    if ((string)$row[0] === "b") { throw new Exception("stop"); }
    return (string)$row[0];
};
$nCalls int = 1;
if (!(take($rewritten) = preg_replace_callback("/a/", $identity, "aaa", $nCalls, $nCalls))) { return 211; }
if ($rewritten !== "aaa" || $nCalls !== 1) { return 137; }
$nCalls = 99;
if (!(take($rewritten) = preg_replace_callback("/z/", $identity, "aaa", -1, $nCalls))) { return 211; }
if ($rewritten !== "aaa" || $nCalls !== 0) { return 138; }
$nCalls = 99;
$callbackResult = preg_replace_callback("/[/", $identity, "aaa", -1, $nCalls);
if ($callbackResult !== false || $nCalls !== 0) { return 139; }
$hardPattern string = "/(*LIMIT_MATCH=20)a|(?:b+)+c/";
$hardSubject string = "abbbbbbbbbbbbbbbbd";
$nCalls = 99;
$hardFailure = preg_replace_callback($hardPattern, $identity, $hardSubject, -1, $nCalls);
if ($hardFailure !== false || $nCalls !== 1) { return 140; }
$nCalls = 99;
$caught = false;
try { preg_replace_callback("/./", $stopOnB, "ab", -1, $nCalls); }
catch (Exception $failure) { $caught = $failure->get_message() === "stop"; }
if (!$caught || $nCalls !== 2) { return 141; }
$steps hash<function<string(mixed)>,string> = ["/a/" => $identity, "/./" => $stopOnB];
$nCalls = 99;
$caught = false;
try { preg_replace_callback_array($steps, "ab", -1, $nCalls); }
catch (Exception $failure) { $caught = $failure->get_message() === "stop"; }
if (!$caught || $nCalls !== 99) { return 142; }
$nCalls = 1;
if (!(take($rewritten) = preg_replace_callback_array($steps, "aaa", $nCalls, $nCalls))) { return 211; }
if ($rewritten !== "aaa" || $nCalls !== 2) { return 143; }
$steps = ["/a/" => $identity, $hardPattern => $identity];
$nCalls = 99;
$tableFailure = preg_replace_callback_array($steps, $hardSubject, -1, $nCalls);
if ($tableFailure !== false || $nCalls !== 99) { return 144; }
$steps = ["/a/" => $identity, "/[/" => $identity];
$invalidTable = preg_replace_callback_array($steps, "a", -1, $nCalls);
if ($invalidTable !== false || $nCalls !== 99) { return 145; }
$steps = [];
if (!(take($rewritten) = preg_replace_callback_array($steps, "abc", -1, $nCalls))) { return 211; }
if ($rewritten !== "abc" || $nCalls !== 0) { return 146; }
$named hash<string,string> = regex_match_named("/(?<tag>a)/", "a");
if ($named["0"] !== "a" || $named["tag"] !== "a") { return 31; }
$rows vector<vector<string>> = regex_match_all("/(a)?b/", "bab");
$second vector<string> = $rows[1];
if (count($rows) !== 2 || $second[1] !== "a") { return 32; }
if (!(take($rows) = regex_match_all_pattern_order("/(a)?b/", "bab"))) { return 211; }
$second = $rows[1];
if ($second[0] !== "" || $second[1] !== "a") { return 33; }
$namedRows vector<hash<string,string>> = regex_match_all_named("/(?<tag>a)/", "aa", -1);
$named = $namedRows[0];
if (count($namedRows) !== 1 || $named["tag"] !== "a") { return 34; }
$nestedFail result_or_false<vector<vector<string>>> = regex_match_all("/[/", "");
if (is_success($nestedFail)) { return 35; }
$boxes mixed = ["p"=>"ax", "q"=>"xz", "r"=>"!"];
$kept result_or_false<mixed> = preg_grep("/x/", $boxes);
$values mixed = $kept;
if (count($values) !== 2 || (string)$values["q"] !== "xz") { return 21; }
$values["q"] = "updated";
$original mixed = $kept;
if ((string)$original["q"] !== "xz") { return 30; }
$numeric mixed = ["year"=>2026];
if (!(take($values) = preg_grep("/26$/", $numeric))) { return 211; }
if ((string)$values["year"] !== "2026") { return 43; }
if (!(take($values) = preg_filter("/x/", "x", $boxes, 1))) { return 211; }
if (count($values) !== 2 || (string)$values["p"] !== "ax") { return 22; }
$parts = preg_split("/,/", "", -1, PREG_SPLIT_NO_EMPTY);
if (!is_success($parts)) { return 23; }
$fields vector<string> = $parts;
if (count($fields) !== 0) { return 24; }
$badParts = preg_split("/[/", "");
if (is_success($badParts)) { return 25; }
if ((cli_argc() >= 5 && cli_argc() <= 9) || cli_argc() === 12) {
    $n int = 99;
    $never function<string(vector<regex_offset_capture>)> = function(vector<regex_offset_capture> $r):string {
        echo "invoked"; return "wrong";
    };
    try {
        if (cli_argc() === 12) { preg_replace_callback([], $never, "", -1, $n, 0); }
        if (cli_argc() === 5) { preg_replace_callback("/a/", $never, "a", -1, $n, PREG_UNMATCHED_AS_NULL); }
        if (cli_argc() === 6) {
            $emptyTable hash<function<string(vector<regex_offset_capture>)>,string> = [];
            preg_replace_callback_array($emptyTable, "", -1, $n, 0);
        }
        if (cli_argc() === 7) { preg_replace_callback_array([], "", -1, $n, 1); }
        if (cli_argc() === 9) {
            $one hash<function<string(vector<regex_offset_capture>)>,string> = ["/a/" => $never];
            preg_replace_callback_array($one, "a", -1, $n, PREG_UNMATCHED_AS_NULL);
        }
        if (cli_argc() === 8) { preg_replace_callback("/a/", $identity, "a", -1, $n, 1); }
    } finally { echo $n; }
    return 150;
}
if (cli_argc() === 10 || cli_argc() === 11) {
    $n int = 99;
    try {
        if (cli_argc() === 10) { preg_filter(["/x/", "/[/"], "!", "xx", -1, $n); }
        else { preg_filter(["/x/", "/(*LIMIT_MATCH=20)a|(?:b+)+c/"], ["a","!"], "xbbbbbbbbbbbbbbbbd", -1, $n); }
    } finally { echo $n; }
    return 198;
}
if (cli_argc() === 3) { preg_filter("/[/", "", "", 0); return 55; }
if (cli_argc() === 4) { preg_filter("/./u", "", string_byte_from_int(255)); return 56; }
if (cli_argc() > 1) { $missing vector<string> = $badParts; preg_grep("/./", $missing); return 45; }
$sourceRows vector<string> = preg_split("/,/", "drop,keepA,drop,keepB");
$rowsByIndex = preg_grep("/^keep/", $sourceRows);
$selected hash<string,int> = $rowsByIndex;
if (count($selected) !== 2 || $selected->has(0) || $selected[1] !== "keepA" || $selected[3] !== "keepB") { return 46; }
$emptyInput vector<string> = preg_split("/,/", "abc");
$noHits = preg_grep("/z/", $emptyInput);
if (!is_success($noHits)) { return 47; }
if (!(take($selected) = $noHits)) { return 211; }
if (count($selected) !== 0) { return 48; }
$emptyHits = preg_grep("/a/", $fields);
if (!is_success($emptyHits)) { return 49; }
if (!(take($selected) = $emptyHits)) { return 211; }
if (count($selected) !== 0) { return 50; }
$badPattern = preg_grep("/[/", $fields);
if (is_success($badPattern)) { return 51; }
$badUtfRows vector<string> = ["ok", string_byte_from_int(255)];
$badUtf = preg_grep("/./u", $badUtfRows);
if (is_success($badUtf)) { return 54; }
$filtered ?string = preg_filter("/x/", "", "x");
if (!isset($filtered) || $filtered !== "") { return 57; }
$filtered = preg_filter("/x/", "x", "x", 1);
if ($filtered !== "x") { return 58; }
$filtered = preg_filter("/x/", "", "other");
if ($filtered !== null) { return 59; }
$filtered = preg_filter("/x/", "!", "x", 0);
if ($filtered !== null) { return 60; }
$filterInput vector<string> = preg_split("/,/", "drop,x,skip,xx");
$filteredHits = preg_filter("/x/", "", $filterInput);
if (!(take($selected) = $filteredHits)) { return 211; }
if (count($selected) !== 2 || $selected[1] !== "" || $selected[3] !== "") { return 61; }
$noChanges = preg_filter("/x/", "!", $badUtfRows, 1);
if (!(take($selected) = $noChanges)) { return 211; }
if (count($selected) !== 0) { return 62; }
$badFilterUtf = preg_filter("/./u", "", $badUtfRows);
if (is_success($badFilterUtf)) { return 63; }
$pieces vector<string> = preg_split("/,/", "skip,xx");
$hits hash<string,int> = preg_grep("/x/", $pieces);
if (!(take($selected) = preg_filter("/x/", "!", $hits, 1))) { return 211; }
if (count($selected) !== 1 || $selected[1] !== "!x") { return 64; }
$badSelection = preg_filter("/[/", "", $selected);
if (is_success($badSelection)) { return 65; }
$words hash<string,string> = ["z" => "xx", "skip" => "a", "b" => "x"];
$byName hash<string,string> = preg_filter("/x/", "", $words, 1);
if (count($byName) !== 2 || $byName["z"] !== "x" || $byName["b"] !== "") { return 66; }
$order string = "";
foreach ($byName as $key => $word) { $order .= $key; }
if ($order !== "zb") { return 67; }
if (!(take($byName) = preg_filter("/missing/", "", $words))) { return 211; }
if (count($byName) !== 0) { return 68; }
$failedNames result_or_false<hash<string,string>> = preg_filter("/[/", "", $byName);
if (is_success($failedNames)) { return 69; }
$boxedFilter mixed = preg_filter("/x/", "", ["skip", "x"]);
if (count($boxedFilter) !== 1 || (string)$boxedFilter[1] !== "") { return 70; }
$boxedScalar mixed = "x";
if (!(take($boxedFilter) = preg_filter("/x/", "", $boxedScalar))) { return 211; }
if (count($boxedFilter) !== 0) { return 71; }
$badBox result_or_false<mixed> = preg_filter("/[/", "", $boxes);
if (is_success($badBox)) { return 72; }
$boxedAgain mixed = preg_grep("/x/", $original);
if ((string)$boxedAgain["p"] !== "ax") { return 52; }
$literalBox mixed = preg_grep("/keep/", ["drop", "keep"]);
if ((string)$literalBox[1] !== "keep") { return 53; }
$n int = preg_match_all("/(?<letter>a)/", "aa", $values);
$column mixed = $values["letter"];
if ($n !== 2 || (string)$column[1] !== "a") { return 26; }
if (!(take($n) = preg_match_all("/(?<letter>a)/", "aa", $values, PREG_SET_ORDER, -1))) { return 211; }
$column = $values[0];
if ($n !== 1 || (string)$column["letter"] !== "a") { return 27; }
if (!(take($n) = preg_match_all("/(a)?b/", "babb", $values, PREG_PATTERN_ORDER))) { return 211; }
$column = $values[1];
if (count($column) !== 3 || (string)$column[0] !== "" || (string)$column[1] !== "a" || (string)$column[2] !== "") { return 42; }
if (!(take($n) = preg_match("/(?<letter>a)/", "a", $values))) { return 211; }
if ($n !== 1 || (string)$values[0] !== "a" || (string)$values["letter"] !== "a") { return 28; }
$status result_or_false<int> = preg_match("/[/", "", $values);
if (is_success($status) || count($values) !== 0) { return 29; }
$numbered vector<string> = ["stale"];
if (!(take($n) = preg_match("/^$/", "", $numbered))) { return 211; }
if ($n !== 1 || count($numbered) !== 1 || $numbered[0] !== "") { return 73; }
if (!(take($n) = preg_match("/(?<first>a)?(b)(c)?/", "xb", $numbered, 0, -1))) { return 211; }
if ($n !== 1 || count($numbered) !== 3 || $numbered[0] !== "b" || $numbered[1] !== "" || $numbered[2] !== "b") { return 74; }
if (!(take($n) = preg_match("/x/", "", $numbered, 0))) { return 211; }
if ($n !== 0 || count($numbered) !== 0) { return 75; }
$numbered = ["stale"];
$badNumbered = preg_match("/[/", "", $numbered);
if ($badNumbered !== false || count($numbered) !== 0) { return 76; }
$matrix vector<vector<string>> = [];
if (!(take($n) = preg_match_all("/(a)?(b)(c)?/", "bab", $matrix))) { return 211; }
if ($n !== 2 || count($matrix) !== 4) { return 77; }
$columnText vector<string> = $matrix[1];
if (count($columnText) !== 2 || $columnText[0] !== "" || $columnText[1] !== "a") { return 78; }
$columnText = $matrix[3];
if (count($columnText) !== 2 || $columnText[0] !== "" || $columnText[1] !== "") { return 79; }
if (!(take($n) = preg_match_all("/(a)?(b)(c)?/", "", $matrix, PREG_PATTERN_ORDER))) { return 211; }
if ($n !== 0 || count($matrix) !== 4 || count($matrix[0]) !== 0 || count($matrix[3]) !== 0) { return 80; }
$orientation int = PREG_SET_ORDER;
if (!(take($n) = preg_match_all("/(a)?(b)(c)?/", "xb", $matrix, $orientation, -1))) { return 211; }
if ($n !== 1 || count($matrix) !== 1) { return 81; }
$columnText = $matrix[0];
if (count($columnText) !== 3 || $columnText[1] !== "" || $columnText[2] !== "b") { return 82; }
if (!(take($n) = preg_match_all("/x/", "", $matrix, $orientation))) { return 211; }
if ($n !== 0 || count($matrix) !== 0) { return 83; }
if (!(take($n) = preg_match_all("/^$/", "", $matrix))) { return 211; }
if ($n !== 1 || count($matrix) !== 1 || $matrix[0][0] !== "") { return 84; }
$badMatrix = preg_match_all("/./u", string_byte_from_int(255), $matrix);
if ($badMatrix !== false || count($matrix) !== 0) { return 85; }
$namedPattern string = "/(?<z>a)?(?<b>b)(?<tail>c)?/";
if (!(take($n) = preg_match($namedPattern, "b", $named))) { return 211; }
$order = "";
foreach ($named as $key => $value) { $order .= $key; }
if ($n !== 1 || $order !== "0z1b2" || $named["0"] !== "b" || $named["z"] !== "" || $named["2"] !== "b") { return 86; }
if (!(take($n) = preg_match("/^$/", "", $named, 0))) { return 211; }
if ($n !== 1 || count($named) !== 1 || $named["0"] !== "") { return 87; }
if (!(take($n) = preg_match($namedPattern, "", $named))) { return 211; }
if ($n !== 0 || count($named) !== 0) { return 88; }
$dupes string = "/(?J)(?<x>a)|(?<x>b)/";
if (!(take($n) = preg_match_all($dupes, "ab", $namedRows, $orientation))) { return 211; }
if ($n !== 2) { return 89; }
$named = $namedRows[0];
if ($named["x"] !== "a" || $named->has("2")) { return 90; }
$named = $namedRows[1];
if ($named["x"] !== "b" || $named["1"] !== "" || $named["2"] !== "b") { return 91; }
if (!(take($n) = preg_match("/(?J)(?<x>a)(?<x>b)?(c)/", "ac", $named, 0, 0))) { return 211; }
if ($n !== 1 || $named["x"] !== "a" || $named["2"] !== "") { return 92; }
$columns hash<vector<string>,string> = [];
if (!(take($n) = preg_match_all($dupes, "ab", $columns))) { return 211; }
$order = "";
foreach ($columns as $key => $texts) { $order .= $key; }
if ($n !== 2 || $order !== "0x12" || $columns["x"][0] !== "" || $columns["x"][1] !== "b" || $columns["1"][0] !== "a") { return 93; }
if (!(take($n) = preg_match_all($namedPattern, "", $columns, PREG_PATTERN_ORDER, 0))) { return 211; }
$order = "";
foreach ($columns as $key => $texts) { $order .= $key; }
if ($n !== 0 || $order !== "0z1b2tail3" || count($columns["tail"]) !== 0) { return 94; }
if (!(take($n) = preg_match_all($dupes, "", $namedRows, PREG_SET_ORDER, 0))) { return 211; }
if ($n !== 0 || count($namedRows) !== 0) { return 95; }
$badNamed = preg_match("/[/", "a", $named);
if ($badNamed !== false || count($named) !== 0) { return 96; }
$badColumns = preg_match_all("/./u", string_byte_from_int(255), $columns);
if ($badColumns !== false || count($columns) !== 0) { return 97; }
if (!(take($n) = preg_match_all($dupes, "b", $namedRows, PREG_SET_ORDER))) { return 211; }
$badRows = preg_match_all("/[/", "b", $namedRows, PREG_SET_ORDER);
if ($badRows !== false || count($namedRows) !== 0) { return 98; }
if (!(take($n) = preg_match_all_set_order("/(a)(b)?/", "aba", $matrix))) { return 211; }
if ($n !== 2 || count($matrix) !== 2 || $matrix[0][2] !== "b" || count($matrix[1]) !== 2) { return 99; }
if (!(take($n) = preg_match_all_set_order("/(.)/u", "éax", $matrix, 2))) { return 211; }
if ($n !== 2 || $matrix[0][0] !== "a") { return 100; }
if (!(take($n) = preg_match_all_pattern_order("/(a)(b)?/", "aba", $matrix))) { return 211; }
if ($n !== 2 || count($matrix) !== 3 || $matrix[2][0] !== "b" || $matrix[2][1] !== "") { return 101; }
if (!(take($n) = preg_match_all_pattern_order("/(.)/u", "éax", $matrix, -1))) { return 211; }
if ($n !== 1 || $matrix[1][0] !== "x") { return 102; }
if (!(take($n) = preg_match_all_set_order($dupes, "ab", $namedRows))) { return 211; }
if ($n !== 2 || $namedRows[0]["x"] !== "a" || $namedRows[1]["x"] !== "b") { return 103; }
if (!(take($n) = preg_match_all_set_order($dupes, "ab", $namedRows, -1))) { return 211; }
if ($n !== 1 || $namedRows[0]["x"] !== "b") { return 104; }
if (!(take($n) = preg_match_all_pattern_order($dupes, "ab", $columns))) { return 211; }
if ($n !== 2 || $columns["x"][0] !== "" || $columns["x"][1] !== "b") { return 105; }
if (!(take($n) = preg_match_all_pattern_order($dupes, "ab", $columns, 2))) { return 211; }
if ($n !== 0 || count($columns) !== 4 || count($columns["x"]) !== 0) { return 106; }
$badOrder = preg_match_all_pattern_order("/[/", "a", $columns);
if ($badOrder !== false || count($columns) !== 0) { return 107; }
$row result_or_false<vector<string>> = regex_match("/(a)?(b)(z)?/", "xxb", -1);
$v vector<string> = $row;
if (count($v) !== 3 || $v[0] !== "b" || $v[1] !== "" || $v[2] !== "b") { return 11; }
if (!(take($v) = regex_match("/x/", "x", 2))) { return 211; }
if (count($v) !== 0) { return 12; }
$invalidMatch = regex_match("/[/", "x");
if (is_success($invalidMatch)) { return 13; }
$input vector<string> = ["aa", "!", "ba"];
if (!(take($v) = regex_grep("/a/", $input))) { return 211; }
if (count($v) !== 2 || $v[1] !== "ba") { return 14; }
if (!(take($v) = regex_filter("/a/", "*", $input, 1))) { return 211; }
if (count($v) !== 2 || $v[0] !== "*a" || $v[1] !== "b*") { return 15; }
if (!(take($v) = regex_split("/(,)/", ",a,b,", -1, 3))) { return 211; }
if (count($v) !== 5 || $v[0] !== "," || $v[3] !== "b") { return 16; }
$t string = regex_replace("/(?:|a)/", "-", "a");
if ($t !== "---") { return 17; }
if (!(take($t) = regex_replace("/()/u", "-", "é"))) { return 211; }
if ($t !== "-é-") { return 18; }
if (!(take($t) = regex_replace("/(a)(b)/", "\\2\\1", "abab", 1))) { return 211; }
if ($t !== "baab") { return 19; }
$bad result_or_false<string> = regex_replace("/[/", "", "", 0);
if (is_success($bad)) { return 20; }
''')
        for pattern, replacement, subject, limit, expected, count in [
            ('/z/', '!', 'aba', -1, 'null', 0),
            ('/a/', 'a', 'aba', -1, '"aba"', 2),
            ('/a/', '', 'a', -1, '""', 1),
            ('/a/', '!', 'aba', 0, 'null', 0),
        ]:
            statements.append('{ $changed int = 99;')
            statements.append(f'$value ?string = preg_filter("{pattern}", "{replacement}", "{subject}", {limit}, $changed);')
            statements.append(f'if ($value !== {expected} || $changed !== {count}) {{ return 130; }} }}')
        for input_type, output_type, keys in [
            ('vector<string>', 'hash<string,int>', ['0', '1', '2']),
            ('hash<string,int>', 'hash<string,int>', ['4', '9', '15']),
            ('hash<string,string>', 'hash<string,string>', ['"first"', '"bad"', '"later"']),
            ('mixed', 'mixed', ['4', '"bad"', '15']),
        ]:
            def literal(values):
                entries = values if input_type == 'vector<string>' else [
                    f'{key} => {value}' for key, value in zip(keys, values)]
                return '[' + ', '.join(entries) + ']'
            statements.append('{ $changed int = 99;')
            statements.append(f'$items {input_type} = ' + literal(['"aba"', '"x"', '"a"']) + ';')
            statements.append(f'$selectedRows {output_type} = preg_filter("/a/", "a", $items, -1, $changed);')
            statements.append(f'if ($changed !== 3 || count($selectedRows) !== 2 || (string)$selectedRows[{keys[0]}] !== "aba"'
                              f' || (string)$selectedRows[{keys[2]}] !== "a") {{ return 131; }}')
            for pattern, limit in [('/z/', -1), ('/a/', 0)]:
                statements.append(f'$changed = 99; if (!(take($selectedRows) = preg_filter("{pattern}", "!", $items, {limit}, $changed))) {{ return 211; }}')
                statements.append('if (count($selectedRows) !== 0 || $changed !== 0) { return 132; }')
            statements.append('$changed = 1; if (!(take($selectedRows) = preg_filter("/a/", "!", $items, $changed, $changed))) { return 211; }')
            statements.append(f'if ($changed !== 2 || (string)$selectedRows[{keys[0]}] !== "!ba") {{ return 133; }}')
            for pattern, bad, expected in [
                ('/(*LIMIT_MATCH=20)a|(?:b+)+c/', '"abbbbbbbbbbbbbbbbd"', 3),
                ('/./u', 'string_byte_from_int(255)', 2),
                ('/[/', '"anything"', 0),
            ]:
                statements.append('$items = ' + literal(['"aa"', bad, '"a"']) + ';')
                statements.append(f'$changed = 99; {{ $failed = preg_filter("{pattern}", "!", $items, -1, $changed);')
                statements.append(f'if (is_success($failed) || $changed !== {expected}) {{ return 134; }} }}')
            statements.append('$items = []; $changed = 99; if (!(take($selectedRows) = preg_filter("/a/", "!", $items, -1, $changed))) { return 211; }')
            statements.append('if (count($selectedRows) !== 0 || $changed !== 0) { return 135; }')
            statements.append('$changed = 99; $failed = preg_filter("/[/", "!", $items, -1, $changed);')
            statements.append('if (is_success($failed) || $changed !== 0) { return 136; }')
            statements.append('}')
        for shape, keys in [
            ('vector<string>', ['0', '1', '2']),
            ('hash<string,int>', ['17', '2', '9']),
            ('hash<string,string>', ['"z"', '"b"', '"a"']),
        ]:
            def subjects(values):
                entries = values if shape == 'vector<string>' else [
                    f'{key} => {value}' for key, value in zip(keys, values)]
                return '[' + ', '.join(entries) + ']'

            statements.append('{ $n int = 99;')
            statements.append(f'$items {shape} = ' + subjects(['"aa"', '"miss"', '"a"']) + ';')
            statements.append(f'$out {shape} = preg_replace("/a/", "", $items);')
            statements.append(f'if (count($out) !== 3 || $out[{keys[0]}] !== "" || $out[{keys[1]}] !== "miss"'
                              f' || $out[{keys[2]}] !== "") {{ return 170; }}')
            statements.append('$seen string = ""; foreach ($out as $replaceKey => $replaceValue) { $seen .= (string)$replaceKey; }')
            order = ''.join(key.strip('"') for key in keys)
            statements.append(f'if ($seen !== "{order}") {{ return 171; }}')
            statements.append('if (!(take($out) = preg_replace("/a/", "!", $items, 0))) { return 211; }')
            statements.append(f'if ($out[{keys[0]}] !== "aa" || $out[{keys[2]}] !== "a") {{ return 172; }}')
            statements.append('$n = 1; if (!(take($out) = preg_replace("/a/", "!", $items, $n, $n))) { return 211; }')
            statements.append(f'if ($n !== 2 || $out[{keys[0]}] !== "!a" || $out[{keys[2]}] !== "!") {{ return 173; }}')
            for pattern, limit, count in [('/a/', -1, 3), ('/z/', -1, 0), ('/a/', 0, 0)]:
                statements.append(f'$n = 99; if (!(take($out) = preg_replace("{pattern}", "a", $items, {limit}, $n))) {{ return 211; }}')
                statements.append(f'if ($n !== {count} || count($out) !== 3 || $out[{keys[0]}] !== "aa"'
                                  f' || $out[{keys[1]}] !== "miss" || $out[{keys[2]}] !== "a") {{ return 174; }}')
            for pattern, bad, count in [('/(*LIMIT_MATCH=20)a|(?:b+)+c/', '"abbbbbbbbbbbbbbbbd"', 3),
                                        ('/./u', 'string_byte_from_int(255)', 2)]:
                statements.append('$items = ' + subjects(['"aa"', bad, '"a"']) + ';')
                statements.append(f'$n = 99; {{ $failed = preg_replace("{pattern}", "!", $items, -1, $n);')
                statements.append(f'if (is_success($failed) || $n !== {count}) {{ return 175; }} }}')
            statements.append('$items = []; $n = 99; if (!(take($out) = preg_replace("/a/", "!", $items, -1, $n))) { return 211; }')
            statements.append('if (count($out) !== 0 || $n !== 0) { return 176; }')
            statements.append('$n = 99; $invalid = preg_replace("/[/", "!", $items, 0, $n);')
            statements.append('if (is_success($invalid) || $n !== 0) { return 177; } }')
        # PHP exposes one single-match row to either callback form. Compare all nine row types.
        for shape in ('vector', 'hash', 'mixed'):
            for cell, flags, offsets, nulls in [
                ('string', '0', False, False),
                ('?string', 'PREG_UNMATCHED_AS_NULL', False, True),
                ('regex_offset_capture', 'PREG_OFFSET_CAPTURE', True, False),
                ('regex_nullable_offset_capture', 'PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL', True, True),
            ]:
                boxed = shape == 'mixed'
                named = shape != 'vector'
                row = 'mixed' if boxed else (f'hash<{cell},string>' if named else f'vector<{cell}>')
                pairs = {}
                def read(index, name, pos=False):
                    key = f'"{name}"' if named and name else (f'"{index}"' if shape == 'hash' else str(index))
                    access = f'$r[{key}]'
                    if boxed and offsets:
                        pairs[index] = f'$pair{index} mixed = {access};'
                        access = f'$pair{index}'
                    if offsets:
                        access += ('[1]' if pos else '[0]') if boxed else ('->byte_offset' if pos else '->text')
                    if boxed and (pos or not (nulls and name in ('pre', 'tail'))):
                        return ('(int)' if pos else '(string)') + access
                    return access
                conditions = [f'count($r) !== {(8 if nulls else 6) if named else (5 if nulls else 4)}',
                              read(1, 'pre') + (' !== null' if nulls else ' !== ""'),
                              read(2, 'empty') + ' !== ""', read(0, '') + ' !== "é"']
                if nulls:
                    conditions.append(read(4, 'tail') + ' !== null')
                if offsets:
                    conditions += [read(1, 'pre', True) + ' !== -1', read(2, 'empty', True) + ' !== 2']
                if named:
                    conditions.append(read(3, '') + ' !== "é"')
                statements += ['{', f'$f function<string({row})> = function({row} $r):string {{',
                               *pairs.values(), 'if (' + ' || '.join(conditions) + ') { return "wrong"; } return "!"; };',
                               '$p string = "/(?<pre>x)?(?<empty>)(é)(?<tail>z)?/u";',
                               f'$t hash<function<string({row})>,string> = [$p => $f];',
                               f'$flags int = {flags}; $outCount int = 99;',
                               '$once string = preg_replace_callback($p, $f, "αé", -1, $outCount, $flags);',
                               'if ($once !== "α!" || $outCount !== 1) { return 147; }',
                               'if (!(take($once) = preg_replace_callback([$p], $f, "αé", -1, $outCount, $flags))) { return 211; }',
                               'if ($once !== "α!" || $outCount !== 1) { return 200; }',
                               'if (!(take($once) = preg_replace_callback_array($t, "αé", -1, $outCount, $flags))) { return 211; }',
                               'if ($once !== "α!" || $outCount !== 1) { return 148; }', '}']
        statements.append('''{
$first function<string(hash<regex_offset_capture,string>)> = fn($r) => "éé";
$second function<string(hash<regex_offset_capture,string>)> = function(hash<regex_offset_capture,string> $r):string {
    if ($r["tag"]->text !== "b" || $r["tag"]->byte_offset !== 5 || $r["1"]->byte_offset !== 4) { return "wrong"; }
    return "Y";
};
$n int = 99;
$x string = preg_replace_callback_array(["/x/" => $first, "/(?J)(?<tag>a)(?<tag>b)/" => $second], "xab", -1, $n, PREG_OFFSET_CAPTURE);
if ($x !== "ééY" || $n !== 2) { return 149; }
}''')
        statements.append('''
function captureText(hash<string,string> $row):string {
    $keys string = "";
    foreach ($row as $key => $text) { $keys .= $key; }
    if ($keys !== "0tag12") { return "wrong"; }
    return $row["tag"];
}
{
$r string = preg_replace_callback("/(?J)(?<tag>a)(?<tag>b)/", captureText(...), "ab");
if ($r !== "b") { return 151; }
if (!(take($r) = preg_replace_callback_array(["/(?J)(?<tag>a)(?<tag>b)/" => captureText(...)], "ab"))) { return 211; }
if ($r !== "b") { return 152; }
if (!(take($r) = preg_replace_callback("/(a)/", fn(vector<string> $row) => $row[1], "ab"))) { return 211; }
if ($r !== "ab") { return 153; }
}
''')
        # Stock PHP writes the completed count even when a later match fails.
        for pattern, replacement, subject, limit, expected, count in [
            ('/a/', 'a', '"aba"', -1, 'aba', 2),
            ('/z/', '!', '"aba"', -1, 'aba', 0),
            ('/a/', '!', '"aba"', 0, 'aba', 0),
            ('/a/', '!', '"aba"', 1, '!ba', 1),
            ('/[/', '!', '"aba"', -1, None, 0),
            ('/[/', '!', '"aba"', 0, None, 0),
            ('/./u', '!', 'string_byte_from_int(255)', -1, None, 0),
            ('/(*LIMIT_MATCH=20)a|(?:b+)+c/', '!', '"abbbbbbbbbbbbbbbbd"', -1, None, 1),
        ]:
            statements.append('{ $changed int = 99;')
            statements.append(f'$result result_or_false<string> = preg_replace("{pattern}", "{replacement}", {subject}, {limit}, $changed);')
            value = 'false' if expected is None else f'"{expected}"'
            statements.append(f'if ($result !== {value} || $changed !== {count}) {{ return 127; }} }}')
        statements.append('''{
$n int = 1;
$text string = preg_replace("/a/", "!", "aba", $n, $n);
if ($n !== 1 || $text !== "!ba") { return 128; }
$n = 9;
if (!(take($text) = preg_replace("/a/", "!", "aba", $n, $n))) { return 211; }
if ($n !== 2 || $text !== "!b!") { return 129; }
}''')
        statements.append('''
class CallbackTrace {
    public static string $log = "";
    public static int $n = 0;
}
function orderedCapture(hash<string,string> $r):string {
    CallbackTrace::$log .= $r["0"];
    if ($r->has("first")) { return "X" . $r["2"]; }
    if ($r->has("second")) { return "Y" . $r["2"]; }
    return "wrong";
}
function firstRule(vector<string> $r):string {
    CallbackTrace::$log .= $r[0];
    return "X" . $r[1];
}
function secondRule(vector<string> $r):string {
    CallbackTrace::$log .= $r[0];
    return "";
}
function checkedRule(vector<string> $r):string {
    CallbackTrace::$log .= $r[0];
    if ($r[0] === "b") { CallbackTrace::$n = 707; throw new Exception("later row"); }
    return $r[0];
}
''')
        for shape, keys in [('vector<string>', ['0', '1', '2']), ('hash<string,int>', ['17', '2', '9']),
                            ('hash<string,string>', ['"z"', '"b"', '"a"'])]:
            def rows(values):
                entries = values if shape == 'vector<string>' else [
                    f'{key} => {value}' for key, value in zip(keys, values)]
                return '[' + ', '.join(entries) + ']'

            statements += ['{', f'$items {shape} = ' + rows(['"a1a1"', '"miss"', '"a2"']) + ';',
                           '$rulesHere hash<function<string(vector<string>)>,string> = ["/a(.)/" => firstRule(...), "/X(.)/" => secondRule(...)];',
                           'CallbackTrace::$log = ""; $n int = 1;',
                           f'$out {shape} = preg_replace_callback_array($rulesHere, $items, $n, $n);',
                           'if (CallbackTrace::$log !== "a1a2X1X2" || $n !== 4 || count($out) !== 3) { return 180; }',
                           f'if ($out[{keys[0]}] !== "a1" || $out[{keys[1]}] !== "miss" || $out[{keys[2]}] !== "") {{ return 181; }}',
                           '$order string = ""; foreach ($out as $cbKey => $cbValue) { $order .= (string)$cbKey; }',
                           'if ($order !== "' + ''.join(key.strip('"') for key in keys) + '") { return 182; }',
                           'if (!(take($out) = preg_replace_callback("/a(.)/", firstRule(...), $items, 1))) { return 211; }',
                           f'if ($out[{keys[0]}] !== "X1a1" || $out[{keys[1]}] !== "miss" || $out[{keys[2]}] !== "X2") {{ return 183; }}']
            for patterns in ('["/(?<first>a)(.)/", "/(?<second>X)(.)/"]',
                             '[8 => "/(?<first>a)(.)/", 2 => "/(?<second>X)(.)/"]',
                             '["z" => "/(?<first>a)(.)/", "b" => "/(?<second>X)(.)/"]'):
                statements += ['CallbackTrace::$log = ""; $n = 1;',
                               f'if (!(take($out) = preg_replace_callback({patterns}, orderedCapture(...), $items, $n, $n))) {{ return 211; }}',
                               'if (CallbackTrace::$log !== "a1X1a2X2" || $n !== 4 || count($out) !== 3) { return 201; }',
                               f'if ($out[{keys[0]}] !== "Y1a1" || $out[{keys[1]}] !== "miss" || $out[{keys[2]}] !== "Y2") {{ return 202; }}']
            statements += ['$items = ' + rows(['"aa"', '$hardSubject', '"a"']) + ';',
                           'CallbackTrace::$log = ""; $n = 99;',
                           '$failedPatterns = preg_replace_callback(["/a/", $hardPattern], checkedRule(...), $items, -1, $n);',
                           'if (is_success($failedPatterns) || CallbackTrace::$log !== "aaaaaa" || $n !== 6) { return 203; }',
                           'CallbackTrace::$log = ""; $n = 99;',
                           '$badPatternPass = preg_replace_callback(["/a/", "/[/"], checkedRule(...), $items, -1, $n);',
                           'if (is_success($badPatternPass) || CallbackTrace::$log !== "aa" || $n !== 2) { return 204; }',
                           '$items = ' + rows(['"aa"', '"ab"', '"later"']) + ';',
                           'CallbackTrace::$log = ""; $n = 99; $caught = false;',
                           'try { if (!(take($out) = preg_replace_callback(["/a/", "/b/"], checkedRule(...), $items, -1, $n))) { return 211; } }',
                           'catch (Exception $failure) { $caught = $failure->get_message() === "later row"; }',
                           'if (!$caught || CallbackTrace::$log !== "aaab" || $n !== 4) { return 205; }',
                           'if (!(take($out) = preg_replace_callback([], checkedRule(...), $items, -1, $n))) { return 211; }',
                           f'if ($out[{keys[1]}] !== "ab" || $n !== 0) {{ return 206; }}',
                           '$items = []; $n = 99;',
                           '$emptyPass = preg_replace_callback(["/a/", "/[/"], checkedRule(...), $items, 0, $n);',
                           'if (is_success($emptyPass) || $n !== 0) { return 207; }']
            for table in (False, True):
                call = ('preg_replace_callback_array([$p => checkedRule(...)], $items' if table else
                        'preg_replace_callback($p, checkedRule(...), $items') + ', -1, $n)'
                statements += ['{', '$items = ' + rows(['"aa"', '$hardSubject', '"a"']) + ';',
                               '$p string = $hardPattern; CallbackTrace::$log = ""; $n = 99;',
                               f'$failed result_or_false<{shape}> = {call};',
                               f'if (is_success($failed) || CallbackTrace::$log !== "aaa" || $n !== {99 if table else 3}) {{ return 184; }}',
                               '$items = ' + rows(['"aa"', '"b"', '"c"']) + ';',
                               '$p = "/./"; CallbackTrace::$log = ""; $n = 99; $caught = false;',
                               f'try {{ if (!(take($out) = {call})) {{ return 211; }} }} catch (Exception $failure) {{ $caught = $failure->get_message() === "later row"; }}',
                               f'if (!$caught || CallbackTrace::$log !== "aab" || CallbackTrace::$n !== 707 || $n !== {99 if table else 3}) {{ return 185; }}', '}']
            statements += ['$items = []; $n = 99;',
                           'if (!(take($out) = preg_replace_callback_array([], $items, -1, $n))) { return 211; }',
                           'if (count($out) !== 0 || $n !== 0) { return 186; }', '}']
        statements.append('''{
$cbSubjects vector<string> = ["ab", "cab"];
$cbCount int = 99;
$cbNamed function<string(hash<regex_offset_capture,string>)> = fn($r) => (string)$r["tag"]->byte_offset;
$cbOut vector<string> = preg_replace_callback("/(?<tag>b)/", $cbNamed, $cbSubjects, -1, $cbCount, PREG_OFFSET_CAPTURE);
if ($cbCount !== 2 || $cbOut[0] !== "a1" || $cbOut[1] !== "ca2") { return 187; }
$capturePass function<string(hash<regex_offset_capture,string>)> = function(hash<regex_offset_capture,string> $r):string {
    if ($r->has("first")) { return "éé"; }
    return (string)$r["second"]->byte_offset;
};
$passText string = preg_replace_callback(["/^(?<first>x)/", "/(?<second>b)/"], $capturePass, "xab", -1, $cbCount, PREG_OFFSET_CAPTURE);
if ($passText !== "ééa5" || $cbCount !== 2) { return 208; }
if (!(take($cbOut) = preg_replace_callback_array(["/b/" => fn($r) => "!"], ["ab", "cab"]))) { return 211; }
if ($cbOut[0] !== "a!" || $cbOut[1] !== "ca!") { return 188; }
CallbackTrace::$log = ""; $cbCount = 99;
$cbFailure = preg_replace_callback_array(["/a(.)/" => firstRule(...), "/[/" => firstRule(...)], $cbSubjects, -1, $cbCount);
if (is_success($cbFailure) || $cbCount !== 99 || CallbackTrace::$log !== "abab") { return 189; }
}''')
        for helper in ('preg_replace', 'preg_filter'):
            for patterns in ('["/a/", "/b/"]', '[9 => "/a/", 2 => "/b/"]', '["z" => "/a/", "a" => "/b/"]'):
                for replacements in ('["b", "Z"]', '[2 => "b", 9 => "Z"]', '["a" => "b", "z" => "Z"]'):
                    statements += ['{ $n int = 1;', f'$text string = {helper}({patterns}, {replacements}, "aa", $n, $n);',
                                   'if ($text !== "Za" || $n !== 2) { return 190; } }']
            for replacements, expected, count in [('["b"]', '', 2), ('["b","Z","unused"]', 'Z', 2), ('"b"', 'b', 2)]:
                statements += ['{ $n int = 99;', f'$text string = {helper}(["/a/", "/b/"], {replacements}, "a", -1, $n);',
                               f'if ($text !== "{expected}" || $n !== {count}) {{ return 191; }} }}']
            for shape, keys in [('vector<string>', ['0','1','2']), ('hash<string,int>', ['17','2','9']),
                                ('hash<string,string>', ['"z"','"b"','"a"'])] + ([('mixed',['17','"b"','9'])] if helper == 'preg_filter' else []):
                def literal(values):
                    entries = values if shape == 'vector<string>' else [
                        f'{key} => {value}' for key, value in zip(keys, values)]
                    return '[' + ', '.join(entries) + ']'
                filtering = helper == 'preg_filter'
                output = 'hash<string,int>' if filtering and shape == 'vector<string>' else shape
                statements += ['{ $n int = 99;', f'$items {shape} = ' + literal(['"x"', '"miss"', '"x"']) + ';',
                               '$p hash<string,int> = [7 => "/x/", 1 => "/a/"];',
                               f'$out {output} = {helper}($p, ["a", "x"], $items, -1, $n);',
                               f'if ($n !== 4 || count($out) !== {2 if filtering else 3} || (string)$out[{keys[2]}] !== "x") {{ return 192; }}',
                               f'if (!(take($out) = {helper}([], [], $items, -1, $n))) {{ return 211; }}',
                               f'if ($n !== 0 || count($out) !== {0 if filtering else 3}) {{ return 193; }}',
                               '$items = ' + literal(['"x"', '"xbbbbbbbbbbbbbbbbd"', '"x"']) + ';',
                               f'$failed = {helper}(["/x/", $hardPattern], ["a","!"], $items, -1, $n);',
                               'if (is_success($failed) || $n !== 4) { return 194; }',
                               f'$invalidPass = {helper}(["/x/", "/[/"], "!", $items, -1, $n);',
                               'if (is_success($invalidPass) || $n !== 1) { return 195; }',
                               f'$items = []; $invalidEmpty = {helper}(["/x/", "/[/"], [], $items, 0, $n);',
                               'if (is_success($invalidEmpty) || $n !== 0) { return 196; } }']
        statements.append('''{
$n int = 99;
$failed = preg_replace(["/x/", $hardPattern], ["a","!"], "xbbbbbbbbbbbbbbbbd", -1, $n);
if (is_success($failed) || $n !== 2) { return 197; }
}''')
        statements.append('''
function nextRules(int &$step): vector<string> {
    $step += 1;
    if ($step === 1) { return ["/a/"]; }
    return ["z"];
}
{
$step int = 0;
$text string = preg_replace(nextRules($step), nextRules($step), "aa", -1, $step);
if ($step !== 2 || $text !== "zz") { return 199; }
}
''')
        # Each row checks the same plain pieces and their absolute byte offsets.
        statements.append('$splitFlags int = PREG_SPLIT_DELIM_CAPTURE;')
        for pattern, subject, tail, expected in [
            ('/,/', 'é,', '', [('é', 0), ('', 3)]),
            ('/,/', 'α', ', 1', [('α', 0)]),
            ('/,/', 'α', '', [('α', 0)]),
            ('/,/', '', ', -1, PREG_SPLIT_NO_EMPTY', []),
            ('/(x)?(,)(y)?/u', 'é,,b', ', 0, $splitFlags',
             [('é', 0), ('', -1), (',', 2), ('', 3), ('', -1), (',', 3), ('b', 4)]),
            ('/(,)/', 'a,b,c,d', ', 3, $splitFlags',
             [('a', 0), (',', 1), ('b', 2), (',', 3), ('c,d', 4)]),
            ('/(,)/', ',,a,b,c', ', 2, $splitFlags | PREG_SPLIT_NO_EMPTY',
             [(',', 0), (',', 1), ('a', 2), (',', 3), ('b,c', 4)]),
            ('/()/u', 'é', ', -1, $splitFlags', [('', 0), ('', 0), ('é', 0), ('', 2), ('', 2)]),
        ]:
            args = f'"{pattern}", "{subject}"{tail}'
            offset_args = args + (' | PREG_SPLIT_OFFSET_CAPTURE' if '$splitFlags' in tail else '')
            statements.append('{')
            statements.append(f'$offsetResult result_or_false<vector<regex_offset_capture>> = preg_split_offsets({offset_args});')
            statements.append('$offsetFields vector<regex_offset_capture> = $offsetResult;')
            statements.append(f'$plainFields vector<string> = preg_split({args});')
            statements.append(f'if (count($plainFields) !== {len(expected)} || count($offsetFields) !== {len(expected)}) {{ return 124; }}')
            for index, (value, offset) in enumerate(expected):
                statements.append(f'if ($offsetFields[{index}]->text !== "{value}" || $offsetFields[{index}]->byte_offset !== {offset}'
                                  f' || $plainFields[{index}] !== $offsetFields[{index}]->text) {{ return 125; }}')
            statements.append('}')
        statements.append('if (is_success(preg_split_offsets("/[/", "", 1)) || '
                          'is_success(preg_split_offsets("/./u", string_byte_from_int(255)))) { return 126; }')
        # At byte 2, group 1 is unset, group 2 matches empty and group 4 is trailing/unset.
        statements.append('$capturePattern string = "/(?<pre>x)?(?<empty>)(é)(?<tail>z)?/u";')
        for suffix, cell, flag, offsets, nulls in [
            ('Offset', 'regex_offset_capture', 'PREG_OFFSET_CAPTURE', True, False),
            ('Null', '?string', 'PREG_UNMATCHED_AS_NULL', False, True),
            ('Both', 'regex_nullable_offset_capture', '(PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL)', True, True),
        ]:
            number = local('numbers' + suffix, f'vector<{cell}>', '[]')
            named = local('named' + suffix, f'hash<{cell},string>', '[]')
            rows = local('sets' + suffix, f'vector<hash<{cell},string>>', '[]')
            columns = local('cols' + suffix, f'hash<vector<{cell}>,string>', '[]')
            matrix = local('matrix' + suffix, f'vector<vector<{cell}>>', '[]')
            for target in (number, named):
                statements.append(f'if (!(take($n) = preg_match($capturePattern, "αé", {target}, {flag}, 2))) {{ return 211; }}')
                statements.append(f'if ($n !== 1 || count({number}) !== {5 if nulls else 4}) {{ return 108; }}')
            statements.append(f'if (isset({named}["missing"]) || !isset({named}["empty"])) {{ return 118; }}')
            if not offsets:
                statements.append(f'if (isset({named}["pre"]) || !{named}->has("pre")) {{ return 119; }}')
            statements.append(f'if ({named}->has("tail") !== {"true" if nulls else "false"}) {{ return 120; }}')
            field = '->text' if offsets else ''
            statements.append(f'if ({number}[3]{field} !== "é") {{ return 121; }}')
            for order, target in [('PREG_SET_ORDER', rows), ('PREG_PATTERN_ORDER', columns)]:
                statements.append(f'if (!(take($n) = preg_match_all($capturePattern, "αé", {target}, {order} | {flag}, 2))) {{ return 211; }}')
                statements.append('if ($n !== 1) { return 109; }')
            for args, pre, empty in [
                (number, '[1]', '[2]'), (named, '["pre"]', '["empty"]'),
                (rows, '[0]["pre"]', '[0]["empty"]'), (columns, '["pre"][0]', '["empty"][0]'),
            ]:
                text = '->text' if offsets else ''
                absent = 'null' if nulls else '""'
                statements.append(f'if ({args}{pre}{text} !== {absent} || {args}{empty}{text} !== "") {{ return 110; }}')
                if offsets:
                    statements.append(f'if ({args}{pre}->byte_offset !== -1 || {args}{empty}->byte_offset !== 2) {{ return 111; }}')
            statements.append(f'if (!(take($n) = preg_match_all_set_order($capturePattern, "αé", {matrix}, -2))) {{ return 211; }}')
            statements.append(f'if ($n !== 1 || count({matrix}[0]) !== {5 if nulls else 4}) {{ return 112; }}')
            statements.append(f'if (!(take($n) = preg_match_all_pattern_order($capturePattern, "αé", {matrix}, 2))) {{ return 211; }}')
            statements.append(f'if ($n !== 1 || count({matrix}) !== 5 || count({matrix}[4]) !== 1) {{ return 113; }}')
            statements.append(f'if (!(take($n) = preg_match_all_pattern_order($capturePattern, "", {columns}))) {{ return 211; }}')
            statements.append(f'if ($n !== 0 || count({columns}["tail"]) !== 0) {{ return 114; }}')
            statements.append(f'{{ $statusForMode = preg_match_all_set_order("/[/", "x", {rows});')
            statements.append(f'if ($statusForMode !== false || count({rows}) !== 0) {{ return 115; }} }}')
        statements.append(r'''
if (!(take($n) = preg_match($capturePattern, "αé", $values, PREG_UNMATCHED_AS_NULL, 2))) { return 211; }
if ($n !== 1 || $values["pre"] !== null || (string)$values["empty"] !== "") { return 122; }
if (!(take($n) = preg_match($capturePattern, "αé", $values, PREG_OFFSET_CAPTURE, 2))) { return 211; }
$onlyPair mixed = $values["empty"];
if ($n !== 1 || (string)$onlyPair[0] !== "" || (int)$onlyPair[1] !== 2) { return 123; }
$flags int = PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL;
if (!(take($n) = preg_match_all($dupes, "ab", $values, PREG_PATTERN_ORDER | $flags))) { return 211; }
$duplicate mixed = $values["x"];
$absentPair mixed = $duplicate[0];
$presentPair mixed = $duplicate[1];
if ($n !== 2 || $absentPair[0] !== null || (int)$absentPair[1] !== -1 ||
    (string)$presentPair[0] !== "b" || (int)$presentPair[1] !== 1) { return 116; }
if (!(take($n) = preg_match_all($dupes, "ab", $values, PREG_SET_ORDER | $flags))) { return 211; }
$firstRow mixed = $values[0];
$firstPair mixed = $firstRow["x"];
if ((string)$firstPair[0] !== "a" || (int)$firstPair[1] !== 0) { return 117; }
''')
    end = local('endByte', 'int', '99')
    for i, (pattern, subject, offset, start, after) in enumerate([
        ('/x/', 'x', 0, 0, 1), ('/x/', 'é!x', 2, 3, 4),
        (r'/\\Gx/', 'é!x', 2, -1, 99), (r'/\\Gx/', 'é!x', 3, 3, 4),
        ('/(x)/', r'a\0x', 2, 2, 3), ('//', '', 0, 0, 0),
        ('//', 'é', 2, 2, 2), ('/x/', 'xx', 2, -1, 99),
        ('/é/u', 'éé', 2, 2, 4), ('/./u', 'é', 1, None, 99),
        ('/[/', 'x', 0, None, 99), ('//', 'x', -1, None, 99),
        ('//', 'x', 9223372036854775807, None, 99),
    ]):
        statements.append(f'{end} = 99;')
        owner = local(f'span{i}', 'result<int>', f'regex_find_span("{pattern}", "{subject}", {offset}, {end})')
        if start is None:
            statements.append(f'if (is_success({owner})) {{ return 5; }}')
        else:
            value = local(f'start{i}', 'int', owner)
            statements.append(f'if ({value} !== {start}) {{ return 6; }}')
        statements.append(f'if ({end} !== {after}) {{ return 7; }}')
    return '\n'.join(statements) + '\nreturn 0;'


def verify_php_failures(executable):
    failed = subprocess.run([executable, 'failed-split'], capture_output=True, text=True)
    assert failed.returncode == 1 and failed.stderr.strip() == 'carrier_no_value', failed
    for argc in (5, 6, 7, 8, 9, 12):
        failed = subprocess.run([executable, *(['flags'] * (argc - 1))], capture_output=True, text=True)
        assert failed.returncode == 1 and 'flags' in failed.stderr and failed.stdout.strip() == '99', failed
    for argc, message in [(10, 'invalid pattern'), (11, 'matching failed')]:
        failed = subprocess.run([executable, *(['pattern'] * (argc - 1))], capture_output=True, text=True)
        assert failed.returncode == 1 and message in failed.stderr and failed.stdout.strip() == '2', failed
    for args, message in [(['invalid', 'pattern'], 'preg_filter: invalid pattern'),
                          (['invalid', 'utf', 'subject'], 'preg_filter: matching failed')]:
        failed = subprocess.run([executable, *args], capture_output=True, text=True)
        assert failed.returncode == 1 and message in failed.stderr, failed


def prove(work, runtime, flavor):
    app = work / flavor
    app.mkdir()
    output = work / ('out-' + flavor)
    source = app / ('main.' + source_suffix(flavor))
    manifest = app / 'module.json'
    enabled = json.dumps({'general_api': True, 'dependencies': {'runtime': {'modules': ['regex']}}})
    def compiler(out):
        return subprocess.Popen([php, '-r', driver, root/'compiler/boot.php', app, out, runtime],
                                stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
    source_edit(manifest, '{"general_api":true}')
    interpolation = {'php': '$n int = 8; echo "é{$n}";', 'cpp': 'int n = 8; echo f"é{n}";',
                     'js': 'let n: int = 8; echo `é${n}`;'}[flavor]
    source_edit(source, interpolation + ' return 0;')
    with compiler(output) as resident:
        def ok():
            result = invoke(resident)
            assert 'error' not in result, result
        def links():
            return json.loads((output/'manifest.json').read_text())['link_inputs']
        ok()
        assert [Path(path).name for path in links()] == ['libscpp_runtime.a'], links()
        if flavor == 'php':
            source_edit(source, '$f int = PREG_SET_ORDER; return 0;')
            assert 'PREG_SET_ORDER' in invoke(resident).get('error', '')
            source_edit(source, 'preg_match("/a/", "a"); return 0;')
            assert 'requires module runtime-regex' in invoke(resident).get('error', '')
        source_edit(source, fixture(flavor))
        error = invoke(resident).get('error', '')
        assert 'requires module runtime-regex' in error, error
        if flavor != 'cpp':
            source_edit(manifest, '{"dependencies":{"runtime":{"modules":["regex"]}}}')
            source_edit(source, 'regex_test("/a/", "a"); return 0;')
            assert 'regex_test' in invoke(resident).get('error', '')
            if flavor == 'php':
                source_edit(source, 'preg_split_offsets("/,/", "a,b"); preg_quote("."); preg_match("/a/", "a"); '
                                   '$n int = 1; preg_replace("/a/", "!", "aba", $n, $n); '
                                   '$splitRows vector<string> = preg_split("/,/", "x,y"); preg_grep("/x/", $splitRows); return 0;')
                ok()
                lowered = b'\n'.join(artifacts(output).values())
                assert b'::scpp::regex::split(' in lowered and b'::scpp::regex::preg_grep_vector(' in lowered
                assert b'::scpp::regex::replace(' in lowered and b'scpp/php/preg_replace.hpp' in lowered
                assert b'::scpp::regex::split_offsets(' in lowered
                assert b'::scpp::regex::preg_grep(' not in lowered
            source_edit(source, fixture(flavor))
        source_edit(manifest, enabled)
        ok()
        if flavor == 'php':
            lowered = b'\n'.join(artifacts(output).values())
            for helper in ('preg_replace', 'preg_filter'):
                assert f'scpp/php/{helper}_rules.hpp'.encode() in lowered
            for header in ('callback_row_vector_string_vector_string', 'callback_row_vector_string_hash_string_int64',
                           'callback_row_vector_string_hash_string_string', 'callback_row_hash_regex_offset_capture_string_vector_string'):
                assert f'scpp/regex/{header}.hpp'.encode() in lowered, header
            for target in ('preg_replace_vector', 'preg_replace_int_keys', 'preg_replace_string_keys',
                           'preg_filter_string', 'preg_filter_vector', 'preg_filter_int_keys',
                           'preg_filter_string_keys', 'preg_filter', 'preg_match_numbered', 'preg_match_all_numbered',
                           'preg_match_named', 'preg_match_all_named_rows', 'preg_match_all_named_columns',
                           'preg_match_all_set_order_named', 'preg_match_all_pattern_order_named',
                           'preg_match_all_set_order_numbered', 'preg_match_all_pattern_order_numbered'):
                assert f'::scpp::regex::{target}('.encode() in lowered, target
            for bad_source, diagnostic in [
                ('preg_grep("/x/", preg_split("/,/", "a,x"));', 'requires vector<string>'),
                ('$parts = preg_split("/,/", "a,x"); $parts = preg_split("/,/", "b");', 'result'),
                ('preg_replace_callback("/a/", fn($row) => "!", "a", 1, 99);', 'Reference argument requires stable'),
                ('$rules hash<function<string(mixed)>,string> = []; $s string = ""; preg_replace_callback_array($rules, "a", 1, $s);',
                 'Reference argument requires exact storage type'),
                ('preg_filter("/a/", ["!"], "a");', 'replacement collection requires a pattern collection'),
                ('preg_replace("/a/", ["!"], "a");', 'replacement collection requires a pattern collection'),
                ('preg_filter("/a/", "!", "a", -1, 99);', 'argument 5 (count) requires a writable'),
                ('$n string = ""; preg_filter("/a/", "!", ["a"], -1, $n);', 'argument 5 (count) requires writable'),
                ('preg_replace("/a/", "!", "a", -1, 99);', 'argument 5 (count) requires a writable'),
                ('$count string = "99"; preg_replace("/a/", "!", "a", -1, $count);', 'argument 5 (count) requires writable'),
                ('preg_replace("/a/", "!", "a", -1, PREG_SET_ORDER);',
                 'argument 5 (count) Constant cannot bind a mutable reference'),
                ('$count int = 0; regex_replace("/a/", "!", "a", -1, $count);', 'Argument count mismatch'),
                ('$m hash<vector<string>,string> = []; preg_match_all_set_order("/a/", "a", $m);', 'Unsupported argument type'),
                ('$m vector<hash<string,string>> = []; preg_match_all_pattern_order("/a/", "a", $m);', 'Unsupported argument type'),
                ('$m = preg_split("/,/", "a"); preg_match("/a/", "a", $m);', 'Unsupported argument type'),
                ('$m vector<string> = []; preg_match_all("/a/", "a", $m);', 'Unsupported argument type'),
                ('function inspect(const vector<string> &$m): void { preg_match("/./", "x", $m); }',
                 'Cannot write through read-only reference'),
                ('function fresh(): vector<string> { return []; } preg_match("/a/", "a", fresh());', 'requires a writable'),
            ]:
                source_edit(source, bad_source + ' return 0;')
                error = invoke(resident).get('error', '')
                assert diagnostic in error, error
            source_edit(source, '$items vector<int> = [1]; preg_filter("/./", "", $items); return 0;')
            assert 'Unsupported argument type for preg_filter' in invoke(resident).get('error', '')
            source_edit(source, '$items vector<int> = [1]; preg_grep("/./", $items); return 0;')
            assert 'Unsupported argument type for preg_grep' in invoke(resident).get('error', '')
            source_edit(source, '$boxed mixed = preg_split("/,/", "a"); return 0;')
            assert 'Extract the result payload' in invoke(resident).get('error', '')
            source_edit(source, '$items vector<string> = preg_split("/,/", "a"); $boxed mixed = $items; return 0;')
            bad = invoke(resident).get('error', '')
            assert 'Unsupported boxing into mixed' in bad, bad
        source_edit(source, 'regex_find_span("/a/", "a", 0, 1); return 0;')
        bad = invoke(resident)
        assert 'reference' in bad.get('error', '').lower(), bad
        with compiler(work/('invalid-' + flavor)) as fresh:
            assert invoke(fresh).get('error') == bad['error']
            fresh.stdin.close()
        source_edit(source, fixture(flavor))
        ok()
        byte_local = {'php': '$b byte = 0;', 'js': 'let b: byte = 0;', 'cpp': 'byte b = 0;'}[flavor]
        var = '$b' if flavor == 'php' else 'b'
        source_edit(source, byte_local + f'regex_find_span("/a/", "a", 0, {var}); return 0;')
        bad = invoke(resident)
        assert 'Reference argument requires exact storage type' in bad.get('error', ''), bad
        source_edit(source, fixture(flavor))
        ok()
        if flavor != 'php':
            source_edit(source, 'preg_match("/a/", "a"); return 0;')
            error = invoke(resident).get('error', '')
            assert 'preg_match' in error, error
            source_edit(source, fixture(flavor))
            ok()
        source_edit(manifest, '{"general_api":true}')
        assert 'requires module runtime-regex' in invoke(resident).get('error', '')
        source_edit(manifest, enabled)
        ok()
        with compiler(work/('fresh-' + flavor)) as fresh:
            result = invoke(fresh)
            assert 'error' not in result, result
            fresh.stdin.close()
        assert artifacts(output) == artifacts(work/('fresh-' + flavor))
        resident.stdin.close()
    assert [Path(path).name for path in links()] == ['libscpp_regex.a', 'libpcre2-8.so', 'libscpp_runtime.a'], links()
    native = work / ('native-' + flavor)
    request = dict(action='build', cwd=str(work), bundle=str(output), native=str(native),
                   config=dict(cxx=cxx, flags=['-std=c++23', '-stdlib=libc++', '-O2', '-g0', '-ftime-trace',
                                               '-I', str(root/'runtime/generated/public')],
                               link_flags=['--ld-path=' + mold], jobs=8, cache=str(work/'qualification')))
    def build():
        host = subprocess.run([php, root/'compiler/tests/native_build_host.php'], input=json.dumps(request)+'\n',
                              text=True, capture_output=True, check=True)
        report = json.loads(host.stdout)['result']
        assert report['exit_code'] == 0, report
        subprocess.run([report['executable']], check=True)
        return report

    first_build = build()
    if flavor == 'php':
        for name in ('regex_named_order', 'regex_capture_allocations', 'regex_filter_count', 'regex_callback_count'):
            executable = work / name
            subprocess.run([cxx, '-std=c++23', '-stdlib=libc++', '-O2', '--ld-path=' + mold,
                            '-I', root/'runtime/generated/public', root/'compiler/tests'/f'{name}.cpp',
                            *links(), '-o', executable], check=True)
            subprocess.run([executable], check=True)
        verify_php_failures(first_build['executable'])
    # Recompile the complete fixture with the toolchain already qualified.
    for obj in native.glob('unit-*.o'):
        obj.unlink()
    report = build()
    total = {}
    for path in native.glob('unit-*.json'):
        for event in json.loads(path.read_text())['traceEvents']:
            if event['name'] in ('Total Frontend', 'Total Backend'):
                total[event['name']] = total.get(event['name'], 0) + event['dur']/1000
    link = next(row.split('\t') for row in reversed((native/'.ninja_log').read_text().splitlines()) if '\tprogram\t' in row)
    print(flavor, report['qualification'], 'native ms', round(report['native_ms'], 1),
          total, 'link ms', int(link[1])-int(link[0]), flush=True)


if __name__ == '__main__':
    php, cxx, mold, build = sys.argv[1:]
    with tempfile.TemporaryDirectory(prefix='scpp-regex-') as directory:
        work = Path(directory)
        runtime = work/'runtime'
        runtime.mkdir()
        for name in ('module.json', 'regex.module.json'):
            shutil.copy(root/'runtime'/name, runtime/name)
        (work/'build').mkdir()
        (work/'build/clang').symlink_to(build, target_is_directory=True)
        for flavor in ('php', 'cpp', 'js'):
            prove(work, runtime, flavor)
