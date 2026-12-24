
#ifndef SCPP_PRIVATE_SPARSE_OWNER
#define SCPP_PRIVATE_SPARSE_OWNER
namespace sparse {
using byte = unsigned char;
struct Header {
    byte* data = nullptr;
    byte* ctrl = nullptr;
    unsigned live = 0, limit = 0;
    Header() = default;
    Header(const Header&) = delete;
    Header& operator=(const Header&) = delete;
    void swap(Header& b) noexcept {
        std::swap(data,b.data); std::swap(ctrl,b.ctrl);
        std::swap(live,b.live); std::swap(limit,b.limit);
    }
};

static_assert(sizeof(Header)==24);
extern "C" void scpp_sparse_owner_assign(const void*,void*,const void*);
extern "C" void scpp_sparse_owner_drop(const void*,void*) noexcept;
template<class T> struct Bound final : Header {
    static constexpr auto& layout=T::scpp_range.range;
    Bound() = default;
    Bound(const Bound& src) { scpp_sparse_owner_assign(&layout,this,&src); }
    Bound& operator=(const Bound& src) {
        scpp_sparse_owner_assign(&layout,this,&src);
        return *this;
    }
    Bound(Bound&& src) noexcept { swap(src); }
    Bound& operator=(Bound&& src) noexcept {
        if(this!=&src) {
            Bound old;
            old.swap(*this);
            swap(src);
        }
        return *this;
    }
    ~Bound() { scpp_sparse_owner_drop(&layout,this); }
};
}
#endif
