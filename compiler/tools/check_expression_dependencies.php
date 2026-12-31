<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/expression_dependency_scan.php';

require_once __DIR__ . '/dependency_check.php';

exit(check_dependencies('expression', expression_dependency_sites(...), array_slice($argv, 1)));
