#include <cassert>
#include "catalog.hpp"

int main() {
    App::selected::row_batch rows;
#ifdef CURRENT_CPP
    auto owner = App::make_amounts_(UINT64_MAX);
    auto& model = *owner.operator->();
    constexpr auto selection = catalog::selection::use_amounts;
    catalog::bind_rows(model, selection, 1, rows);
    auto wire = catalog::encode_selected(model, selection).value();
    auto decode = catalog::decode_selected<selection>;
#else
    auto* owner = fn_make_amounts(UINT64_MAX);
    scpp_ir::scope_drop guard{owner, scpp_ir::drop_shared};
    auto* model = catalog::borrow(owner);
    catalog::bind_rows(model, 1, rows);
    auto wire = catalog::encode_selected(model).value();
    auto decode = catalog::decode_selected;
#endif
    assert(rows.rows.size() == 1 && rows.cells.size() == 6);
    assert(std::get<scpp::int64>(rows.cells[0].value) == INT8_MIN);
    assert(std::get<scpp::int64>(rows.cells[1].value) == INT16_MIN);
    assert(std::get<scpp::int64>(rows.cells[2].value) == INT32_MIN);
    assert(std::get<std::uint64_t>(rows.cells[3].value) == UINT16_MAX);
    assert(std::get<std::uint64_t>(rows.cells[4].value) == UINT32_MAX);
    assert(std::get<std::uint64_t>(rows.cells[5].value) == UINT64_MAX);
    assert(std::string_view(wire.data(), wire.size()) ==
        R"({"small":-128,"medium":-32768,"balance":-2147483648,"count":65535,"total":4294967295,"stamp":18446744073709551615})");
    auto value = decode(wire).value();
    assert(value.small == INT8_MIN && value.medium == INT16_MIN && value.balance == INT32_MIN);
    assert(value.count == UINT16_MAX && value.total == UINT32_MAX && value.stamp == UINT64_MAX);
    auto opposite = decode(scpp::string(R"({"small":127,"medium":32767,"balance":2147483647,"count":0,"total":0})")).value();
    assert(opposite.small == INT8_MAX && opposite.medium == INT16_MAX && opposite.balance == INT32_MAX);
    assert(opposite.count == 0 && opposite.total == 0);
    for (auto invalid : {R"({"small":-129})", R"({"small":128})", R"({"medium":-32769})", R"({"medium":32768})",
                         R"({"balance":-2147483649})", R"({"balance":2147483648})", R"({"count":-1})",
                         R"({"count":65536})", R"({"total":-1})", R"({"total":4294967296})", R"({"stamp":18446744073709551616})", R"({"stamp":-1})"}) {
        assert(!decode(scpp::string(invalid)));
    }
}
