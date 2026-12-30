function subject(&trace: int): string { trace = trace * 10 + 1; return "a,b,c"; }
function delimiter(&trace: int): string { trace = trace * 10 + 2; return ""; }
function cap(&trace: int): int { trace = trace * 10 + 3; return 4294967296; }

let values: vector<string> = "old".split(",");
let trace: int = 0;
try {
    values = subject(trace).split(delimiter(trace), cap(trace));
} finally {
    echo trace, ":", values[0], "\n";
}
return 0;
