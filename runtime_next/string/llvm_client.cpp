#include <scpp/string.hpp>
using scpp::string;
extern "C" {
void scpp_string_bytes(void* slot,const char* p,int64_t n) { ::new (slot) string(p,n); }
void scpp_string_copy(void* slot,const string* src) { ::new (slot) string(*src); }
void scpp_string_drop(string* s) noexcept { s->~string(); }
void scpp_string_append(string* dst,const string* src) { dst->append(*src); }
void scpp_string_set(string* s,int64_t i,int64_t v) { s->set_byte(i,v); }
int64_t scpp_string_at(const string* s,int64_t i) { return s->byte_at(i); }
int64_t scpp_string_size(const string* s) noexcept { return s->size(); }
int64_t scpp_string_compare(const string* a,const string* b) noexcept { return a->compare(*b); }
}
