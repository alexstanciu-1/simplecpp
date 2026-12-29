function replace(&saved:string):dynamic { saved = "changed"; return "heap-side suffix"; }
let saved:string = "a counted text longer than inline storage\0";
let x:dynamic = "prefix";
let y:dynamic = saved + replace(saved);
let lhs:string = (string)y;
let rhs:string = (string)(x + "\0tail");
echo lhs, "|", saved, "|", rhs;

return 0;
