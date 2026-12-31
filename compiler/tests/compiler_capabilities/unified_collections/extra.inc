class Node {public int $n;}
function additional():int {
    $b vector<bool> = [false,true];
    fill<bool>($b,true);
    if (!read_item<bool>($b,0) || tally<bool>($b)!==2) {return 31;}
    $u vector<uint32> = [0,1];
    fill<uint32>($u,4000000000);
    if ((int)read_item<uint32>($u,1)!==4000000000 || tally<uint32>($u)!==2) {return 32;}
    $c = new Node();
    $c->n = 19;
    $nodes vector<Node> = [$c];
    grow<Node>($nodes,4);
    $prev = read_item<Node>($nodes,2);
    $other = new Node();
    fill<Node>($nodes,$other);
    if ($prev->n!==19 || $nodes[0]->n!==0) {return 33;}
    $w = weak($c);
    $refs vector<weak<Node>> = [];
    $refs[]=$w;
    $taken = read_item<weak<Node>>($refs,0);
    $refs->clear();
    if (lock($taken)===null) {return 34;}
    $prev=$other;
    $c=$other;
    if (lock($taken)!==null) {return 35;}
    $src hash<string,int> = [];
    $src[1]="saved";
    $copy=snapshot<hash<string,int>>($src);
    $copy[1]="changed";
    if ($src[1]!=="saved") {return 36;}
    $vals vector<?int> = [null,4];
    if (read_item<?int>($vals,0)!==null || read_item<?int>($vals,1)!==4) {return 37;}
    return 0;
}
