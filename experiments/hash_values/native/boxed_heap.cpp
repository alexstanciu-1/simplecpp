// Retained and peak usable bytes for incremental inserts, including the container owner.
// Sparse integer keys exercise the same paths without charging the process-wide string pool.
#include "mixed_value.hpp"
#include "dynamic_value.hpp"
#include <scpp/hashes.hpp>
#include <cstdio>
#include <cstdlib>

void heap_start();
std::size_t heap_live();
void heap_report(std::size_t);

template<class T> void boxed(const char* label, bool dense) {
    std::printf("%s ", label);
    heap_start();
    std::size_t retained;
    {
        T rows = T::container();
        for (int i = 0; i < 1024; ++i) rows.set(i * (dense ? 1 : 2), T::integer(i));
        for (int i = 0; i < 1024; ++i)
            if (rows.read(i * (dense ? 1 : 2)).get_integer() != i) std::abort();
        retained = heap_live();
    }
    heap_report(retained);
    std::puts("");
}

int main() {
    std::printf("typed-sparse ");
    heap_start();
    std::size_t retained;
    {
        scpp::hash_int64_int64 rows;
        for (scpp::int64 i = 0; i < 1024; ++i) rows.set(i * scpp::int64{2}, i);
        for (scpp::int64 i = 0; i < 1024; ++i)
            if (rows.at(i * scpp::int64{2}) != i) std::abort();
        retained = heap_live();
    }
    heap_report(retained);
    std::puts("");
    boxed<scpp::detail::mixed_value>("mixed-dense", true);
    boxed<scpp::detail::mixed_value>("mixed-sparse", false);
    boxed<scpp::detail::dynamic_value>("dynamic-dense", true);
    boxed<scpp::detail::dynamic_value>("dynamic-sparse", false);
}
