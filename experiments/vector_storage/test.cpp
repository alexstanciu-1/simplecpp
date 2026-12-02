#ifdef SCPP_TEST_SHARED_NATIVE_STORAGE
#include "trivial_append_cursor.hpp"
using namespace scpp::detail;
using storage_byte = unsigned char;
static_assert(sizeof(void*) != 8 || sizeof(vector_storage) == 24);
#else
#include "vector_storage.hpp"
using namespace scpp::experiment;
using storage_byte = std::byte;
#endif

#include <cassert>
#include <cstdint>
#include <memory>
#include <limits>
#include <stdexcept>
#include <utility>

using word = std::int64_t;
constexpr element_layout words{sizeof(word), alignof(word), nullptr, nullptr, nullptr, nullptr};

// Stand-in for a generated descriptor for a nontrivial backend model field.
struct alignas(64) owner {
    std::shared_ptr<int> value;
    static inline int copies_left = 100;
    explicit owner(std::shared_ptr<int> p) : value(std::move(p)) {}
    owner(const owner& o) : value(o.value) {
        if (copies_left-- == 0) throw std::runtime_error("copy failure");
    }
    owner(owner&&) noexcept = default;
    owner& operator=(owner&&) noexcept = default;
};

owner* at(storage_byte* p, std::size_t i) {
    return reinterpret_cast<owner*>(p + i * sizeof(owner));
}
void destroy(storage_byte* p, std::size_t n) noexcept {
    while (n) std::destroy_at(at(p, --n));
}
constexpr element_layout owners{
    sizeof(owner), alignof(owner),
    [](storage_byte* dst, const storage_byte* src, std::size_t n) {
        std::size_t i = 0;
        try {
            for (; i < n; ++i)
                std::construct_at(at(dst, i), *reinterpret_cast<const owner*>(src + i * sizeof(owner)));
        } catch (...) {
            destroy(dst, i);
            throw;
        }
    },
    [](storage_byte* dst, storage_byte* src, std::size_t n) noexcept {
        for (std::size_t i = 0; i < n; ++i) std::construct_at(at(dst, i), std::move(*at(src, i)));
    },
    destroy,
    [](storage_byte* p, std::size_t n) noexcept {
        for (std::size_t i = 0; i < n; ++i) *at(p, i) = std::move(*at(p, i + 1));
    }
};

word& integer(vector_storage& v, std::size_t i) {
    return *reinterpret_cast<word*>(v.slot(i, sizeof(word)));
}

int main() {
    vector_storage v(words);
    for (word i = 0; i < 32; ++i) v.append_trivial(&i, sizeof(i));
    v.append_trivial(&integer(v, 7), sizeof(word));
    v.append_trivial(&integer(v, 8), sizeof(word));
    assert(integer(v, 33) == 8);
    assert(integer(v, 32) == 7);
    vector_storage old(v);
    auto replace = [&] {
        vector_storage child(words);
        word value = 5;
        child.append_copy(&value);
        v = std::move(child);
        assert(child.size() == 0);
        child.append_copy(&value);
        return 97;
    };
    const auto rhs = replace();
    integer(v, 0) = rhs;
    assert(integer(v, 0) == 97 && integer(old, 0) == 0);
    assert(old.remove(0) && integer(old, 0) == 1 && !old.remove(99));
    try { integer(v, -1); assert(false); } catch (const std::out_of_range&) {}
    try { v.reserve(std::numeric_limits<std::size_t>::max()); assert(false); }
    catch (const std::length_error&) {}
#ifdef SCPP_TEST_SHARED_NATIVE_STORAGE
    vector_storage values(words);
    word one = 1, two = 2;
    values.append_copy(&one);
    values.append_copy(&two);
    try {
        trivial_append_cursor<sizeof(word)> writer(values);
        for (unsigned i=0; i<63; ++i) writer.append_from_index(i);
        writer.append_from_index(65);
        assert(false);
    } catch (const std::out_of_range&) {}
    assert(values.size() == 65);
    for (unsigned i=0; i<65; ++i) assert(integer(values,i) == (i%2 ? two : one));
    const auto before = v.data();
    const auto capacity = v.capacity();
    if constexpr (sizeof(std::size_t) > 4) {
        try { v.reserve(UINT64_C(1) << 32); assert(false); }
        catch (const std::length_error& error) { assert(std::strcmp(error.what(),"vector_too_large") == 0); }
        assert(v.data() == before && v.capacity() == capacity && integer(v,0) == 97);
    }
#endif
    owner a(std::make_shared<int>(42));
    vector_storage handles(owners);
    handles.reserve(1); // Exercise reallocation independently of the initial growth policy.
    handles.append_copy(&a);
    assert(reinterpret_cast<std::uintptr_t>(handles.data()) % alignof(owner) == 0);
    owner::copies_left = 0;
    try { handles.append_copy(handles.data()); assert(false); } catch (const std::runtime_error&) {}
    assert(handles.capacity() == 1 && handles.size() == 1 && a.value.use_count() == 2);
    owner::copies_left = 100;
    handles.append_copy(handles.data());
    vector_storage clone(handles);
    owner::copies_left = 1;
    try { clone = handles; assert(false); } catch (const std::runtime_error&) {}
    assert(clone.size() == 2 && a.value.use_count() == 5);
    owner b(std::make_shared<int>(7));
    owner::copies_left = 100;
    handles.append_copy(&b);
    assert(handles.remove(0));
    assert(at(handles.slot(1, sizeof(owner)), 0)->value == b.value);
    try { v = handles; assert(false); } catch (const std::invalid_argument&) {}
    assert(integer(v, 0) == 97);
    handles.clear();
    clone.clear();
    assert(a.value.use_count() == 1 && b.value.use_count() == 1);
}
