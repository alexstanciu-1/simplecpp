function js_key(&value:dynamic):int { echo "K"; value=[[2]]; return 0; }
function js_value(&value:dynamic,&snapshot:dynamic):int { echo "R"; value=[[3]]; snapshot=value; return 7; }
function from_js():void {
    let value=[[1]];
    let prior=value;
    let snapshot:dynamic=null;
    value[js_key(value)][0]=js_value(value,snapshot);
    echo (int)prior[0][0],(int)snapshot[0][0],(int)value[0][0];
}
