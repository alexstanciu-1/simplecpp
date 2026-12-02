void heap_start();
std::size_t heap_live();
void heap_report(std::size_t);
int main(int argc,char** argv){
    if(argc!=3) return 2;
    int n=std::atoi(argv[1]), hint=std::atoi(argv[2]);
    std::vector<Key> keys;
    std::vector<Row> values;
    for(int i=0;i<n;++i){
        keys.emplace_back(("field_"+std::to_string(i)).c_str());
        values.push_back(row(i));
    }
    heap_start();
    std::size_t retained=0;
    {
        Map table;
        // RESERVE
        for(int i=0;i<n;++i) put(table,keys[i],values[i]);
        for(int i=0;i<n;++i) if(read(table,keys[i])!=i) std::abort();
        retained=heap_live();
    }
    heap_report(retained);
}
