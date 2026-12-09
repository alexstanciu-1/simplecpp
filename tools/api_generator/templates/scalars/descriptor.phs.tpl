// Generated from validated runtime metadata and target facts.
namespace scpp\compiler {
final class @class@ extends type_definition
{
    private static ?@class@ $canonical = null;

    private function __construct()
    {
        parent::__construct(@identity@);
    }

    public static function instance(): @class@
    {
        $existing = self::$canonical;
        if ($existing !== null) { return $existing; }
        $created = new @class@();
        self::$canonical = $created;
        return $created;
    }

    public override function cpp_type(): string
    {
        return @cpp@;
    }

    public override function cpp_headers(): vector<string>
    {
        return [@header@];
    }
}
}
