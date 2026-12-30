"""Grouped managed call checks shared by source and relocated library clients."""

PROVIDER = """
export function checked_pair(const string &$text, int $first, int $second):vector<string> {
    $items vector<string> = [$text, $text];
    if ($first !== 1 || $second !== 2) { throw new Exception("rollback"); }
    return $items;
}
export function delivered_text(const string &$text, int $delivery_copy):string {
    if ($delivery_copy === 1) { return $text; }
    return $text . "!";
}
"""

CLIENT = """
function delivery_index(int &$delivery_counter):int { $delivery_counter++; return $delivery_counter; }
function delivery_fail():int { throw new Exception("argument"); }
$delivery_source = "heap text still owned after a borrowed call";
$delivery_counter = 0;
$delivery_delivered = checked_pair(second:delivery_index($delivery_counter) + 1, text:$delivery_source, first:delivery_index($delivery_counter) - 1);
if ($delivery_counter !== 2 || $delivery_delivered[1] !== $delivery_source) { return 61; }
$delivery_delivered[0] = "keep";
try {
    $delivery_delivered = checked_pair($delivery_source, 1, 0);
    return 62;
} catch (Exception $delivery_failure) {
    if ($delivery_failure->get_message() !== "rollback" || $delivery_delivered[0] !== "keep") { return 63; }
}
try {
    $delivery_delivered = checked_pair(second:delivery_fail(), first:delivery_index($delivery_counter), text:$delivery_source);
    return 64;
} catch (Exception $delivery_failure) {
    if ($delivery_failure->get_message() !== "argument" || $delivery_counter !== 2) { return 65; }
}
checked_pair($delivery_source, 1, 2);
delivered_text($delivery_source, 0);
$delivery_copy = delivered_text($delivery_source, 1);
$delivery_source = delivered_text($delivery_source, 0);
if ($delivery_copy !== $delivery_delivered[1] || $delivery_source !== $delivery_copy . "!") { return 66; }
"""
