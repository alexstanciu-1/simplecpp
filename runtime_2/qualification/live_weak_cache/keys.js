function show_keys(&cache: weak_hash<Subject,string>): void {
    for (key in cache) { echo key, ","; }
    echo "|\n";
}
