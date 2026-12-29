int cpp_key(mixed &value) { echo "K"; value=[[2]]; return 0; }
int cpp_value(mixed &value,mixed &snapshot) { echo "R"; value=[[3]]; snapshot=value; return 7; }
void from_cpp() {
    mixed value=[[1]];
    mixed prior=value;
    mixed snapshot=null;
    value[cpp_key(value)][0]=cpp_value(value,snapshot);
    echo (int)prior[0][0],(int)snapshot[0][0],(int)value[0][0];
}
