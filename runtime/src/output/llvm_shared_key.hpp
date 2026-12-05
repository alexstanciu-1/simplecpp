#pragma once
#include "../hash/hash_storage.hpp"
#include <memory>

struct fields;
namespace {
struct shared_key_policy {
    static uint64_t hash_key(const std::shared_ptr<fields>& key) noexcept { return scpp::detail::hash_pointer(key.get()); }
    static bool equal_key(const std::shared_ptr<fields>& a, const std::shared_ptr<fields>& b) noexcept { return a.get() == b.get(); }
};
template<class T> using shared_key_table = scpp::detail::hash_table<std::shared_ptr<fields>, T, shared_key_policy>;
}
