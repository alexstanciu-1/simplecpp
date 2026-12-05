#pragma once
#include "string_frame.hpp"
#include <scpp/value_error.hpp>

extern "C" int64_t scpp_llvm_limit_hash_callable_string(const void*);
extern "C" void* scpp_llvm_next_key_hash_callable_string(llvm_string_frame*, const void*, int64_t*, int64_t);
extern "C" void* scpp_llvm_current_hash_callable_string(llvm_string_frame*, const void*, const int64_t*);

template<class Result, class Subject, class Replace>
void* llvm_regex_table(llvm_string_frame* frame, const void* table, const Subject& subject, const int64_t* limit,
                       int64_t* count, const int64_t* flags, int expected, int allowed, Replace replace) {
    auto bits = flags ? *flags : 0;
    if (expected < 0 ? (bits & ~int64_t(allowed)) != 0 : bits != expected)
        throw scpp::ValueError("capture flags do not match callback row");
    if (limit && *limit < -1) throw scpp::ValueError("regex limit must be -1 or nonnegative");
    Subject current = subject;
    int64_t pos = 0, total = 0;
    auto stop = scpp_llvm_limit_hash_callable_string(table);
    while (true) {
        llvm_string_frame entry;
        auto* key = static_cast<scpp::string*>(scpp_llvm_next_key_hash_callable_string(&entry, table, &pos, stop));
        if (!key) break;
        auto* callback = scpp_llvm_current_hash_callable_string(&entry, table, &pos);
        int64_t matched = 0;
        auto result = replace(*key, callback, current, count ? &matched : nullptr);
        if (!result.has_value()) return frame->own(std::move(result));
        current = result.value();
        total += matched;
    }
    auto* result = frame->own(Result{std::move(current)});
    if (count) *count = total;
    return result;
}
