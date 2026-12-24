"""Grouped managed call checks shared by source and relocated library clients."""

PROVIDER = """
export function checked_pair(const string &$text, int $first, int $second):vector<string> {
    $items vector<string> = [$text, $text];
    if ($first !== 1 || $second !== 2) { throw new Exception("rollback"); }
    return $items;
}
export function delivered_text(const string &$text, int $copy):string {
    if ($copy === 1) { return $text; }
    return $text . "!";
}
"""

CLIENT = """
function delivery_index(int &$counter):int { $counter++; return $counter; }
function delivery_fail():int { throw new Exception("argument"); }
$source = "heap text still owned after a borrowed call";
$counter = 0;
$delivered = checked_pair(second:delivery_index($counter) + 1, text:$source, first:delivery_index($counter) - 1);
if ($counter !== 2 || $delivered[1] !== $source) { return 61; }
$delivered[0] = "keep";
try {
    $delivered = checked_pair($source, 1, 0);
    return 62;
} catch (Exception $failure) {
    if ($failure->get_message() !== "rollback" || $delivered[0] !== "keep") { return 63; }
}
try {
    $delivered = checked_pair(second:delivery_fail(), first:delivery_index($counter), text:$source);
    return 64;
} catch (Exception $failure) {
    if ($failure->get_message() !== "argument" || $counter !== 2) { return 65; }
}
checked_pair($source, 1, 2);
delivered_text($source, 0);
$copy = delivered_text($source, 1);
$source = delivered_text($source, 0);
if ($copy !== $delivered[1] || $source !== $copy . "!") { return 66; }
"""
