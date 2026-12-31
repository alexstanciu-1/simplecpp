    $maybe vector<?string> = [];
    push_optional<?string>($maybe,null);
    head_optional<?string>($maybe,"a long string payload for replacement");
    if ($maybe[0]!=="a long string payload for replacement") {return 26;}
    set_optional<?string>($maybe,0,null);
    if ($maybe[0]!==null) {return 27;}
