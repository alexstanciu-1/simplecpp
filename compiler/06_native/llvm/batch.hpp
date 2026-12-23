#pragma once

#include <map>
#include <string>
#include <vector>

namespace scpp::llvm_backend {
struct Options {
    unsigned lanes;
    unsigned level;
    bool pie;
    bool functions;
    bool data;
    std::string bitcode;
};

struct Unit {
    std::string input;
    std::string output;
    // True permits replacing an existing available_externally definition.
    std::map<std::string, bool> symbols;
};

struct Result {
    std::string status = "cancelled";
    std::string diagnostic;
    unsigned imported = 0;
    double import_ms = 0;
    double parse_ms = 0;
    double optimize_ms = 0;
    double codegen_ms = 0;
};

// One result per unit in request order. The caller owns all staging paths.
std::vector<Result> compile(const Options&, const std::vector<Unit>&);
}
