#pragma once

#include <cstdint>
#include <memory>
#include <string>
#include <vector>

using Int = std::int64_t;
struct Pair { Int expected, replacement; };
struct InvoiceQuantityChange { Int row, expected, replacement; };
struct Item { std::string description; Int quantity, price; };
struct Invoice { std::vector<Item> items; };
struct Note { InvoiceQuantityChange change; std::string reason; };
struct Guard {
    Int id;
    ~Guard();
};
struct Hidden;
extern Int trace;
extern "C" {
Pair pair_step(Pair);
InvoiceQuantityChange change_step(InvoiceQuantityChange);
Int checked_quantity(Int*, Int, InvoiceQuantityChange);
Int apply_quantity_change(Invoice&, InvoiceQuantityChange);
Int consume_guard(Guard, bool);
Int read_hidden(const Hidden*);
const Hidden* sample_hidden();
}
Note make_note(InvoiceQuantityChange);
Int consume_note(Note);
Int checked_owner(std::shared_ptr<Guard>, Int);
Int replace_owner(std::shared_ptr<Guard>&, bool);
