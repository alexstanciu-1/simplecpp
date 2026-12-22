// The compiler passes N once per operation. The range descriptor belongs to T.
extern "C" {
void INLINE_OP(grow)(const sequence_layout* l, size_t n, void* dst, uint64_t need) {
    Access(*l,dst,n).grow(need);
}
void INLINE_OP(append)(const sequence_layout* l, size_t n, void* dst, const void* src) {
    Access(*l,dst,n).append(src);
}
void INLINE_OP(write)(const sequence_layout* l, size_t n, void* dst, uint64_t i, const void* src) {
    Access(*l,dst,n).write(i,src);
}
void INLINE_OP(truncate)(const sequence_layout* l, size_t n, void* dst, uint64_t size) {
    Access(*l,dst,n).truncate(size);
}
void INLINE_OP(drop)(const sequence_layout* l, size_t n, void* dst) noexcept {
    Access(*l,dst,n).drop();
}
void INLINE_OP(copy)(const sequence_layout* l, size_t n, void* dst, const void* src) {
    Access(*l,dst,n).copy(src);
}
void INLINE_OP(assign)(const sequence_layout* l, size_t n, void* dst, const void* src) {
    Access(*l,dst,n).assign(src);
}
void INLINE_OP(replace)(const sequence_layout* l, size_t n, void* dst, void* src) noexcept {
    Access(*l,dst,n).replace(src);
}
void INLINE_OP(range)(const sequence_layout* l, size_t n, void* dst, uint64_t at, const void* src,
                      uint64_t start, uint64_t count, uint64_t minimum, bool grow) {
    Access(*l,dst,n).transfer(at,src,start,count,minimum,grow);
}
}
