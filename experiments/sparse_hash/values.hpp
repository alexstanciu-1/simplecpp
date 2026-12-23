template<class T>T make(I index) {
    if constexpr(std::is_same_v<T,S>){
        auto x=std::string("sparse_hash_long_managed_entry_")+std::to_string(index);
        return S(x.data(),x.size());
    } else if constexpr(std::is_same_v<T,N>){
        N a;scpp_ir::buffer_grow(a.layout,a,8);
        for(I i=0;i<8;i++){auto x=index+i;scpp_ir::buffer_append(a.layout,a,&x);}
        return a;
    } else return index;
}
template<class T>bool same(const T& a,const T& b){
    if constexpr(std::is_same_v<T,N>)return a.live==b.live && std::memcmp(a.data,b.data,a.live*sizeof(I))==0;
    else return a==b;
}
