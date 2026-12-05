#include "cases.hpp"

Pair pair_step(Pair p) { return {p.replacement, p.expected}; }

InvoiceQuantityChange change_step(InvoiceQuantityChange c) {
    return {c.row, c.replacement, c.expected};
}

Int checked_quantity(Int* items, Int size, InvoiceQuantityChange c) {
    if (c.row < 0 || c.row >= size || c.replacement < 1) return 0;
    if (items[c.row] != c.expected) return 0;
    items[c.row] = c.replacement;
    return 1;
}

Int apply_quantity_change(Invoice& invoice, InvoiceQuantityChange c) {
    if (c.row < 0 || c.row >= static_cast<Int>(invoice.items.size()) || c.replacement < 1) return 0;
    auto item = invoice.items.at(c.row);
    if (item.quantity != c.expected) return 0;
    item.quantity = c.replacement;
    invoice.items.at(c.row) = item;
    return 1;
}

Note make_note(InvoiceQuantityChange c) { return {c, std::string(80, 'x')}; }

Int consume_note(Note n) {
    n.reason[0] = 'z';
    return n.change.expected + n.reason.size();
}

Int trace = 0;
Guard::~Guard() { trace = trace * 10 + id; }

Int consume_guard(Guard g, bool fail) {
    Guard local{2};
    if (fail) throw 7;
    return g.id;
}

Int checked_owner(std::shared_ptr<Guard> owner, Int extra) {
    if (!owner) throw 8;
    return owner->id + extra;
}

Int replace_owner(std::shared_ptr<Guard>& owner, bool fail) {
    owner.reset();
    if (fail) throw 9;
    return 4;
}

struct Hidden {
#ifdef ADD_FIELD
    Int revision = 17;
#endif
    Int quantity = 6;
};
const Hidden* sample_hidden() { static Hidden h; return &h; }
Int read_hidden(const Hidden* h) { return h->quantity; }
