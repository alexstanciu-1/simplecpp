string subject(int &trace) { trace = trace * 10 + 1; return "a,b,c"; }
string delimiter(int &trace) { trace = trace * 10 + 2; return ","; }
int cap(int &trace) { trace = trace * 10 + 3; return 2; }
string change_text(string &value) { value = "new"; return ","; }
string change_values(vector<string> &values) { values[0] = "changed"; return "|"; }

echo join("a::b::::c::".split("::"), "|"), ";";
echo join("a,b,c".split(",", 2), "|"), ":", count("a,b,c".split(",", 0)), ";";
vector<string> binary = "a\0\0b\0".split("\0");
echo count(binary), ":", join(binary, "\0"), ";";
echo count("".split(",")), ":", join("".split(","), "|"), ";";
int trace = 0;
echo join(subject(trace).split(delimiter(trace), cap(trace)), "|"), ":", trace, ";";
string text = "old,rest";
echo join(text.split(change_text(text)), "|"), ":", text, ";";
vector<string> values = "one,two".split(",");
echo join(values, change_values(values)), ":", values[0];
return 0;
