void cpp_add_text() {
    mixed row=[["left"]];
    mixed suffix="right";
    row[0][0]+=suffix;
    echo (string)row[0][0];
}
