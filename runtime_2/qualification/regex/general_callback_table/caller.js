let rules = makeRules();
let result: result_or_false<string> = regex_replace_callback_array(rules, "aa", 1);
if (!is_success(result)) {return 1;}
let output: string = result;
if (output !== "a!a") {return 2;}
echo output;
return 0;
