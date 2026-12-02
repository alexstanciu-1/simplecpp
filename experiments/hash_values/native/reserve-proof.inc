    {
        for(auto count : std::array<scpp::int64,6>{0,1,31,32,257,513}) {
            auto h=H::reserved_empty(count);
            assert(h.size()==0);
            auto first=scpp::string("first");
            h.set_stable(first,V{T{11}});
            h.set_stable(first,V{T{12}});
            for(int i=1;i<=count;++i){
                char k[24]; std::snprintf(k,sizeof k,"field_%d",i);
                h.set_stable(scpp::string(k),V{T{i}});
            }
            assert(h.at(first).id.id==12 && h.size()==count+1);
            h.remove(first);
            assert(!h.has(first));
        }
        // dev002's libc++/libc++abi pair frees the allocated length_error
        // message with free. Exercise exception diagnostics in the native run.
#ifndef SCPP_SANITIZED_PROOF
        for(auto bad : std::array<scpp::int64,2>{-1,scpp::int64(UINT32_MAX)/2+1}) {
            try {auto h=H::reserved_empty(bad); return 3;}
            catch(const std::length_error& e){assert(!std::strcmp(e.what(),"hash_initializer_size_limit"));}
        }
#endif
    }
