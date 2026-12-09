#include "native_models.hpp"
using Invoice = App::scpp_records::InvoiceData;
enum class Selection { id, shallow, recursive };
#include <scpp/json/encode_fields.hpp>
#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <vector>

#ifdef DIRECT
#include "direct.hpp"
#else
#include "catalog.hpp"
namespace catalog = App::selectors::catalog_invoice;
static auto encode(const Invoice& invoice, Selection selection) {
    constexpr catalog::selection choices[] = {catalog::selection::use_id,
        catalog::selection::use_shallow, catalog::selection::use_recursive};
    return catalog::encode_selected(invoice, choices[static_cast<int>(selection)]);
}
#endif

int main(int argc, char** argv) {
    if (argc != 4) return 2;
    const auto selection = static_cast<Selection>(std::atoi(argv[1]));
    const int width = std::atoi(argv[2]), repetitions = std::atoi(argv[3]);
    std::vector<decltype(App::make_invoice_(0, 0))> invoices;
    for (int i = 0; i < 256; ++i)
        invoices.push_back(App::make_invoice_(i, i % 16 == 0 ? 0 : width));
    auto batch = [&] {
        std::size_t bytes = 0;
        for (const auto& owner : invoices) {
            auto result = encode(*owner.operator->(), selection);
            const auto& json = result.value();
            if (!repetitions) std::puts(json.data());
            bytes += json.size();
        }
        return bytes;
    };
    if (!repetitions) { batch(); return 0; }
    for (int i = 0; i < 3; ++i) batch();
    std::size_t bytes = 0;
    const auto start = std::chrono::steady_clock::now();
    for (int i = 0; i < repetitions; ++i) bytes += batch();
    const auto seconds = std::chrono::duration<double>(std::chrono::steady_clock::now() - start).count();
    std::printf("%.9f %zu\n", seconds, bytes);
}
