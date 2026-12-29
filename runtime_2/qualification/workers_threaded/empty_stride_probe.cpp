#include <scpp/mt_segments.hpp>
#include <cstdio>
#include <stdexcept>

struct Row {};

static int64_t copy_row(const scpp::mt::segment* grants) {
    auto* out = static_cast<Row*>(grants[0].at(0));
    const auto* in = static_cast<const Row*>(grants[1].read_at(0));
    *out = *in;
    return in - out;
}

int main() {
    Row rows[2];
    const auto* bytes = reinterpret_cast<const unsigned char*>(rows);
    const scpp::mt::segment grants[]{
        scpp::mt::job::borrow_storage(bytes, sizeof(Row), 2, 0, 1, false),
        scpp::mt::job::borrow_storage(bytes, sizeof(Row), 2, 1, 1, true),
    };
    scpp::mt::job jobs[]{{grants, copy_row}};
    scpp::mt::join(jobs, 1, 1);
    try {
        grants[1].read_at(1);
        return 2;
    } catch (const std::out_of_range& error) {
        std::printf("%zu:%zu|%lld|%s\n", sizeof(Row), alignof(Row), static_cast<long long>(jobs[0].result), error.what());
        return jobs[0].result != 1;
    }
}
