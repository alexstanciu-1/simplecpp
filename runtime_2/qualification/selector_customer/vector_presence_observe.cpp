#include "writer.hpp"
#include <cstdio>
#include <string_view>

namespace catalog = grid_mask::selectors::catalog_grid;

int main(int argc, char** argv)
{
    if (argc != 3 || std::string_view(argv[1]) != "picked") return 2;
    const std::string_view wire(argv[2]);
    const auto result = catalog::decode<catalog::selection::use_picked>(
        scpp::string{wire.data(), static_cast<scpp::int64>(wire.size())});
    if (!result) {
        const auto text = result.error().get_message();
        std::fputs("error|", stdout);
        std::fwrite(text.data(), 1, text.size(), stdout);
        return 0;
    }
    const auto& rows = result->Rows;
    if (!rows) {
        std::fputs("omitted", stdout);
        return 0;
    }
    std::printf("rows:%zu", rows->size());
    for (const auto& cell: *rows) {
        if (cell.Label) {
            std::putchar('|');
            std::fwrite(cell.Label->data(), 1, cell.Label->size(), stdout);
        }
        if (!cell.Value) std::fputs(":omitted", stdout);
        else if (!*cell.Value) std::fputs(":null", stdout);
        else std::printf(":%lld", static_cast<long long>(**cell.Value));
    }
}
