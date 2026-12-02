#include <cassert>
#include <cstdio>
int main() {
    using H = decltype(App::make0_());
    using V = App::scpp_records::Row0;
    using T = App::scpp_records::tracked;
    {
        H bytes;
        const char* names[] = {"","a","A","a\0b","a\0c","012345678901234567890123456789A","012345678901234567890123456789B"};
        const int lengths[] = {0,1,1,3,3,31,31};
        for(int i=0;i<7;++i) bytes.set(scpp::string(names[i],lengths[i]),V{T{i}});
        for(int i=0;i<7;++i) assert(bytes.at(scpp::string(names[i],lengths[i])).id.id==i);
        assert(bytes.size()==7);
        H source, destination;
        auto removed=scpp::string("field_12");
        for(int i=0;i<80;++i){
            char k[24]; std::snprintf(k,sizeof k,"field_%d",i);
            if(i==32) source.remove(removed);
            hash_calls=0;
            source.set(scpp::string(k),V{T{i}});
            if(i==31 || i==32) assert(hash_calls==expected_insert_hashes);
        }
        auto first=scpp::string("field_0");
        auto last=scpp::string("field_79");
        assert(source.size()==79 && !source.has(removed));
        assert(reinterpret_cast<std::uintptr_t>(&source.checked_slot(last))%64==0);
        hash_calls=0;
        source.set(last,V{T{79}});
        assert(hash_calls==1);
        destination.set(first,V{T{999}});
        int before=T::live;
        T::copies_left=8;
        try {destination=source; return 2;}
        catch(const App::scpp_records::copy_failure&) {}
        assert(T::live==before && destination.size()==1 && destination.checked_slot(first).id.id==999);
        T::copies_left=-1;
        destination=source;
        destination.set(last,destination.checked_slot(last));
        destination.checked_slot(last).id.id=90;
        assert(source.at(last).id.id==79 && destination.at(last).id.id==90);
        assert(destination.size()==79 && !destination.has(removed));
    }
    assert(T::live==0);
}
