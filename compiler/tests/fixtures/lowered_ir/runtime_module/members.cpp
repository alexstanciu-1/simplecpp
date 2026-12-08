int check_cpp_members() {
    string text = "AbAb";
    string spaced = " Ab ";
    echo "|trim:", spaced.trim(), ":", spaced.trim_start(), ":", spaced.trim_end();
    echo "|case:", text.to_lower(), ":", text.to_upper(), ":", text.repeat(2);
    echo "|match:", (text.contains("Ab") ? 1 : 0), ":", (text.starts_with("Ab") ? 1 : 0), ":", (text.ends_with("Ab") ? 1 : 0);
    echo "|replace:", text.replace_all("Ab","x"), ":", text.replace_first("Ab","x");
    echo "|pad:", text.pad_start(6), ":", text.pad_start(6,"xy"), ":", text.pad_end(6), ":", text.pad_end(6,"xy");
    echo "|pos:", text.find("Ab"), ":", text.find("Ab",1), ":", text.rfind("Ab"), ":", text.rfind("Ab",1);
    echo "|past:", text.find("",8);
    echo "|slice:", text.substr(1), ":", text.substr(1,2);
    echo "|count:", text.count_matches("Ab"), ":", text.count_matches("Ab",1), ":", text.count_matches("Ab",1,2);
    vector<string> full = text.split("b");
    vector<string> limited = text.split("b",2);
    echo "|split:", join(full,"/"), ":", join(limited,"/");
    return 0;
}

int cpp_negative_position(string text) { return text.find("Ab", -1); }
