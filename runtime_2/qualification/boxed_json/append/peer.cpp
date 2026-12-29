int replacement_cpp(mixed &row) { echo "P"; row=[[4]]; return 5; }
void append_cpp() {
    mixed row=[[1]];
    mixed prior=row;
    row[0][]=replacement_cpp(row);
    echo (int)prior[0][0],(int)row[0][0],(int)row[0][1];
}
void append_field_cpp(Boxes holder) { holder->rows["group"][]=55; }
