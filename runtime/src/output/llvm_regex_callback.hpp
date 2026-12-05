#pragma once
#include <scpp/string/type.hpp>

extern "C" void scpp_llvm_regex_apply(const void*, void*, scpp::string*);

template<class Row>
scpp::string llvm_regex_callback(const void* target, Row row) {
    scpp::string output;
    scpp_llvm_regex_apply(target, &row, &output);
    return output;
}
