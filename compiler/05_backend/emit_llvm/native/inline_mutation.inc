extern "C" {
void INLINE_OP(append)(const sequence_layout* l, size_t n, void* dst, const void* src) {
    Access(*l,dst,n).append(src);
}
void INLINE_OP(write)(const sequence_layout* l, size_t n, void* dst, uint64_t i, const void* src) {
    Access(*l,dst,n).write(i,src);
}
void INLINE_OP(compact)(const sequence_layout* l, size_t n, void* dst, uint64_t floor) {
    Access(*l,dst,n).compact(floor);
}
void INLINE_OP(erase)(const sequence_layout* l, size_t n, void* dst, uint64_t size) {
    Access(*l,dst,n).erase(size);
}
void INLINE_OP(truncate)(const sequence_layout* l, size_t n, void* dst, uint64_t size) {
    Access(*l,dst,n).truncate(size);
}
void INLINE_OP(copy)(const sequence_layout* l, size_t n, void* dst, const void* src) {
    Access(*l,dst,n).copy(src);
}
void INLINE_OP(assign)(const sequence_layout* l, size_t n, void* dst, const void* src) {
    Access(*l,dst,n).assign(src);
}
}
