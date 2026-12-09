<?php
declare(strict_types=1);

use scpp\compiler\{Lowered_Cpp_Program, entry_target, flavor, Program_Preparation, source_file, Source_Frontend, Symbol_Publication};

require $argv[1] . '/boot.php';
require_once $argv[1] . '/05_backend/emit_cpp/program.php';
$suffix = pathinfo($argv[2], PATHINFO_EXTENSION);
$source = new source_file($argv[2], file_get_contents($argv[2]), $suffix === 'phs' ? flavor::php : flavor::from($suffix));
$start = hrtime(true);
$publication = new Symbol_Publication();
$files = ['entry' => (new Source_Frontend())->collect($source, $publication,
    new \scpp\compiler\type_availability(in_array('--numeric', $argv, true) ? ['runtime-numeric'] : []))];
$parsed = hrtime(true);
$entry = Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files))->entry;
$prepared = hrtime(true);
$text = Lowered_Cpp_Program::standalone($entry);
$lowered = hrtime(true);
echo $text;
if (($argv[3] ?? '') === '--timings') {
    fwrite(STDERR, json_encode(['parse_ms' => ($parsed - $start) / 1e6,
        'prepare_ms' => ($prepared - $parsed) / 1e6, 'lower_ms' => ($lowered - $prepared) / 1e6], JSON_THROW_ON_ERROR));
}
