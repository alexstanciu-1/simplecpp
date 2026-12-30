function subject(&trace: int): string { trace = trace * 10 + 1; return "a,b,c"; }
function delimiter(&trace: int): string { trace = trace * 10 + 2; return ","; }
function cap(&trace: int): int { trace = trace * 10 + 3; return 2; }
function change_text(&value: string): string { value = "new"; return ","; }
function change_values(&values: vector<string>): string { values[0] = "changed"; return "|"; }

echo "a::b::::c::".split("::").join("|"), ";";
echo "a,b,c".split(",", 2).join("|"), ":", count("a,b,c".split(",", 0)), ";";
let binary: vector<string> = "a\0\0b\0".split("\0");
echo count(binary), ":", binary.join("\0"), ";";
echo count("".split(",")), ":", "".split(",").join("|"), ";";
let trace: int = 0;
echo subject(trace).split(delimiter(trace), cap(trace)).join("|"), ":", trace, ";";
let text: string = "old,rest";
echo text.split(change_text(text)).join("|"), ":", text, ";";
let values: vector<string> = "one,two".split(",");
echo values.join(change_values(values)), ":", values[0], ";";
echo "a,b,c".split(",", 4294967298).join("|"), ":", count("a,b,c".split(",", 4294967296)),
    ":", "a,b,c".split(",", -1).join("|"), ":", count("a,b,c".split(",", -9223372036854775807 - 1));
return 0;
