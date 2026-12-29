function append_js():void {
    let child=[6];
    let row=[child];
    row[0][]=7;
    row[]=8;
    echo (int)child[1],(int)row[1];
}
function append_field_js(holder:Boxes):void { holder.rows["group"][]=56; }
