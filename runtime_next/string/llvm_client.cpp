#include <scpp/string.hpp>
using scpp::string;
extern "C" {
void scpp_string_bytes(void* slot,const char* p,int64_t n) { ::new (slot) string(p,n); }
void scpp_string_copy(void* slot,const string* src) { ::new (slot) string(*src); }
void scpp_string_move_construct(void* dst,string* src) noexcept { ::new (dst) string(static_cast<string&&>(*src)); }
void scpp_string_move(string* dst,string* src) noexcept { *dst=static_cast<string&&>(*src); }
void scpp_string_replace(string* dst,const string* src) { *dst=*src; }
void scpp_string_assign_bytes(string* dst,const char* p,int64_t n) { *dst=string(p,n); }
void scpp_string_drop(string* s) noexcept { s->~string(); }
void scpp_string_append_literal(scpp::string* dst, const char* bytes, int64_t n) {
    scpp::detail::append_literal(*dst, bytes, n);
}
void scpp_string_join_bytes(void* slot, const char* a, int64_t n, const char* b, int64_t m) {
    ::new (slot) scpp::string(scpp::detail::join_bytes(a,n,b,m));
}
void scpp_string_append(string* dst,const string* src) { dst->append(*src); }
void scpp_string_set(string* s,int64_t i,int64_t v) { s->set_byte(i,v); }
int64_t scpp_string_at(const string* s,int64_t i) { return s->byte_at(i); }
const char* scpp_string_data(const string* s) noexcept { return s->data(); }
int64_t scpp_string_size(const string* s) noexcept { return s->size(); }
int64_t scpp_string_compare(const string* a,const string* b) noexcept { return a->compare(*b); }
}
