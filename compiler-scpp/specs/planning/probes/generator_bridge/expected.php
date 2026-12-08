<?php
declare(strict_types=1);

require 'tools/api_generator/php/input.php';
require 'tools/api_generator/php/render.php';

$type = new class implements Scpp\Api\ConcreteType {
	public function identity(): string { return 'app:Packet'; }
	public function cppType(string $namespace): string { return $namespace === 'App' ? 'Packet' : '::App::Packet'; }
	public function headers(): array { return ['records/packet.hpp']; }
	public function supports(string $requirement): ?bool { return $requirement === 'copy_constructible' ? false : null; }
};
echo Scpp\Api\asyncTaskHeader($type, 'PacketTask', true, 'App');
