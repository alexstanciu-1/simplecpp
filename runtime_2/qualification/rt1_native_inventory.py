"""Inventory verified Runtime 2 SDK publications without building applications."""

import argparse
import json
from pathlib import Path
import shutil
import subprocess
import sys

from support_replay import compiler_inputs, digest, git, member, stage_info


VERIFY_PROVIDERS = r'''
require $argv[1] . '/compiler/boot.php';
require_once $argv[1] . '/compiler/host/library.php';
require_once $argv[1] . '/compiler/host/native_build.php';
require_once $argv[1] . '/compiler/05_backend/emit_llvm_2/target.php';
$root = $argv[1] . '/runtime_2';
$catalog = json_decode(file_get_contents($root . '/module.json'), true, flags: JSON_THROW_ON_ERROR);
$abi = \scpp\compiler\Llvm2_Target::abi();
$collections = \scpp\compiler\compilation_session::runtime_collections_generation(false);
$text = \scpp\compiler\Llvm2_Target::text_generation();
$cooperative = \scpp\compiler\Llvm2_Cooperative_Archive::selection();
if ($cooperative !== null) \scpp\compiler\Llvm2_Cooperative_Archive::archive($cooperative);
$services = [];
foreach ($catalog['modules'] as $alias => $target) {
    $package = realpath("$root/$target");
    $manifest = json_decode(file_get_contents(is_dir($package) ? "$package/module.json" : $package),
        true, flags: JSON_THROW_ON_ERROR);
    $sparse = $alias === \scpp\compiler\Llvm2_Sparse_Provider::ALIAS;
    if ($sparse && ($manifest['kind'] ?? null) !== 'archive') {
        \scpp\compiler\Llvm2_Sparse_Provider::verify($package);
        continue;
    }
    if (!isset($manifest['publication'])) continue;
    $loaded = \scpp\compiler\library_package::load($package, $manifest['name'], $manifest['publication'], $abi, $sparse);
    $services[$alias] = [$manifest['name'], $loaded->services];
}
$companions = [];
foreach (\scpp\compiler\Llvm2_Target::SYSTEM_COMPANIONS as $marker => [$service, $owner, $facts, $soname, $role]) {
    $aliases = $owner === null ? ['numeric'] : array_keys(array_filter($services,
        static fn(array $provided): bool => $provided[0] === $owner && in_array($service, $provided[1], true)));
    if (!$aliases) continue;
    $path = $error = null;
    try {
        $path = \scpp\compiler\Llvm2_Target::system_companion($marker, $argv[2], $argv[1]);
    } catch (RuntimeException $failure) {
        $error = $failure->getMessage();
    }
    $companions[$marker] = compact('service', 'owner', 'soname', 'role', 'aliases', 'path', 'error');
}
echo json_encode(compact('abi', 'collections', 'text', 'companions'), JSON_THROW_ON_ERROR);
'''


def command(*args):
    return subprocess.check_output(args, text=True, timeout=30)


def archive_info(path):
    members = command('ar', 't', path).splitlines()
    definitions = {}
    for line in command('nm', '-g', '--defined-only', '-P', path).splitlines():
        if line.endswith(':'):
            continue
        name, kind, *_ = line.split()
        definitions.setdefault(name, set()).add(kind)
    return dict(members=members, bytes=path.stat().st_size,
                strong_text=sorted(name for name, kinds in definitions.items() if 'T' in kinds),
                defined_symbols=sorted(definitions))


def profile_info(sdk, profile, inputs, object_format, clang, archives):
    stage = stage_info(sdk, profile, inputs, object_format)
    packages = stage['packages']
    for alias, package in packages.items():
        if 'error' in package:
            raise ValueError(f'{profile} {alias}: {package["error"]}')
    providers = json.loads(command('php8.5', '-r', VERIFY_PROVIDERS, sdk, clang))
    runtime = sdk / 'runtime_2'
    catalog = json.loads((runtime / 'module.json').read_bytes())
    generations = {providers['collections']: 'collections'}
    for alias, location in catalog['modules'].items():
        package = packages[alias]
        root = member(runtime, location)
        manifest = root if root.is_file() else root / 'module.json'
        package['module'] = json.loads(manifest.read_bytes())['name']
        if 'publication' not in package:
            continue
        generation = member(manifest.parent, package['publication'])
        interface = json.loads(member(generation, 'interface.json').read_bytes())
        package.update(target=interface['target'], requires=interface.get('requires', {}),
                       services=interface.get('services', []), records=sorted(interface.get('records', {})),
                       functions={name: row.get('symbol') for name, row in interface.get('functions', {}).items()})
        generations[package['publication']] = package['module']
        exported = set()
        for pin in package['archives']:
            if pin not in archives:
                archives[pin] = archive_info(member(generation, pin + '.a'))
            exported.update(archives[pin]['defined_symbols'])
        if missing := set(filter(None, package['functions'].values())) - exported:
            raise ValueError(f'{profile} {alias}: missing published symbols {sorted(missing)}')
    for alias, package in packages.items():
        for owner, generation in package.get('requires', {}).items():
            if generations.get(generation) != owner:
                raise ValueError(f'{profile} {alias}: no installed {owner} generation {generation}')

    pins = {pin for package in packages.values() for pin in package.get('archives', [])}
    if cooperative := stage['private'].get('cooperative'):
        pin = cooperative['archive']
        if pin not in archives:
            root = sdk / 'compiler/generated/private-cooperative'
            archives[pin] = archive_info(member(root, cooperative['publication'] + '/' + pin + '.a'))
        pins.add(pin)
    if stage['private'].get('text') != providers['text']:
        raise ValueError(f'{profile}: staged text and sealed text identities differ')
    for companion in providers['companions'].values():
        if path := companion.get('path'):
            companion['sha256'] = digest(Path(path))
    stage.update(providers=providers, archive_pins=sorted(pins),
                 unique_archive_bytes=sum(archives[pin]['bytes'] for pin in pins),
                 archive_members=sum(len(archives[pin]['members']) for pin in pins),
                 strong_text_symbols=len({symbol for pin in pins for symbol in archives[pin]['strong_text']}))
    return stage


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('revision')
    parser.add_argument('--core', type=Path, required=True)
    parser.add_argument('--wide', type=Path, required=True)
    parser.add_argument('--clang', default='clang')
    parser.add_argument('--require-companions', action='store_true',
                        help='fail the gate when an installed native companion cannot be resolved')
    args = parser.parse_args()
    clang = shutil.which(args.clang)
    if clang is None:
        parser.error('clang executable not found')
    revision = git('rev-parse', args.revision + '^{commit}')
    inputs = compiler_inputs(revision)
    object_format = git('rev-parse', '--show-object-format')
    archives = {}
    profiles = {profile: profile_info(sdk.resolve(), profile, inputs, object_format, clang, archives)
                for profile, sdk in [('core', args.core), ('wide', args.wide)]}
    print(json.dumps(dict(revision=revision, profiles=profiles, archives=archives), indent=2, sort_keys=True))
    missing = [(profile, name) for profile, stage in profiles.items()
               for name, companion in stage['providers']['companions'].items() if not companion.get('path')]
    if args.require_companions and missing:
        for profile, name in missing:
            print(f'{profile}: unresolved native companion {name}', file=sys.stderr)
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())
