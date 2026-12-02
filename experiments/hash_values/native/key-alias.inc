    {
        H table;
        for(int i=0;i<32;++i) {
            char k[24]; std::snprintf(k,sizeof k,"field_%d",i);
            table.set_stable(scpp::string(k),V{T{i}});
        }
        auto& source = table.checked_slot(scpp::string("field_0"));
        source.text = scpp::string("long_new_key_inside_the_relocated_table");
        // Both inputs refer into the old buffer. This insertion forces growth.
        table.set_stable(source.text,source);
        auto& inserted = table.checked_slot(scpp::string("long_new_key_inside_the_relocated_table"));
        assert(inserted.id.id==0 && table.size()==33);
        inserted.id.id=123;
        assert(table.at(scpp::string("field_0")).id.id==0);
        // Here the key itself lives inside the value being overwritten.
        inserted.text = scpp::string("long_new_key_inside_the_relocated_table");
        table.set_stable(inserted.text,V{T{456}});
        assert(table.at(scpp::string("long_new_key_inside_the_relocated_table")).id.id==456);
    }
