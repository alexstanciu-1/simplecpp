<?php
declare(strict_types=1);

// Emit separate clients so a failure in one physical provider cannot hide the others.
$types = explode(' ', 'int int8 int16 int32 byte uint16 uint32 uint64 float bool string E S C value<C> shared<S> weak<S> ?int ?float ?bool ?string ?int8 ?int16 ?uint32 ?S vector<int> vector<string> hash<int,string> hash<string,string> text_builder string_parts_builder Exception ?Exception json_document json_pull_reader function<int()> Hotel Wide buffer<byte> buffer<int> buffer<string> vector<float> vector<bool> vector<S> vector<Hotel> vector<vector<int>> vector<vector<string>> hash<bool,string> hash<byte,string> hash<vector<int>,int> hash<vector<string>,string> hash<S,int> hash<Hotel,string> hash<shared<S>,int> hash<?int,string> hash<int,int> ?vector<int> ?vector<string> ?hash<string,string> ?Hotel ?Wide ?C');
foreach ($types as $i => $type) {
	$dir = "$argv[1]/case$i";
	if (!is_dir($dir)) mkdir($dir);
	file_put_contents("$dir/module.json", '{"name":"example","entry":"main.phs","sources":["main.phs"],"general_api":true,"dependencies":{"runtime":{"modules":["numeric","json"]},"pick":{"path":"../installed-cpp"}}}');
	$body = 'struct S {public int $x;} class C {public int $x;} enum E:int {case X=1;} '
		. 'struct Hotel {public int $i; public string $s;} struct Wide {public int $a; public int $b; public int $c; public int $d;} '
		. 'function client(' . $type . ' $x):int { $y ' . $type . ' = Values\\identity($x); return 1; } return 0;';
	file_put_contents("$dir/main.phs", $body);
	file_put_contents("$dir/type", $type);
	echo "$dir\n";
}
