string subject(int &trace) { trace = trace * 10 + 1; return "a,b,c"; }
string delimiter(int &trace) { trace = trace * 10 + 2; return ""; }
int cap(int &trace) { trace = trace * 10 + 3; return -1; }

vector<string> values = "old".split(",");
int trace = 0;
try {
    values = subject(trace).split(delimiter(trace), cap(trace));
} finally {
    echo trace, ":", values[0], "\n";
}
return 0;
