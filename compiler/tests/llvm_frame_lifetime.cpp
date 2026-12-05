#include "string_frame.hpp"
#include <cstdint>
#include <vector>

extern "C" uint64_t scpp_llvm_mark(llvm_string_frame*);
extern "C" void scpp_llvm_release(llvm_string_frame*, uint64_t, uint32_t);

struct observed {
    std::vector<int>* log;
    int id;
    observed(std::vector<int>& log, int id) : log(&log), id(id) {}
    observed(observed&& other) noexcept : log(other.log), id(other.id) { other.log = nullptr; }
    ~observed() { if (log) log->push_back(id); }
};
struct alignas(64) wide { char bytes[128]{}; };

int main() {
    std::vector<int> log;
    log.reserve(24);
    try {
        llvm_string_frame frame;
        auto mark = scpp_llvm_mark(&frame);
        auto* first = static_cast<observed*>(frame.own(observed(log, 1)));
        auto* kept = static_cast<observed*>(frame.own(observed(log, 2)));
        if (first->id != 1) return 1;
        scpp_llvm_release(&frame, mark, 1);
        for (int id = 3; id <= 18; ++id) frame.own(observed(log, id));
        auto* aligned = static_cast<wide*>(frame.own(wide{}));
        if (reinterpret_cast<std::uintptr_t>(aligned) % alignof(wide) || kept->id != 2) return 2;
        if (log != std::vector<int>{1}) return 3;
        throw 1;
    } catch (int) {
        std::vector<int> expected{1};
        for (int id = 18; id >= 2; --id) expected.push_back(id);
        return log == expected ? 0 : 4;
    }
}
