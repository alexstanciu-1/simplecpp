#include "cases.hpp"
#include <iostream>

extern "C" Int scalar_path(Int x) {
    auto p = pair_step({x, 7});
    auto c = change_step({0, p.expected, p.replacement});
    Int row = x;
    return checked_quantity(&row, 1, c) ? row : -1;
}

extern "C" Int dynamic_path(Int x, Int replacement) {
    auto p = pair_step({x, replacement});
    auto c = change_step({0, p.expected, p.replacement});
    Int row = x;
    return checked_quantity(&row, 1, c) ? row : -1;
}

extern "C" Int opaque_path(const Hidden* h) { return read_hidden(h); }

extern "C" Int guard_path(bool fail) {
    Guard outer{3};
    try { return consume_guard(Guard{1}, fail); }
    catch (int code) { return -code; }
}

Int owner_path(std::shared_ptr<Guard>& owner, bool fail) {
    // Explicit source sequencing. The second operand invalidates the original slot.
    auto saved = owner;
    auto extra = replace_owner(owner, fail);
    return checked_owner(std::move(saved), extra);
}

int main() {
    std::cout << "scalar " << scalar_path(5) << '\n';
    std::cout << "dynamic " << dynamic_path(5, 8) << " " << dynamic_path(5, 0) << "\n";
    Invoice invoice{{{std::string(80, 'a'), 2, 99}}};
    for (auto c : {InvoiceQuantityChange{-1,2,3}, {1,2,3}, {0,2,0}, {0,1,3}, {0,2,3}, {0,2,4}}) {
        Int result = apply_quantity_change(invoice, c);
        const auto& row = invoice.items[0];
        std::cout << "invoice " << result << " " << row.quantity << " " << row.price
                  << " " << (row.description == std::string(80, 'a')) << '\n';
    }
    Invoice empty;
    std::cout << "empty " << apply_quantity_change(empty, {0,2,3}) << '\n';
    auto note = make_note({0,2,3});
    auto size = consume_note(note);
    std::cout << "note " << size << " " << note.reason[0] << '\n';
    for (bool fail : {false,true}) {
        trace = 0;
        Int result = guard_path(fail);
        std::cout << "guard " << result << " " << trace << '\n';
    }
    for (int mode : {0,1,2}) {
        trace = 0;
        std::shared_ptr<Guard> owner;
        if (mode != 2) owner = std::make_shared<Guard>(5);
        Int result;
        try { result = owner_path(owner, mode == 1); }
        catch (int code) { result = -code; }
        std::cout << "owner " << result << " " << trace << " " << bool(owner) << '\n';
    }
    std::cout << "opaque " << opaque_path(sample_hidden()) << '\n';
}
