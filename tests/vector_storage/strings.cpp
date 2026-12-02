#include "vector_element_layout.hpp"
#include <string>
using namespace scpp::detail;
vector_storage make_strings() {
    vector_storage result(vector_element_layout<std::string>);
    std::string first(100, 'a'), second(200, 'b');
    result.append_copy(&first);
    result.append_copy(&second);
    return result;
}
