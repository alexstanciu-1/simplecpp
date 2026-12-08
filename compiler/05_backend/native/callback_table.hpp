#ifndef SCPP_IR_CALLBACK_TABLE_HPP
#define SCPP_IR_CALLBACK_TABLE_HPP
#include <functional>

namespace scpp_ir {
// The publication reads this view synchronously. Each yielded callable owns its selected entry.
template<class Row>
struct callback_table_view {
    const callable_hash& table;
    std::function<scpp::string(Row&, scpp::application_control*&)> invoke;
    struct iteration_output { std::function<scpp::string(Row)> value; };

    int64_t iteration_limit() const { return table.iteration_limit(); }
    bool iteration_next(scpp::int64& pos, scpp::int64 stop, scpp::string& key, iteration_output& out) const {
        strong_key owner(nullptr);
        int64_t index = pos;
        if (!table.advance(index, stop, &key, &owner)) return false;
        out.value = [call = invoke, held = static_cast<strong_key&&>(owner)](Row row) mutable {
            return call(row, held.control);
        };
        pos = index;
        return true;
    }
};
template<class Row, class Invoke>
auto callback_table(const callable_hash& table, Invoke invoke) {
    return callback_table_view<Row>{table, invoke};
}
}
#endif
