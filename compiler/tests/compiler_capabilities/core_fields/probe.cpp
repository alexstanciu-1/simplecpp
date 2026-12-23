// Fail only the second builder acquisition in the nested replacement fixture.
#include <scpp/str/string_parts_builder.hpp>
#include <scpp/exception.hpp>

extern "C" void __real__ZN4scpp20string_parts_builderC1ERKS0_(void*, const scpp::string_parts_builder*);
extern "C" void __wrap__ZN4scpp20string_parts_builderC1ERKS0_(void* dest, const scpp::string_parts_builder* source) {
    if (source->byte_len() == 13)
        scpp::throw_exception(scpp::exception(scpp::string("injected", 8)));
    __real__ZN4scpp20string_parts_builderC1ERKS0_(dest, source);
}
