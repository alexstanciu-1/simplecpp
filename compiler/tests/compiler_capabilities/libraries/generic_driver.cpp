#include "generic_storage.hpp"
#include <cassert>
#include <cstdint>
#include <stdexcept>
#include <string>
#include "exports.hpp"

using namespace scpp_generic;
struct alignas(64) tracked {
    static inline int live = 0, calls = 0, fail = 0;
    std::string text;
    explicit tracked(const char* x) : text(x) { ++live; }
    tracked(const tracked& x) : text(x.text) {
        assert(reinterpret_cast<uintptr_t>(this) % alignof(tracked) == 0);
        if (++calls == fail) throw std::runtime_error("acquire");
        ++live;
    }
    ~tracked() { --live; }
};
static constexpr descriptor records{sizeof(tracked), alignof(tracked), copy<tracked>, drop<tracked>, nullptr};
static constexpr integer_descriptor byte_type{{1,1,copy<uint8_t>,drop<uint8_t>,nullptr},0,255};

int main() {
    uint8_t input = 246, output = 7;
    try { ADD_TEN(&byte_type, &input, &output); return 1; }
    catch (const std::out_of_range&) { assert(output == 7); }
    input = 245;
    ADD_TEN(&byte_type, &input, &output);
    assert(output == 255);
    {
        tracked value("a long string that makes native allocation visible"), last("other");
        alignas(tracked) unsigned char storage[sizeof(tracked)];
        auto run = [&] {
            RELAY(&records, &records, &value, &input, &last, storage);
            auto* result = reinterpret_cast<tracked*>(storage);
            assert(result->text == value.text && tracked::live == 3);
            result->~tracked();
        };
        run();
        const int copies = tracked::calls;
        assert(copies >= 3);
        for (int i = 1; i <= copies; ++i) {
            tracked::calls = 0;
            tracked::fail = i;
            try { run(); return 2; }
            catch (const std::runtime_error&) { assert(tracked::live == 2); }
        }
        tracked::fail = 0;
        run();
    }
    assert(tracked::live == 0);
}
