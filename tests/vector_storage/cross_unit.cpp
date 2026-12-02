#include "vector_element_layout.hpp"
#include <stdexcept>
#include <string>

using namespace scpp::detail;
vector_storage make_strings();

int main() {
    vector_storage local(vector_element_layout<std::string>);
    auto other = make_strings();
    local = other;
    local.remove(0);
    local.resize(9, local.slot(0, sizeof(std::string)));
    local.resize(7, nullptr);
    local.compact(0);
    if (local.capacity() != 7 || local.size() != 7) return 1;
    for (unsigned i = 0; i < local.size(); ++i)
        if (*reinterpret_cast<const std::string*>(local.slot(i, sizeof(std::string))) != std::string(200, 'b'))
            return 2;
    local = std::move(other);
    if (other.size() != 0 || local.size() != 2) return 3;
    vector_storage ints(vector_element_layout<int>), floats(vector_element_layout<float>);
    try { ints = floats; } catch (const std::invalid_argument&) { return 0; }
    return 4;
}
