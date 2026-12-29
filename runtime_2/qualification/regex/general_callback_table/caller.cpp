auto rules = makeRules();
result_or_false<string> result = regex_replace_callback_array(rules, "aa", 1);
if (!is_success(result)) {return 1;}
string output = result;
if (output !== "a!a") {return 2;}
echo output;
return 0;
