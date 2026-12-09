function show_string_keys(&raw: intentional hash<weak<Node>,string>, &cache: weak_hash<Node,string>): void {
    echo "|raw:";
    for (key in raw) { echo key, ","; }
    echo "|live:";
    for (key in cache) { echo key, ","; }
}

function show_integer_keys(&raw: intentional hash<weak<Node>,int>, &cache: weak_hash<Node,int>): void {
    echo "|raw:";
    for (key in raw) { echo key, ","; }
    echo "|live:";
    for (key in cache) { echo key, ","; }
}
