"""Compile the authored mirror descriptor and verify the facts it supplies to the bridge."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo/'compiler/tests'))
from collection_goal_native import revisions

mirror = repo/'compiler-scpp'
source = (mirror/'05_backend/cpp/concrete.phs').read_text()
descriptor = source[source.index('final readonly class cpp_concrete_type'):source.index('/** Source-private')]
names = (mirror/'compiler/names.phs').read_text()
parts = names[names.index('final class cpp_name_parts'):names.index('/** Exact source')]
split = names.split('public static function split(', 1)[1].split('\n\t}', 1)[0]
model = '''
class type_definition {
    public readonly string $name;
    public function __construct(set:$name) {}
    public function concrete_identity(): string {return "type:" . $this->name;}
    public function cpp_type(): string {return $this->name;}
    public function cpp_headers(): vector<string> {return ["first.hpp","second.hpp"];}
    public function concrete_storage_support(string $requirement): ?bool {
        if ($requirement === "known") {return false;}
        return null;
    }
    public function lower_cpp_hash_key(string $key): ?string {return null;}
    public function lower_cpp_key_equal(string $left, string $right): ?string {return "";}
}
''' + parts + 'class Cpp_Identifier { public static function split(' + split + '\n\t}\n}\n' + descriptor

main = '''
$owner = new type_definition("Sales::Packet");
$type = new cpp_concrete_type($owner, "App");
if ($type->identity() !== "type:Sales::Packet" || $type->cppType("App") !== "Sales::Packet") {return 1;}
if ($type->cppType("App::Sales") !== "Packet" || $type->cppType("Other") !== "::App::Sales::Packet") {return 2;}
$headers = $type->headers();
if (count($headers) !== 2 || $headers[0] !== "first.hpp" || $headers[1] !== "second.hpp") {return 3;}
if ($type->supports("known") !== false || $type->supports("unknown") !== null) {return 4;}
if ($type->hashExpression("k") !== null || $type->equalityExpression("a","b") !== "") {return 5;}
$core = new type_definition("scpp::int64");
$runtime = new cpp_concrete_type($core,"App");
if ($runtime->cppType("") !== "::scpp::int64") {return 6;}
$owner = new type_definition("Replacement");
try {$type->identity(); return 7;} catch (Exception $error) {
    if ($error->get_message() !== "Expired concrete recipe type") {return 9;}
}
return 8;'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'main':main}, [(None, None, b'')])
