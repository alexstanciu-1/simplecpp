function js_item(value:int):int { echo value; return value; }

function js_rebind(&value:dynamic):int {
    echo "K";
    value=[8];
    return 0;
}

function js_key():int { echo "K"; return 0; }
function js_invalid_key():int { echo "K"; return -1; }
function js_rhs():int { echo "R"; return 7; }

function js_boxed(mode:int):void {
    let value=[js_item(1),js_item(2),["heap-backed nested text from JavaScript"]];
    if (mode===2) {
        try { value[js_invalid_key()]=js_rhs(); }
        finally { echo "|",(int)value[0]; }
        return;
    }
    echo "|",(int)value[0],"|",(string)value[2][0],"|";
    let copy=value;
    copy[0]=6;
    echo (int)value[0],(int)copy[0],"|";
    echo (int)value[js_rebind(value)],(int)value[0],"|";
    value[js_key()]=js_rhs();
    echo (int)value[0],"|",count(value),"|";
    let empty=[];
    echo (int)!value.has("missing"),(int)(value["missing"] === undefined),(int)empty.has(0),"|";
    value["01"]=4;
    value["a\0b"]=5;
    echo (int)value["0"],(int)value["01"],(int)value["a\0b"],"|";
    let nesting=[["saved heap-backed JavaScript child"],3];
    echo (string)nesting[0][js_rebind(nesting)],"|",(int)nesting[0];
}
