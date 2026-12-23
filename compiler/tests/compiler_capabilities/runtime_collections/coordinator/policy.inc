$wide buffer<int,0,64>;
$wide->grow_to(2);
$wide->construct_next(9); $wide->construct_next(12);
$wide->erase(0);
if ($wide->read_initialized(0)!==12) {return 7;}
$wide->reset();
if ($wide->capacity()!==0) {return 8;}
$small buffer<string,2,32>;
$small->construct_next("hello"); $small->construct_next("longer than inline capacity");
$small->erase(0);
if ($small->read_initialized(0)!=="longer than inline capacity") {return 9;}
$small->grow_to(8); $small->reset();
if ($small->capacity()!==2 || $small->initialized_count()!==0) {return 10;}
$bytes buffer<byte,23,64>;
$bytes->construct_next((byte)64); $bytes->erase(0);
$bytes->grow_to(26); $bytes->reset();
if ($bytes->capacity()!==23 || $bytes->initialized_count()!==0) {return 11;}
