#pragma once
#include <locale.h>
#include <stdexcept>

namespace scpp::detail::json {
inline locale_t numeric_locale() {
    struct locale_owner {
        locale_t value = newlocale(LC_NUMERIC_MASK, "C", nullptr);
        locale_owner() { if (!value) throw std::runtime_error("json_numeric_locale_unavailable"); }
        ~locale_owner() { freelocale(value); }
    };
    static locale_owner owner;
    return owner.value;
}
}
