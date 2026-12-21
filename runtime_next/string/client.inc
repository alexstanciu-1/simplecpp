#include <string_view>
extern "C" {
void sdk_text_empty(void*) noexcept;
void sdk_text_bytes(void*,const char*,size_t);
void sdk_text_join(void*,const char*,size_t,const char*,size_t);
void sdk_text_append_literal(void*,const char*,size_t);
void sdk_text_copy(void*,const void*);
void sdk_text_move(void*,void*) noexcept;
void sdk_text_drop(void*) noexcept;
void sdk_text_assign(void*,const void*);
void sdk_text_replace(void*,void*) noexcept;
const char* sdk_text_data(const void*) noexcept;
}
namespace sdk {
class string {
    alignas(@alignment@) unsigned char slot[@size@];
public:
    string() noexcept { sdk_text_empty(slot); }
    explicit string(std::string_view s) { sdk_text_bytes(slot,s.data(),s.size()); }
    string(std::string_view a,std::string_view b) { sdk_text_join(slot,a.data(),a.size(),b.data(),b.size()); }
    void append_literal(const char* p,size_t n) { sdk_text_append_literal(slot,p,n); }
    string(const string& s) { sdk_text_copy(slot,s.slot); }
    string(string&& s) noexcept { sdk_text_move(slot,s.slot); }
    ~string() { sdk_text_drop(slot); }
    string& operator=(const string& s) { sdk_text_assign(slot,s.slot); return *this; }
    string& operator=(string&& s) noexcept { sdk_text_replace(slot,s.slot); return *this; }
    int64_t size() const { return sdk_text_size(slot); }
    const char* data() const & noexcept { return sdk_text_data(slot); }
    const char* data() const && = delete;
    std::string_view view() const & { return {data(),static_cast<size_t>(size())}; }
    std::string_view view() const && = delete;
    int64_t read(int64_t index) const { return sdk_text_read(slot,index); }
    int64_t compare(const string& s) const { return sdk_text_compare(slot,s.slot); }
    void write(int64_t i, uint8_t c) { sdk_text_write(i,c,slot); }
    void push(uint8_t c) { sdk_text_push(c,slot); }
    void reserve(int64_t n) { sdk_text_reserve(n,slot); }
    void append(const string& s) { sdk_text_append_all(s.slot,slot); }
    void append(const string& s,int64_t start,int64_t count) { sdk_text_append(s.slot,start,count,slot); }
    void truncate(int64_t n) { sdk_text_truncate(n,slot); }
    void clear() { sdk_text_clear(slot); }
};
}
