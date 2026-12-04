<?php
declare(strict_types=1);

require __DIR__ . '/../tools/api_generator/php/input.php';
require __DIR__ . '/../tools/api_generator/php/render.php';

foreach (['vector', 'hash'] as $family) {
    file_put_contents("$argv[1]/support_$family.cpp", \Scpp\Api\concreteSupport("collections/$family"));
}
