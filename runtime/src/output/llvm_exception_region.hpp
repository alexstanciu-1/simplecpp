#pragma once
#include "string_frame.hpp"
#include <scpp/exception.hpp>

using llvm_region_body = int32_t (*)(llvm_string_frame*, void*, llvm_string_frame*, void*, scpp::exception*);

// Each lexical region unwinds its own temporaries before the next sibling starts.
// A selected return is stored in the enclosing frame while finally executes.
extern "C" int32_t scpp_llvm_try(llvm_string_frame* saved, void* env, void* result,
                                 llvm_region_body body, llvm_region_body handler, llvm_region_body finalizer) {
    auto run = [&](llvm_region_body region, scpp::exception* caught = nullptr) {
        llvm_string_frame locals;
        return region(&locals, env, saved, result, caught);
    };
    const auto mark = saved->values.size();
    try {
        int32_t exit;
        try {
            try {
                exit = run(body);
            } catch (scpp::exception& error) {
                if (!handler) throw;
                exit = run(handler, &error);
            }
        } catch (...) {
            if (finalizer) run(finalizer);
            throw;
        }
        if (finalizer) run(finalizer);
        return exit;
    } catch (...) {
        while (saved->values.size() > mark) saved->values.pop_back();
        throw;
    }
}
