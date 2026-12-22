<?php

declare(strict_types=1);

// The oracle uses PHP arrays for order and explicit key existence. It knows
// neither the provider's bucket layout nor its growth factor.
/** @param array<int|string, int|string> $items */
function snapshot(array $items): string
{
	$result = count($items) . ':';
	foreach ($items as $key => $value) $result .= "$key=$value,";
	return "$result\n";
}

/** Generate equivalent operations using independent array and provider state. */
function trace(string $dir): void
{
	$source = <<<'PHS'
function printVector(const RuntimeVector<int> &$list):void {
    echo count($list); echo ":";
    foreach ($list as $i => $v) {echo $i;echo "=";echo $v;echo ",";}
    echo "\n";
}
function printHash(const RuntimeHash<int,int> &$map):void {
    echo count($map); echo ":";
    foreach ($map as $k => $v) {echo $k;echo "=";echo $v;echo ",";}
    echo "\n";
}
$list RuntimeVector<int>;
$map RuntimeHash<int,int>;
printVector($list);
printHash($map);
$i=0;
while ($i<67) {
    $list[]=$i*7;
    $map[($i-33)*256]=$i;
    $i+=1;
}
printVector($list);
printHash($map);

PHS;
	$items = $keys = [];
	$expected = snapshot([]) . snapshot([]);
	for ($i = 0; $i < 67; ++$i) {
		$items[] = $i * 7;
		$keys[($i - 33) * 256] = $i;
	}
	$expected .= snapshot($items) . snapshot($keys);
	// Include zero, both ends, a missing key and repeated removal.
	foreach ([33, 0, 66, 65, 1, 33, 74, 15, 54] as $i) {
		$key = ($i - 33) * 256;
		$source .= 'echo $list->remove(' . $i . '); echo $map->remove(' . $key . ');' . "\n";
		$expected .= (isset($items[$i]) ? 'true' : 'false') . (isset($keys[$key]) ? 'true' : 'false');
		if (isset($items[$i])) array_splice($items, $i, 1);
		unset($keys[$key]);
	}
	$source .= 'printVector($list);printHash($map);$map->reserve(160);$list->reserve(160);' . "\n";
	$expected .= snapshot($items) . snapshot($keys);
	foreach ([66, 33, 2, 0, 65, 20, 33] as $i) {
		$key = ($i - 33) * 256;
		$keys[$key] = -$i;
		$items[] = $items[$i % 5];
		$source .= '$map[' . $key . ']=' . -$i . '; $list[]=$list[' . ($i % 5) . '];' . "\n";
	}
	$source .= <<<'PHS'
$list[1]=$list[0];
$map->replace(0,$map[0]+1);
try { $map->replace(123,1); return 42; } catch (Exception $missing) {}
printVector($list);printHash($map);
foreach ($map as $key => $value) {
    if (!$map->has($key) || $map[$key]!==$value) {return 1;}
}
$list->clear();$map->clear();
printVector($list);printHash($map);

PHS;
	$items[1] = $items[0];
	++$keys[0];
	$expected .= snapshot($items) . snapshot($keys) . snapshot([]) . snapshot([]);
	file_put_contents("$dir/main.phs", $source . file_get_contents(__DIR__ . '/cross.inc'));
	file_put_contents("$dir/expected", $expected . "121\n0cross-ok\n");
}

/** Vary nominal diversity independently of record depth. Keep algorithm demand fixed. */
function scale(string $dir, int $types): void
{
	$program = '';
	for ($i = 1; $i <= $types; ++$i) {
		$program .= str_replace('@', (string)$i, <<<'PHS'
struct Scale@ { public int $id; public string $text; }
$row@ Scale@;
$row@->id=@;
$row@->text="an independently allocated string for scale";
$list@ RuntimeVector<Scale@>;
$list@[]=$row@;
$map@ RuntimeHash<Scale@,string>;
$map@["entry"]=$list@[0];
$row@->id=0;
$copy@=$map@["entry"];
if ($copy@->id!==@ || $copy@->text!==$row@->text) {return @;}

PHS);
	}
	$program .= 'echo "scale-ok";';
	file_put_contents("$dir/main.phs", $program);
	file_put_contents("$dir/expected", 'scale-ok');
}

/** Use named copies to check independent recursive lifetime at every depth. */
function depth(string $dir): void
{
	$program = '';
	foreach (['RuntimeVector', 'RuntimeHash'] as $family) {
		$list = $family === 'RuntimeVector';
		$slot = $list ? '[0]' : '["one"]';
		$prefix = $list ? '$v' : '$m';
		$type = 'string';
		$value = '"managed leaf longer than inline storage"';
		for ($i = 1; $i <= 8; ++$i) {
			$type = "$family<$type" . ($list ? '>' : ',string>');
			$name = $prefix . $i;
			$program .= "$name $type; $name" . ($list ? '[]' : $slot) . "=$value;\n";
			if ($i > 1) $program .= $value . "->clear();\n";
			$value = $name;
		}
		for ($i = 8; $i > 0; --$i) {
			$name = $prefix . 'copy' . $i;
			$program .= "$name=$value$slot; " . $value . "->clear();\n";
			$value = $name;
		}
		$program .= 'if (' . $value . '!=="managed leaf longer than inline storage") {return 1;}' . "\n";
	}
	file_put_contents("$dir/main.phs", $program . 'echo "depth-ok";');
	file_put_contents("$dir/expected", 'depth-ok');
}

[, $dir, $case] = $argv;
match ($case) {
	'full' => trace($dir),
	'depth' => depth($dir),
	'1', '4', '8' => scale($dir, (int)$case),
	default => throw new InvalidArgumentException($case),
};
