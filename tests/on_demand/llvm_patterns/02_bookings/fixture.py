"""Two representations of the same rules, without CLI or ownership dependencies."""
def expected(seed, extra=0):
    # Independent closed form per row. Each accepted price covers the revised quantity.
    return sum((100+extra+(seed+i*37)%997)*(2+((seed+i*37)%997 >= 500)) for i in range(30000))


def fixture(records, unity=False):
    rules = """
function reserve(int &$left):int {
    if ($left === 0) { return 0; }
    $left--; return 1;
}
function cancel(int &$left):int {
    if ($left !== 0) { return 0; }
    $left++; return 1;
}
"""
    if records:
        rules += """
struct Price { public int $amount = 0; }
struct Quote { public int $price = 0; public int $quantity = 1; }
struct Change { public int $row = 0; public int $expected = 1; public int $replacement = 2; }
function rate(int $n):Price {
    $p Price; $p->amount=100+$n; return $p;
}
function quote(Price $p):Quote {
    $q Quote; $q->price=$p->amount; return $q;
}
function request(int $n):Change {
    $c Change; if ($n >= 500) { $c->replacement=3; } return $c;
}
function revise(Quote $q, Change $c):Quote {
    if ($c->row !== 0 || $c->replacement < 1 || $c->expected !== $q->quantity) { return $q; }
    $q->quantity=$c->replacement; return $q;
}
"""
        update = """
        $price=rate($n);
        $original=quote($price);
        $change=request($n);
        $updated=revise($original,$change);
        if ($original->quantity !== 1 || $updated->quantity !== $change->replacement) { return 3; }
        $stale Change=$change;
        $stale->replacement=9;
        $checked=revise($updated,$stale);
        if ($checked->quantity !== $change->replacement || $checked->price !== $price->amount) { return 4; }
        $total=$total+$checked->price*$checked->quantity;
"""
    else:
        rules += """
function rate(int $n):int { return 100+$n; }
function quote(int $p):int { return $p; }
function request(int $n):int { if ($n >= 500) { return 3; } return 2; }
function revise(int $quantity,int $row,int $expected,int $replacement):int {
    if ($row !== 0 || $replacement < 1 || $expected !== $quantity) { return $quantity; }
    return $replacement;
}
"""
        update = """
        $price=rate($n);
        $booked=quote($price);
        $change=request($n);
        $original int=1;
        $updated=revise($original,0,1,$change);
        if ($original !== 1 || $updated !== $change) { return 3; }
        $checked=revise($updated,0,1,9);
        if ($checked !== $change || $booked !== $price) { return 4; }
        $total=$total+$booked*$checked;
"""
    booking = """
function bookings(int $seed):int {
    $left int=1; $i int=0; $total int=0; $n int=$seed;
    while ($i < 30000) {
        if (reserve($left) !== 1 || $left !== 0) { return 1; }
        if (reserve($left) !== 0 || $left !== 0) { return 2; }
""" + update + """
        if (cancel($left) !== 1 || $left !== 1) { return 5; }
        $n=$n+37;
        if ($n >= 997) { $n=$n-997; }
        $i++;
    }
    return $total;
}
"""
    if records in ("reuse","cycle"):
        rules += """
class Invoice { public int $quantity=1; }
function post(Invoice $bill, Quote $q):int {
    $bill->quantity=$q->quantity;
    return $bill->quantity;
}
"""
        marker="while ($i" if records=="reuse" else "$price=rate"
        booking=booking.replace(marker,"$bill=new Invoice(); "+marker)
        booking=booking.replace("$total=$total+$checked->price*$checked->quantity;", """
        $posted=post($bill,$checked);
        if ($bill->quantity !== $checked->quantity || $posted !== $checked->quantity) { return 6; }
        $total=$total+$checked->price*$posted;""")
    entry = f"""
$sum=bookings(17);
if ($sum === {expected(17)}) {{ return 8; }}
if ($sum === {expected(17,1)}) {{ return 9; }}
return 10;
"""
    return dict(main=rules+booking+entry) if unity else dict(main=entry,booking=booking,rules=rules)
