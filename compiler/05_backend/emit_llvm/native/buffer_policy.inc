// One definition of the compact buffer calls for both language and bootstrap links.
extern "C" {
void BUFFER_NAME(construct_repeated)(const sequence_layout* l, Header* b, uint64_t n, const void* src) { buffer_construct_repeated(*l, *b, n, src); }
void BUFFER_NAME(write)(const sequence_layout* l, Header* b, uint64_t i, const void* src) { buffer_write(*l, *b, i, src); }
void BUFFER_NAME(write_deliver)(const sequence_layout* l, Header* b, uint64_t i, const void* src, const sequence_layout* delivery) { buffer_write(*l, *b, i, src, delivery); }
void BUFFER_NAME(grow)(const sequence_layout* l, Header* b, uint64_t n) { buffer_grow(*l, *b, n); }
void BUFFER_NAME(compact)(const sequence_layout* l, Header* b, uint64_t n) { buffer_compact(*l, *b, n); }
void BUFFER_NAME(erase)(const sequence_layout* l, Header* b, uint64_t n) { buffer_erase(*l, *b, n); }
void BUFFER_NAME(truncate)(const sequence_layout* l, Header* b, uint64_t n) { buffer_truncate(*l, *b, n); }
void BUFFER_NAME(append)(const sequence_layout* l, Header* b, const void* p) { buffer_append(*l, *b, p); }
void BUFFER_NAME(deliver)(const sequence_layout* l, Header* b, const void* p, const sequence_layout* delivery) { buffer_append(*l, *b, p, delivery); }
void BUFFER_NAME(drop)(const sequence_layout* l, Header* b) noexcept { buffer_drop(*l, *b); }
void BUFFER_NAME(copy)(const sequence_layout* l, void* dst, const Header* src) { new (dst) Header(buffer_copy(*l, *src)); }
void BUFFER_NAME(assign)(const sequence_layout* l, Header* dst, const Header* src) { buffer_assign(*l, *dst, *src); }
void BUFFER_NAME(replace)(const sequence_layout* l, Header* dst, Header* src) noexcept { buffer_replace(*l, *dst, *src); }
}



extern "C" void BUFFER_NAME(copy_from)(const sequence_layout* l, Header* dst, uint64_t at,
                                       const Header* src, uint64_t start, uint64_t count) {
    scpp_ir::buffer_copy_from(*l, *dst, at, *src, start, count);
}
extern "C" void BUFFER_NAME(grow_and_copy_from)(const sequence_layout* l, Header* dst, uint64_t at,
                                               const Header* src, uint64_t start, uint64_t count, uint64_t minimum) {
    scpp_ir::buffer_copy_from(*l, *dst, at, *src, start, count, minimum, true);
}
