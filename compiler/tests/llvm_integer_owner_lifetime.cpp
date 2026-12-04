#include <scpp/integer_owners.hpp>
#include "../../tests/ownership/allocation_probe.hpp"

int main() {
    const auto initial_allocations = allocations.load();
    const auto initial_releases = releases.load();
    auto unique = scpp::unique_int64::make(scpp::int64{5});
    auto moved = scpp::unique_int64::take(unique);
    if (allocations != initial_allocations + 1 || releases != initial_releases || unique.has_value() || moved.get() != 5) return 1;
    moved.reset();
    if (releases != initial_releases + 1) return 2;

    auto shared = scpp::shared_int64::make(scpp::int64{0});
    auto copy = shared;
    scpp::weak_int64 observer(copy);
    shared.reset();
    if (allocations != initial_allocations + 2 || releases != initial_releases + 1 || !observer.lock().has_value()) return 3;
    copy.reset();
    if (releases != initial_releases + 1 || observer.lock().has_value()) return 4;
    observer.reset();
    return releases == initial_releases + 2 ? 0 : 5;
}
