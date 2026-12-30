mixed replace(string &saved) { saved = "changed"; return "heap-side suffix"; }
string saved = "a counted text longer than inline storage\0";
mixed x = "prefix";
mixed y = saved + replace(saved);
string lhs = (string)y;
string rhs = (string)(x + "\0tail");
echo lhs, "|", saved, "|", rhs;

return 0;
