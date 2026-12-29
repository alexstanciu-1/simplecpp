int cpp_item(int value) { echo value; return value; }

int cpp_rebind(mixed &value) {
    echo "K";
    value=[8];
    return 0;
}

int cpp_key() { echo "K"; return 0; }
int cpp_invalid_key() { echo "K"; return -1; }
int cpp_rhs() { echo "R"; return 7; }

void cpp_boxed(int mode) {
    mixed value=[cpp_item(1),cpp_item(2),["heap-backed nested text from C++"]];
    if (mode===1) {
        try { value[cpp_invalid_key()]=cpp_rhs(); }
        finally { echo "|",(int)value[0]; }
        return;
    }
    if (mode===2) return;
    echo "|",(int)value[0],"|",(string)value[2][0],"|";
    mixed copy=value;
    copy[0]=6;
    echo (int)value[0],(int)copy[0],"|";
    echo (int)value[cpp_rebind(value)],(int)value[0],"|";
    value[cpp_key()]=cpp_rhs();
    echo (int)value[0],"|",count(value),"|";
    mixed missing=value["missing"];
    mixed empty=[];
    echo (int)is_null(missing),(int)(value["missing"] === undefined),(int)empty->has(0),"|";
    value["01"]=4;
    value["a\0b"]=5;
    echo (int)value["0"],(int)value["01"],(int)value["a\0b"],"|";
    mixed nesting=[["saved heap-backed C++ child"],3];
    echo (string)nesting[0][cpp_rebind(nesting)],"|",(int)nesting[0];
}
