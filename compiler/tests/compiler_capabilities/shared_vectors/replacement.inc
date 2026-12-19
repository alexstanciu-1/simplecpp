    $maybe vector<?string> = [];
    vpush<?string>($maybe,null);
    vhead<?string>($maybe,"a long string payload for replacement");
    if ($maybe[0]!=="a long string payload for replacement") {return 26;}
    vset<?string>($maybe,0,null);
    if ($maybe[0]!==null) {return 27;}
