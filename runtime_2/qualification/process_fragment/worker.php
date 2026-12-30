<?php

declare(strict_types=1);

$mode = basename(__FILE__, '.php');
if ($mode === 'version' || $mode === 'partial_header' || $mode === 'overlong' || $mode === 'nul') {
    echo match ($mode) {
        'version' => "SCPP-FN/2\n",
        'partial_header' => 'SCPP-F',
        'overlong' => str_repeat('x', 127) . "\n",
        'nul' => "SCPP-FN/1\0\n",
    };
    exit;
}

echo "SCPP-FN/1\n";
fflush(STDOUT);
$header = fgets(STDIN);
if ($header !== "R 9 19\n" || stream_get_contents(STDIN, 28) !== 'fixed.phsfn(a) { return a; }') exit(10);
echo "R 0\n";
fflush(STDOUT);
if (fgets(STDIN) !== "P 0 0\n") exit(11);
echo "F 6 19 19 1\n1\na";
fflush(STDOUT);
$wanted = $mode === 'valid_split' ? "P 0 -9223372036854775808\n" : "P 0 1\n";
if (fgets(STDIN) !== $wanted) exit(12);
if ($mode === 'timeout') {
    // The local host probe compresses the real deadline without changing the configured 30 seconds.
    sleep(5);
    exit;
}
if ($mode === 'write_tail') {
    fwrite(STDERR, str_repeat('x', 262144) . "tail\0marker");
}
if ($mode === 'valid_split') {
    foreach (["D -9223372036854775808", " 3 4\nA\0", "BD\0", 'E' . chr(255)] as $piece) {
        echo $piece;
        fflush(STDOUT);
        usleep(1000);
    }
    exit;
}
echo match ($mode) {
    'length' => "D 1 -1 0\n",
    'short_body' => "D 1 4 0\nX",
    'short_params' => "F 6 19 19 2\n1\na2\nb",
    'span' => "F 6 6 6 0\n",
    'overflow' => "D 9223372036854775808 0 0\n",
    'separator' => "D +1 0 0\n",
    'write_tail' => '',
};
