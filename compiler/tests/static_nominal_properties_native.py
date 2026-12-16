"""Nullable static owners use lexical type resolution and survive cross-file republication."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions


def prove(work):
    item = 'namespace Model { class Item { public int $n=7; public static ?self $current=null; } }'
    registry = 'namespace Storage { use Model\\Item; class Registry { public static ?Item $slot=null; } }'
    main = """
        use Model\\Item; use Storage\\Registry;
        echo Item::$current === null, Registry::$slot === null;
        Item::$current=new Item();
        Registry::$slot=Item::$current;
        Item::$current=null;
        $saved=Registry::$slot;
        echo $saved->n;
        return 8;
    """
    revisions(work, 'php', dict(main=main, item=item, registry=registry), [
        (None, None, b'truetrue7'),
        ('item', item.replace('=7', '=9'), b'truetrue9'),
        ('item', 'namespace Model { struct Item {public int $n=9;} }', 'Unsupported static property type: nullable<Item>'),
        ('item', None, 'Unknown or unsupported type: Item'),
        ('item', item, b'truetrue7'),
        ('registry', registry.replace('?Item', '?int'), 'Unsupported implicit conversion from ?Model\\Item to int64'),
        ('registry', registry.replace('?Item', 'Item'), 'Unsupported static property type'),
        ('registry', registry, b'truetrue7'),
    ])


if __name__ == '__main__':
    with TemporaryDirectory(prefix='scpp-static-nominal-properties-') as directory:
        prove(Path(directory))
