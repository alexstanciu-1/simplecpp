#pragma once

#include <string>
#include <vector>

namespace scpp::llvm_backend {
struct Options {
    unsigned lanes;
    unsigned level;
    bool pie;
    bool functions;
    bool data;
};

struct Unit {
    std::string input;
    std::string output;
};

struct Result {
    std::string status = "cancelled";
    std::string diagnostic;
    double parse_ms = 0;
    double optimize_ms = 0;
    double codegen_ms = 0;
};

// One result per unit in request order. The caller owns all staging paths.
std::vector<Result> compile(const Options&, const std::vector<Unit>&);
}
