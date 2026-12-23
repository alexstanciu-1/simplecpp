struct ctx_Q_74_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a706f736974696f6e {
    const scpp_generic::descriptor* d1;
    scpp_generic::hash_fn hash1;
    const scpp_generic::descriptor* dword;
    scpp_generic::equal_fn eq1;
    const scpp::detail::element_layout* layout1;
    const scpp::detail::element_layout* layoutword;
    const scpp_generic::descriptor* stride1;
    const scpp_generic::descriptor* strideword;
};
struct ctx_Q_64_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a707574 {
    const scpp_generic::descriptor* d0;
    const scpp_generic::descriptor* d1;
    const scpp_generic::descriptor* dword;
    scpp_generic::hash_fn hash1;
    const scpp::detail::element_layout* layout0;
    const scpp::detail::element_layout* layout1;
    const scpp::detail::element_layout* layoutword;
    const scpp_generic::descriptor* stride0;
    const scpp_generic::descriptor* stride1;
    const scpp_generic::descriptor* strideword;
    scpp_generic::equal_fn eq1;
};
struct ctx_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72657365727665 {
    const scpp_generic::descriptor* dword;
    const scpp::detail::element_layout* layout0;
    const scpp::detail::element_layout* layout1;
    const scpp::detail::element_layout* layoutword;
    const scpp_generic::descriptor* strideword;
};
struct ctx_Q_70_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72656d6f7665 {
    const scpp_generic::descriptor* d1;
    const scpp_generic::descriptor* dword;
    scpp_generic::hash_fn hash1;
    const scpp::detail::element_layout* layout0;
    const scpp::detail::element_layout* layout1;
    const scpp::detail::element_layout* layoutword;
    const scpp_generic::descriptor* strideword;
    scpp_generic::equal_fn eq1;
    const scpp_generic::descriptor* stride1;
};
struct ctx_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a7265706c616365 {
    const scpp_generic::descriptor* d0;
    const scpp_generic::descriptor* d1;
    scpp_generic::hash_fn hash1;
    const scpp::detail::element_layout* layout0;
    const scpp_generic::descriptor* stride0;
    const scpp::detail::element_layout* transfer0;
    const scpp_generic::descriptor* dword;
    scpp_generic::equal_fn eq1;
    const scpp::detail::element_layout* layout1;
    const scpp::detail::element_layout* layoutword;
    const scpp_generic::descriptor* stride1;
    const scpp_generic::descriptor* strideword;
};
extern "C" void scpp_g_Q_74_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a706f736974696f6e(const ctx_Q_74_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a706f736974696f6e* ctx, const void* p0, const void* p1, const void* p2, const void* p3, void* out);
extern "C" void scpp_g_Q_64_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a707574(const ctx_Q_64_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a707574* ctx, const void* p0, const void* p1, const void* p2, const void* p3, const void* p4, const void* p5, void* out);
extern "C" void scpp_g_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72657365727665(const ctx_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72657365727665* ctx, const void* p0, const void* p1, const void* p2, const void* p3, const void* p4, void* out);
extern "C" void scpp_g_Q_70_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72656d6f7665(const ctx_Q_70_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72656d6f7665* ctx, const void* p0, const void* p1, const void* p2, const void* p3, const void* p4, void* out);
extern "C" void scpp_g_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a7265706c616365(const ctx_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a7265706c616365* ctx, const void* p0, const void* p1, const void* p2, const void* p3, const void* p4, const void* p5, void* out);
template<class K,class V>struct Auth:Store<K,V>{using Store<K,V>::keys,Store<K,V>::values,Store<K,V>::buckets,Store<K,V>::hashes;
 inline static const ctx_Q_74_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a706f736974696f6e meta_position{&map_element<K>,(std::is_same_v<K,I> ? nullptr : &map_hash<K>),&map_element<I>,(std::is_same_v<K,I> ? nullptr : &map_equal<K>),&scpp_ir::buffer_owner<K>::layout,&scpp_ir::buffer_owner<I>::layout,&map_element<K>,&map_element<I>};
NI I position(const K& k){I out=0;scpp_g_Q_74_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a706f736974696f6e(&meta_position,&k,&keys,&hashes,&buckets,&out);return out;}
 inline static const ctx_Q_64_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a707574 meta_put{&map_element<V>,&map_element<K>,&map_element<I>,(std::is_same_v<K,I> ? nullptr : &map_hash<K>),&scpp_ir::buffer_owner<V>::layout,&scpp_ir::buffer_owner<K>::layout,&scpp_ir::buffer_owner<I>::layout,&map_element<V>,&map_element<K>,&map_element<I>,(std::is_same_v<K,I> ? nullptr : &map_equal<K>)};
NI I put(const K& k,const V& v){I out=0;scpp_g_Q_64_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a707574(&meta_put,&k,&v,&keys,&values,&hashes,&buckets,nullptr);return out;}
 inline static const ctx_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72657365727665 meta_reserve{&map_element<I>,&scpp_ir::buffer_owner<V>::layout,&scpp_ir::buffer_owner<K>::layout,&scpp_ir::buffer_owner<I>::layout,&map_element<I>};
NI I reserve(I k){I out=0;scpp_g_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72657365727665(&meta_reserve,&k,&keys,&values,&hashes,&buckets,nullptr);return out;}
 inline static const ctx_Q_70_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72656d6f7665 meta_remove{&map_element<K>,&map_element<I>,(std::is_same_v<K,I> ? nullptr : &map_hash<K>),&scpp_ir::buffer_owner<V>::layout,&scpp_ir::buffer_owner<K>::layout,&scpp_ir::buffer_owner<I>::layout,&map_element<I>,(std::is_same_v<K,I> ? nullptr : &map_equal<K>),&map_element<K>};
NI I remove(const K& k){I out=0;scpp_g_Q_70_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72656d6f7665(&meta_remove,&k,&keys,&values,&hashes,&buckets,&out);return out;}
 inline static const ctx_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a7265706c616365 meta_replace{&map_element<V>,&map_element<K>,(std::is_same_v<K,I> ? nullptr : &map_hash<K>),&scpp_ir::buffer_owner<V>::layout,&map_element<V>,nullptr,&map_element<I>,(std::is_same_v<K,I> ? nullptr : &map_equal<K>),&scpp_ir::buffer_owner<K>::layout,&scpp_ir::buffer_owner<I>::layout,&map_element<K>,&map_element<I>};
NI I replace(const K& k,const V& v){I out=0;scpp_g_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a7265706c616365(&meta_replace,&k,&v,&keys,&values,&hashes,&buckets,nullptr);return out;}
};
