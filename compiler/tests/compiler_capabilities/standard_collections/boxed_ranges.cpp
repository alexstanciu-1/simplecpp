// Link with either provider's native support. Each box owns exactly one live binding.
#include <scpp/boxed.hpp>
#include <scpp/detail/vector_application_storage.hpp>
#include <cassert>
#include <new>
#include <type_traits>
using scpp::detail::element_layout;
extern "C" const element_layout g_buffer_mixed, g_buffer_dynamic;

template<class T>
void check(const element_layout& policy, bool aliases) {
    static_assert(!std::is_trivially_copyable_v<T>);
    assert(policy.width == sizeof(T) && policy.alignment == alignof(T));
    assert(policy.copy && policy.move && policy.destroy && policy.shift_left);
    alignas(T) unsigned char slots[2 * sizeof(T)], target[2 * sizeof(T)];
    auto original = T::container();
    original.append(T::from_integer(scpp::int64{12LL}));
    auto source = reinterpret_cast<const unsigned char*>(&original);
    policy.copy(&policy, slots, source, 1);
    policy.copy(&policy, slots + sizeof(T), slots, 1);
    policy.move(&policy, target, slots, 2);
    policy.discard(slots, 2);
    auto& first = *std::launder(reinterpret_cast<T*>(target));
    first.append(T::from_integer(scpp::int64{42LL}));
    assert(static_cast<long long>(original.container_size()) == (aliases ? 2 : 1));
    policy.shift_left(&policy, target, 1);
    assert(static_cast<long long>(first.container_size()) == static_cast<long long>(original.container_size()));
    policy.destroy(&policy, target, 2);
    assert(static_cast<long long>(original.source_read(scpp::int64{0LL}).get_integer()) == 12);
}

int main() {
    check<scpp::mixed>(g_buffer_mixed, false);
    check<scpp::dynamic>(g_buffer_dynamic, true);
}
