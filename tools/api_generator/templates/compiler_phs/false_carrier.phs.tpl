    public override function accepts_empty(): bool { return false; }
    public override function supports_coalescing(): bool { return false; }
    public override function implicit_extraction(): bool { return true; }
    public override function sentinel_factory(string $state): ?string {
        if ($state === 'false') { return 'from_false'; }
        return null;
    }
    public override function lower_cpp_presence(string $value): string { return '(' . $value . ').has_value()'; }
    public override function lower_cpp_extract(string $value): string { return '(' . $value . ').value()'; }
