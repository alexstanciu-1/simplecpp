#ifndef SCPP_DATA_REFLECTION_V1
#define SCPP_DATA_REFLECTION_V1
#include <array>
#include <cstddef>
#include <cstdint>
#include <string_view>

namespace App::selected {
template<class T> inline constexpr char attribute_id = 0;
struct attribute_entry { const void* type; const void* value; };
struct attribute_set {
    const attribute_entry* entries{};
    std::size_t count{};
    template<class T> const T* get() const {
        for (std::size_t i=0; i<count; ++i)
            if (entries[i].type == &attribute_id<T>) return static_cast<const T*>(entries[i].value);
        return nullptr;
    }
};
template<class Decl> struct attribute;
struct property {
    std::string_view model, name, declared_type, element_type;
    bool weak, nullable;
    std::size_t slot;
    attribute_set attributes{};
};
template<class Model> struct reflection;
template<class Model> constexpr reflection<Model> reflect() { return {}; }

}
#endif
