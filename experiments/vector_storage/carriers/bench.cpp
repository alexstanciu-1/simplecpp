#include "carriers.hpp"
#include <algorithm>
#include <array>
#include <bit>
#include <cassert>
#include <chrono>
#include <cstdio>
#include <random>
#include <stdexcept>
#include <string_view>
#include <vector>

namespace trial {
template<class T>
T& item(vector_storage& v, std::size_t i) {
    return *reinterpret_cast<T*>(v.slot(i, sizeof(T)));
}

template<class T>
constexpr scpp::experiment::element_layout layout_for() {
    scpp::experiment::element_layout l{sizeof(T), alignof(T), nullptr, nullptr, nullptr, nullptr};
    if constexpr (!std::is_trivially_copyable_v<T>) {
        static_assert(std::is_nothrow_move_constructible_v<T> && std::is_nothrow_move_assignable_v<T>);
        l.copy = [](std::byte* d, const std::byte* s, std::size_t n) {
            if constexpr (!std::is_copy_constructible_v<T>) throw std::logic_error("move-only element");
            else {
                static_assert(std::is_nothrow_copy_constructible_v<T>);
                for (std::size_t i = 0; i < n; ++i)
                    ::new (d + i*sizeof(T)) T(*reinterpret_cast<const T*>(s + i*sizeof(T)));
            }
        };
        l.move = [](std::byte* d, std::byte* s, std::size_t n) noexcept {
            for (std::size_t i = 0; i < n; ++i)
                ::new (d + i*sizeof(T)) T(std::move(*reinterpret_cast<T*>(s + i*sizeof(T))));
        };
        l.destroy = [](std::byte* p, std::size_t n) noexcept {
            while (n) std::destroy_at(reinterpret_cast<T*>(p + --n*sizeof(T)));
        };
        l.shift_left = [](std::byte* p, std::size_t n) noexcept {
            for (std::size_t i = 0; i < n; ++i)
                *reinterpret_cast<T*>(p + i*sizeof(T)) = std::move(*reinterpret_cast<T*>(p + (i+1)*sizeof(T)));
        };
    }
    return l;
}

template<class T> inline constexpr auto layout = layout_for<T>();
template<class T> void insert(vector_storage& v, T value) {
    ::new (v.fresh_slot(sizeof(T))) T(std::move(value));
    v.finish_append();
}

template<std::size_t W, std::size_t A, int Tag=0>
struct alignas(A) model { unsigned char data[W]; };

template<int method, class T> void duplicate(vector_storage& v, std::size_t index) {
    const auto& src = item<T>(v, index);
    if constexpr (method == 0) v.append_copy(&src);
    else if constexpr (method == 1) insert(v, T(src));
    else if constexpr (requires { src.data; })
        append(v, std::bit_cast<bytes<sizeof(T),alignof(T)>>(src));
    else append(v, src);
}

using unique = std::unique_ptr<int>;
template<int method> void move_entry(vector_storage& v, std::size_t index) {
    if constexpr (method == 2) transfer(v, index, layout<unique>);
    else {
        v.check_index(index);
        auto dst = v.fresh_slot(sizeof(unique));
        ::new (dst) unique(std::move(item<unique>(v, index)));
        v.finish_append();
    }
}

void lifetimes() {
    int destroyed = 0;
    auto owner = std::shared_ptr<int>(new int(12), [&](int* p){ ++destroyed; delete p; });
    // The view points at a different address from the managed allocation.
    int field = 73;
    strong view(owner, &field);
    weak observer(view);
    vector_storage s(layout<strong>), w(layout<weak>);
    insert(s, view);
    insert(w, observer);
    view.reset();
    owner.reset();
    duplicate<2,strong>(s, 0);
    duplicate<2,weak>(w, 0);
    assert(observer.use_count() == 2 && item<weak>(w,1).lock().get() == &field);
    s.remove(0);
    assert(observer.use_count() == 1);
    s.clear();
    assert(destroyed == 1 && observer.expired());
    duplicate<2,weak>(w, 0);
    assert(item<weak>(w,2).expired() && !observer.owner_before(item<weak>(w,2))
           && !item<weak>(w,2).owner_before(observer));

    vector_storage u(layout<unique>);
    auto p = std::make_unique<int>(21);
    auto expected = p.get();
    insert(u, std::move(p));
    try { move_entry<2>(u,1); assert(false); } catch (const std::out_of_range&) {}
    assert(item<unique>(u,0).get() == expected);
    move_entry<2>(u,0);
    assert(!item<unique>(u,0) && item<unique>(u,1).get() == expected);
    try { vector_storage copy(u); assert(false); } catch (const std::logic_error&) {}
}

constexpr unsigned count = 2048;
int referent = 17;

template<class T> T seed(const strong& anchor, unsigned i) {
    if constexpr (requires(T v) { v.data; }) {
        T v;
        for (unsigned j=0; j<sizeof(T); ++j) v.data[j] = static_cast<unsigned char>(i*31+j);
        return v;
    } else if constexpr (std::is_same_v<T,void*>) return i ? anchor.get() : nullptr;
    else if constexpr (std::is_same_v<T,unique>) return std::make_unique<int>(i);
    else return i ? T(anchor) : T{};
}

template<class T> T& item(std::vector<T>& v, std::size_t index) { return v.at(index); }

template<class T, class Buffer> void verify(Buffer& v, const strong& anchor) {
    for (unsigned i=0; i<count; ++i) {
        auto& got = item<T>(v,i);
        if constexpr (requires { got.data; }) {
            auto expected = seed<T>(anchor,i%4);
            assert(std::memcmp(&got,&expected,sizeof(T)) == 0);
        } else if constexpr (std::is_same_v<T, unique>) {
            if (i < count-4) assert(!got);
            else assert(got && *got == int(i%4));
        } else if constexpr (std::is_same_v<T, void*>) assert(got == seed<T>(anchor,i%4));
        else if constexpr (std::is_same_v<T,strong>) assert(got == seed<T>(anchor,i%4));
        else assert(got.lock() == seed<T>(anchor,i%4).lock());
    }
}

template<class T,int method> double sample(bool reserved, int repeats, const strong& anchor) {
    double elapsed = 0;
    for (int rep=0; rep<repeats; ++rep) {
        auto v = [] {
            if constexpr (method == 3) return std::vector<T>{};
            else return vector_storage(layout<T>);
        }();
        if (reserved) v.reserve(count);
        for (unsigned i=0; i<4; ++i) {
            if constexpr (method == 3) v.push_back(seed<T>(anchor,i));
            else insert(v,seed<T>(anchor,i));
        }
        auto start = std::chrono::steady_clock::now();
        for (unsigned i=4; i<count; ++i) {
            if constexpr (method == 3) {
                if constexpr (std::is_same_v<T,unique>) v.push_back(std::move(v.at(i-4)));
                else v.push_back(v.at(i-4));
            } else if constexpr (std::is_same_v<T,unique>) move_entry<method>(v,i-4);
            else duplicate<method,T>(v,i-4);
        }
        auto end = std::chrono::steady_clock::now();
        elapsed += std::chrono::duration<double,std::nano>(end-start).count();
        verify<T>(v,anchor);
    }
    return elapsed/((count-4)*repeats);
}

template<class T> void measure(const char* label, bool quick) {
    strong anchor = std::make_shared<int>(referent);
    std::mt19937 rng(31);
    for (bool reserved : {true,false}) {
        std::array<std::vector<double>,4> times;
        std::array order{0,1,2,3};
        for (int round=0; round<(quick ? 1:10); ++round) {
            std::shuffle(order.begin(),order.end(),rng);
            for (int method:order) {
                if (method==0 && std::is_same_v<T,unique>) continue;
                const std::array runners{sample<T,0>, sample<T,1>, sample<T,2>, sample<T,3>};
                auto run = runners[method];
                auto ns = run(reserved,quick ? 1:32,anchor);
                if (round || quick) times[method].push_back(ns);
            }
        }
        std::printf("%s,%zu,%zu,%s",label,sizeof(T),alignof(T),reserved?"reserved":"growing");
        for (auto& samples:times) {
            if (samples.empty()) std::printf(",NA");
            else { std::sort(samples.begin(),samples.end()); std::printf(",%.3f",samples[samples.size()/2]); }
        }
        std::puts("");
    }
}
}
int main(int argc,char**) {
    using namespace trial;
    lifetimes();
    const bool quick = argc>1;
    std::puts("case,width,alignment,capacity,address,typed,carrier,std_vector");
#define RUN(W,A) measure<model<W,A>>("bytes" #W,quick)
    RUN(1,1); RUN(2,2); RUN(3,1); RUN(4,4); RUN(5,1); RUN(6,2); RUN(7,1); RUN(8,8);
    RUN(8,1); RUN(16,8);
    measure<void*>("pointer",quick);
    measure<strong>("shared",quick);
    measure<weak>("weak",quick);
    measure<unique>("unique",quick);
}
