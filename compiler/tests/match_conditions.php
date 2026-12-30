<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/syntax.php';
require_once __DIR__ . '/../host/compilation.php';

use scpp\compiler\{flavor, source_file, Source_Frontend, entry_target, Lowered_Cpp_Program,
	Function_Preparation, Preparation, Syntax_Inspection, Compilation_Inspection,
	ast_match_expression, diagnostic, diagnostic_group};

function verify(bool $ok, string $message): void
{
	if (!$ok) throw new RuntimeException($message);
}

foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor) {
	$entry = (new Source_Frontend())->prepare(new source_file('conditions',
		'return match(true){default=>3,false=>1,true=>2};', $flavor), new entry_target(31));
	$match = $entry->body()->statements[0]->value;
	verify($match instanceof ast_match_expression, 'Reuse the existing match expression');
	verify(ast_match_expression::is_condition_subject($match->subject), 'Literal true identifies condition syntax');
	verify($entry->body()->expression_visits === 7, 'Prepare every expression exactly once');
	verify($match->subject->parent === $match, 'Owned subject parent');
	foreach ($match->arms as $arm) {
		verify($arm->parent === $match && $arm->result->parent === $arm, 'Owned arm/result parents');
		foreach ($arm->labels as $label) verify($label->parent === $arm, 'Owned condition parent');
	}
	$before = serialize($entry);
	$cpp = Lowered_Cpp_Program::standalone($entry);
	Syntax_Inspection::file($entry->file);
	Compilation_Inspection::body($entry->body());
	verify(serialize($entry) === $before, 'Emission and inspection must not mutate syntax/facts');
	Function_Preparation::reset_body($entry->body());
	$again = (new Preparation())->prepare($entry->file, new entry_target(31));
	verify($again->body()->expression_visits === 7, 'Repreparation must remain single-pass');
	verify(Lowered_Cpp_Program::standalone($again) === $cpp, 'Reset/reprepare must preserve output');
	$local = match ($flavor) {
		flavor::php => '$ready bool=true; return match($ready){default=>1};',
		flavor::cpp => 'bool ready=true; return match(ready){default=>1};',
		flavor::js => 'let ready:bool=true; return match(ready){default=>1};',
	};
	try {
		(new Source_Frontend())->prepare(new source_file('unsupported', $local, $flavor), new entry_target(31));
		throw new RuntimeException('A known local value must not change match syntax mode');
	} catch (diagnostic|diagnostic_group $error) {
		verify(str_contains($error->getMessage(), 'literal true'), $error->getMessage());
	}

	$text = $flavor === flavor::php ? '$text' : 'text';
	$local = match ($flavor) {
		flavor::php => '$text string="owned";',
		flavor::cpp => 'string text="owned";',
		flavor::js => 'let text:string="owned";',
	};
	$move = "move($text)";
	foreach ([
		"echo match(1){1=>$move,default=>$move};",
		"echo match(true){default=>$move,false=>$move,$text === \"owned\"=>$move};",
	] as $source) {
		(new Source_Frontend())->prepare(new source_file('exclusive_move', $local . $source . 'return 0;', $flavor), new entry_target(31));
	}
	foreach ([
		"echo match(true){{$move} === \"owned\"=>$move,default=>\"other\"};",
		"echo match(true){default=>$move,$move === \"owned\"=>\"selected\"};",
		"echo match(1){1=>$move,default=>\"other\"};echo $text;",
	] as $source) {
		try {
			(new Source_Frontend())->prepare(new source_file('repeated_move', $local . $source . 'return 0;', $flavor), new entry_target(31));
			throw new RuntimeException('Expected a move on a reachable path to make the value unavailable');
		} catch (diagnostic|diagnostic_group $error) {
			verify(str_contains($error->getMessage(), 'Value may already be moved: text'), $error->getMessage());
		}
	}
}
echo "Match conditions: ownership, single-pass preparation, pure emission and reset passed\n";
