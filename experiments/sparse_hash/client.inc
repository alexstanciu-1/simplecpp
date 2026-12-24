data struct Cache { public SparseProbe<string,int> $items; }
export function exercise(int $n):int {
    $table SparseProbe<int,int>;
    $written = $table->put($n,42);
    $copy = $table;
    $updated = $table->put($n,17);
    $moved = move($copy);
    if ($table->at($n) !== 17) {return -1;}
    $a Cache;
    $ok = $a->items->put($n,"long enough to require managed string allocation");
    $b = $a;
    $empty = $a->items->clear();
    if ($b->items->at($n) !== "long enough to require managed string allocation") {return -2;}
    if ($n < 0) {return $table->at(0);}
    return $moved->at($n);
}
