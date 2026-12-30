"""Focused PHS diagnostics for an installed cooperative SDK with filesystem published."""
import argparse
import json
from pathlib import Path

from check_installed import installed_build, run


CUSTOMER = 'class Customer { public string $name = "old"; }\n'
GET = 'async function get_name(): string { await async_sleep_ms(1); return "new"; }\n'
ORDER = CUSTOMER + 'class Order { public Customer $customer; public function __construct(set:$customer) {} }\n' + GET
ORDER_MAIN = '$order = new Order(new Customer());\nasync_wait(probe($order));\necho $order->customer->name;\n'
DIRECT = ORDER + 'async function probe(Order $order): void {\n    $order->customer->name = await get_name();\n}\n'
VALID = DIRECT.replace('$order->customer->name = await get_name();',
                       '$receiver = $order->customer;\n    $result = await get_name();\n    $receiver->name = $result;')
LIST = CUSTOMER + 'class Customers { public vector<Customer> $items = []; }\n'
LIST_MAIN = '$list = new Customers();\n$list->items = [new Customer()];\nasync_wait(probe($list));\n'
PROBE = 'async function probe(Customers $list): void {\n'
SLEEP = '    await async_sleep_ms(1);\n'


def project(app, main, producer, filesystem=False):
    app.mkdir(exist_ok=True)
    modules = ['numeric', 'filesystem'] if filesystem else ['numeric']
    (app / 'module.json').write_text(json.dumps(dict(name='diagnostic_probe', entry='main.phs', general_api=True,
        sources=['main.phs', 'producer.phs'], dependencies={'runtime': {'modules': modules}})))
    (app / 'main.phs').write_text(main)
    (app / 'producer.phs').write_text(producer)


def qualify(launcher, work, flags):
    work.mkdir()

    def reject(name, main, source, location, message, *, internal=False, filesystem=False):
        app = work / name
        project(app, main, source, filesystem)
        result = run(launcher, 'build', app, *flags, expected=1)
        error = result.stderr.decode()
        assert not result.stdout and f'producer.phs:{location}: ' in error and message in error, error
        assert ('Internal compiler error' in error) == internal, error
        assert all(word not in error for word in ('Private direct task', 'generic_record', 'r_Q_', 'result_bool_t')), error

    def valid(app):
        project(app, ORDER_MAIN, VALID)
        executable = installed_build(launcher, app, *flags)
        assert run(executable).stdout == b'new'
        ir = sorted(p.read_bytes() for p in (app / '.scpp').rglob('*.ll'))
        assert ir
        return ir

    valid(work / 'edit')
    reject('edit', ORDER_MAIN, DIRECT, '5:30', 'field name of type string')
    reject('edit', ORDER_MAIN, DIRECT.replace('->name =', '->missing ='), '5:5', 'Unknown field')
    assert valid(work / 'edit') == valid(work / 'fresh')
    reject('argument', 'async_wait(probe());\n', '''function add(int &$total, int $amount): void { $total += $amount; }
async function amount(): int { await async_sleep_ms(1); return 2; }
async function probe(): void {
    $total int = 40;
    add($total, await amount());
}
''', '5:17', 'argument to add()')
    indexed = LIST + GET + PROBE + '    $id = 0;\n    $list->items[$id]->name = await get_name();\n}\n'
    reject('indexed', LIST_MAIN, indexed, '6:31', 'indexed object field name of type string')
    reject('nullable', LIST_MAIN, indexed.replace('public string', 'public ?string'), '6:5', 'nullable string field name')
    reject('compound', '$cart = new Cart();\nasync_wait(probe($cart));\n', '''class Cart { public vector<int> $qty = [40]; }
async function adjust(Cart $cart): int { await async_sleep_ms(1); $cart->qty[0] = 100; return 2; }
async function probe(Cart $cart): void {
    $cart->qty[0] += await adjust($cart);
}
''', '4:22', 'indexed compound assignment')
    reset = LIST + PROBE + SLEEP + '    $list->items = [];\n}\n'
    reject('reset', LIST_MAIN, reset, '5:5', 'assigning [] to field items of type vector<Customer>', internal=True)
    reject('hash', LIST_MAIN.replace('[new', '["id" => new'), reset.replace('vector<Customer>', 'hash<Customer,string>'),
           '5:5', 'assigning [] to field items of type hash<Customer,string>', internal=True)
    loop = '    foreach ($items as $item) { await async_sleep_ms(1); }\n}\n'
    reject('field', LIST_MAIN, LIST + PROBE + loop.replace('$items', '$list->items'), '4:14', 'foreach directly over collection field items')
    reject('copy', LIST_MAIN, LIST + PROBE + '    $items = $list->items;\n' + loop, '4:14', 'initializing async local items', internal=True)
    reject('parameter', '$items vector<Customer> = [new Customer()];\nasync_wait(probe($items));\n',
           CUSTOMER + 'async function probe(vector<Customer> $items): void {\n' + loop, '2:22', 'vector<Customer> for parameter items')
    reject('lock', 'async_wait(probe("test.lock"));\n', '''async function probe(string $path): void {
    $lock = fs_lock_empty();
    $ok bool = fs_lock_try($lock, $path);
    await async_sleep_ms(1);
    if ($ok) echo "held";
}
''', '3:16', 'from fs_lock_try()', internal=True, filesystem=True)
    print(work.name, 'seven diagnostic cases and edit recovery passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    args.work.mkdir()
    for profile, flags in [('debug', []), ('release', ['--release'])]:
        qualify(args.sdk.resolve() / 'scpp', args.work / profile, flags)
