function check_js_members(): int {
    let text: string = "AbAb";
    let spaced: string = " Ab ";
    echo "|trim:", spaced.trim(), ":", spaced.trimStart(), ":", spaced.trimEnd();
    echo "|case:", text.toLowerCase(), ":", text.toUpperCase(), ":", text.repeat(2);
    echo "|match:", (text.includes("Ab") ? 1 : 0), ":", (text.startsWith("Ab") ? 1 : 0), ":", (text.endsWith("Ab") ? 1 : 0);
    echo "|replace:", text.replaceAll("Ab","x"), ":", text.replace("Ab","x");
    echo "|pad:", text.padStart(6), ":", text.padStart(6,"xy"), ":", text.padEnd(6), ":", text.padEnd(6,"xy");
    echo "|pos:", text.indexOf("Ab"), ":", text.indexOf("Ab",1), ":", text.lastIndexOf("Ab"), ":", text.lastIndexOf("Ab",1);
    echo "|past:", text.indexOf("",8);
    echo "|slice:", text.slice(1), ":", text.slice(1,2);
    echo "|count:", text.countMatches("Ab"), ":", text.countMatches("Ab",1), ":", text.countMatches("Ab",1,2);
    let full: vector<string> = text.split("b");
    let limited: vector<string> = text.split("b",2);
    echo "|split:", full.join("/"), ":", limited.join("/");
    return 0;
}

function js_negative_position(text: string): int { return text.indexOf("Ab", -1); }
