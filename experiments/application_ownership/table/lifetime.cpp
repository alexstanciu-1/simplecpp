#include <cassert>
int main() {
    using namespace App;
    static_assert(sizeof(scpp::application_control) == 16);
    static_assert(sizeof(owner_Leaf) == 16 && sizeof(weak_Leaf) == 16);
    auto leaf = makeLeaf_();
#ifdef CHECK_EXTENDED_ALIGNMENT
    static_assert(alignof(owner_Leaf::allocation) >= 128);
    assert(reinterpret_cast<__UINTPTR_TYPE__>(leaf.view) % 128 == 0);
#endif
    auto second = makeLeaf_();
    auto parent = hold_(leaf);
    assert(leaf.ptr->ops == second.ptr->ops && leaf.ptr->ops != parent.ptr->ops);
    weak_Leaf child_observer(leaf);
    weak_Holder parent_observer(parent);
    weak_Holder other_observer(parent_observer);
    leaf = {};
    assert(child_observer.lock());
    parent = {};
    // Destroying the payload releases its nested owner while the control still has observers.
    assert(!child_observer.lock() && !parent_observer.lock());
    parent_observer = {};
    assert(!other_observer.lock());
}
