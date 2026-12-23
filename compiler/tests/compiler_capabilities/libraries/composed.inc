struct Entry { public byte $tag; public string $key; public int $id; public string $value; }
$entry Entry;
$entry->tag=(byte)7;
$entry->key="an independent allocation for the first member";
$entry->id=42;
$entry->value="another independent allocation for the last member";
$table Box<Entry>;
$table[]=$entry;
$table[]=$entry;
$entry->id=77;
$table[1]=$entry;
$tableCopy=$table;
$table->clear();
$first=$tableCopy[0];
$last=$tableCopy[1];
if ($first->id!==42 || $last->id!==77 || $last->tag!==(byte)7 || $first->value!==$entry->value || $last->key!==$entry->key) {return 20;}
struct Asset { public int $id; }
struct Package {
    public Entry $entry;
    public shared<Asset> $held;
    public weak<Asset> $watch;
    public ?string $note;
    public ?int $number;
}
$packages Box<Package>;
{
    $asset shared<Asset> = new Asset();
    $asset->id=53;
    $pack Package;
    $pack->entry=$last;
    $pack->held=$asset;
    $pack->watch=weak($asset);
    $packages[]=$pack;
    $pack->note=$entry->key;
    $pack->number=23;
    $packages[]=$pack;
}
$archive=$packages;
$packages->clear();
$none=$archive[0];
$some=$archive[1];
$archive[0]=$some;
$archive->clear();
if ($none->note!==null || $none->number!==null || $some->number!==23 || $some->note!==$entry->key) {return 21;}
if ($some->entry->id!==77 || lock($none->watch)->id!==53 || $some->held->id!==53) {return 22;}
data struct LongVector<T> { public buffer<T,0,64> $data; }
data struct SmallVector<T> { public buffer<T,4,32> $data; }
struct MyString { public buffer<byte,23,64> $data; }
$long LongVector<string>;
$long->data->grow_to(1);
$long->data->construct_next($first->key);
$wide Box<LongVector<string>>;
$wide[]=$long;
$long->data->clear();
$wideCopy=$wide[0];
if ($wideCopy->data->read_initialized(0)!==$entry->key) {return 23;}
$small SmallVector<string>;
$small->data->construct_next($first->value);
$series Box<SmallVector<string>>;
$series[]=$small;
$small->data->grow_to(5);
while ($small->data->initialized_count()<5) {$small->data->construct_next($first->key);}
$series[]=$small;
$small->data->clear();
$inside=$series[0];
$outside=$series[1];
$series[1]=$inside;
$series->clear();
if ($inside->data->read_initialized(0)!==$entry->value || $outside->data->read_initialized(4)!==$entry->key) {return 24;}
$bytes MyString;
$bytes->data->construct_next((byte)65);
$texts Box<MyString>;
$texts[]=$bytes;
$bytes->data->grow_to(24);
while ($bytes->data->initialized_count()<24) {$bytes->data->construct_next((byte)66);}
$texts[]=$bytes;
$short=$texts[0];
$large=$texts[1];
$texts->clear();
if ($short->data->read_initialized(0)!==(byte)65 || $large->data->read_initialized(23)!==(byte)66) {return 25;}
$direct buffer<Package,2,32>;
$direct->construct_next($some);
$direct->construct_next($none);
$direct->grow_to(3);
$direct->replace_initialized(1,$some);
$got=$direct->read_initialized(1);
$direct->clear();
if ($got->entry->id!==77 || $got->number!==23 || lock($got->watch)->id!==53) {return 26;}
$index Dict<Package,string>;
$index["first"]=$none;
$index["second"]=$some;
$index["first"]=$got;
$group Box<Dict<Package,string>>;
$group[]=$index;
$index["second"]=$none;
$independent=$group[0];
$found=$independent["second"];
if ($found->number!==23 || $found->note!==$entry->key || lock($found->watch)->id!==53) {return 27;}
