function protected_js(): Iterator<int> {
    try { yield 9; }
    finally { echo "J"; }
}
