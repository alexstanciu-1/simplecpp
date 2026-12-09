#include "native_models.hpp"
#include "native_owner_probe.hpp"
#include <cassert>
#include <cstring>
#include <stdexcept>
#include <utility>
static_assert(!has_native_payload<decltype(App::makeLeaf_())>);

int main() {
    using namespace App;
    auto token=makeToken_();
    owner_watch token_watch(token);
    {
        auto leaf=makeLeaf_();
        holdToken_(leaf,token);
        auto base=up_(leaf);
        owner_watch observer(base);
        auto count=base.use_count();
        auto checked=down_(base);
        assert(base.identity()==leaf.identity() && checked.identity()==base.identity());
        assert(base.use_count()==count+1);
        setX_(checked,29);
        assert(readX_(up_(leaf))==29 && readX_(base)==29);
        checked={};
        assert(test_(base) && !other_(base) && !notTest_(base) && precedence_(base));
        assert(base.use_count()==count);
        assert(once_(base).identity()==base.identity() && testOnce_(base));
        assert(same_(base).identity()==base.identity());
        auto sibling=makeOther_();
        auto mismatch=asOtherNode_(sibling);
        auto before=mismatch.use_count();
        for (int i=0;i<16;++i) {
            try { down_(mismatch); assert(false); }
            catch (const std::runtime_error& e) { assert(std::strcmp(e.what(),"invalid_object_cast")==0); }
            assert(mismatch.use_count()==before);
        }
        assert(!test_(mismatch) && other_(mismatch) && notTest_(mismatch));
        try { once_(mismatch); assert(false); } catch (const std::runtime_error&) {}
        assert(!testOnce_(mismatch));
        decltype(base) absent;
        assert(!test_(absent) && notTest_(absent));
        try { once_(absent); assert(false); } catch (const std::runtime_error&) {}
        assert(!testOnce_(absent));
        try { same_(absent); assert(false); } catch (const std::runtime_error&) {}
        decltype(leaf) empty_leaf;
        try { up_(empty_leaf); assert(false); } catch (const std::runtime_error&) {}
        assert(readX_(up_(fresh_()))==3);
        token={}; leaf={};
        assert(observer.lock() && token_watch.lock());
        base={};
        assert(!observer.lock() && !token_watch.lock());
    }
    // Last-owner rvalue: successful transfer and failure release both concrete payloads.
    {
        auto leaf=makeLeaf_();
        owner_watch watch(leaf);
        auto result=down_(up_(std::move(leaf)));
        assert(!leaf && watch.lock());
        result={};
        assert(!watch.lock());
        auto sibling=makeOther_();
        owner_watch bad_watch(sibling);
        auto base=asOtherNode_(std::move(sibling));
        assert(!sibling);
        try { down_(std::move(base)); assert(false); }
        catch (const std::runtime_error&) {}
        assert(!base && !bad_watch.lock());
        auto last=up_(makeLeaf_());
        owner_watch last_watch(last);
        assert(test_(std::move(last)));
        assert(!last && !last_watch.lock());
        assert(test_(up_(makeLeaf_())));
    }
}
