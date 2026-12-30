"""Check private frontend isolation on one application with preview and two Runtime 2 SDKs."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import stat
import subprocess
import time

from support_replay import digest, write_json
from switch_rehearsal import project


def frontend(sdk, app, command='frontend', error=None):
    child = subprocess.run(
        ['php8.5', str(sdk / 'compiler/main.php'), 'frontend', str(app), command],
        env=dict(os.environ, XDEBUG_MODE='off'), capture_output=True, text=True, timeout=15,
    )
    if error is not None:
        assert child.returncode == 1 and not child.stdout and error in child.stderr, child
        return child.stderr.strip()
    assert child.returncode == 0 and not child.stderr, child
    return json.loads(child.stdout)


def service_directory(sdk, app):
    identity = hashlib.sha256(os.fsencode(sdk.resolve())).hexdigest()
    return app / '.scpp' / ('frontend-' + identity)


def assert_generation(report, pid, generation, reused):
    assert report['running'] and report['pid'] == pid and report['generation'] == generation, report
    assert report['mode'] == ('full' if generation == 1 else 'incremental'), report
    assert report['counts'] == dict(added=3 - reused, changed=0, removed=0, reused=reused), report


def qualify(preview, origin, work):
    work.mkdir()
    sdks = [work / 'SDK A', work / 'relocated' / 'SDK B']
    for sdk in sdks:
        shutil.copytree(origin, sdk)
    alias = work / 'SDK alias'
    alias.symlink_to(sdks[0], target_is_directory=True)
    records = work / 'app'
    project(records)
    library = work / 'library'
    library.mkdir()
    write_json(library / 'module.json', dict(name='helper', kind='library', sources=['helper.phs']))
    (library / 'helper.phs').write_text('export function helper_value(): int { return 7; }\n')
    manifest = records / 'module.json'
    write_json(manifest, dict(json.loads(manifest.read_text()), dependencies={'helper': {'path': '../library'}}))

    clients = [preview, *sdks]
    locations = [records / '.scpp', *(service_directory(sdk, records) for sdk in sdks)]
    try:
        assert all(frontend(sdk, records, 'status') == {'running': False} for sdk in clients)
        assert not locations[0].exists(), locations
        initial = [frontend(sdk, records) for sdk in clients]
        pids = [report['pid'] for report in initial]
        assert len(set(pids)) == len(clients), initial
        for report, pid, location in zip(initial, pids, locations, strict=True):
            assert_generation(report, pid, 1, 0)
            assert stat.S_ISSOCK((location / 'compiler.sock').stat().st_mode), location
            assert (location / 'compiler.lock').is_file() and (location / 'compiler.log').is_file(), location
            assert list((location / 'dependencies').glob('*/package/module.json')), location

        assert_generation(frontend(alias, records), pids[1], 2, 3)
        assert_generation(frontend(preview, records), pids[0], 2, 3)
        assert_generation(frontend(sdks[1], records), pids[2], 2, 3)

        fields = sdks[0] / 'runtime_2/fields'
        selection = json.loads((fields / 'module.json').read_text())['publication']
        package = fields / selection
        archive_pin = json.loads((package / 'interface.json').read_text())['archives'][0]
        archive = package / (archive_pin + '.a')
        assert digest(archive) == archive_pin
        saved = archive.with_suffix('.saved')
        archive.rename(saved)
        try:
            archive.write_bytes(b'wrong archive bytes\n')
            diagnostic = frontend(sdks[0], records, error='Missing or stale archive for runtime-fields')
            status = frontend(alias, records, 'status')
            assert status['pid'] == pids[1] and status['generation'] == 2, status
            assert_generation(frontend(sdks[1], records), pids[2], 3, 3)
        finally:
            saved.replace(archive)
        assert digest(archive) == archive_pin
        assert_generation(frontend(sdks[0], records), pids[1], 3, 3)

        facts = sdks[0] / 'compiler/metadata/linux-x86_64.json'
        original_facts = facts.read_bytes()
        try:
            write_json(facts, dict(json.loads(original_facts), mismatch_probe=True))
            facts_diagnostic = frontend(sdks[0], records, error='Incompatible runtime_2 target facts')
            status = frontend(alias, records, 'status')
            assert status['pid'] == pids[1] and status['generation'] == 3, status
        finally:
            facts.write_bytes(original_facts)
        assert_generation(frontend(sdks[0], records), pids[1], 4, 3)

        stopped = frontend(alias, records, 'stop')
        assert not stopped['running'] and stopped['pid'] == pids[1] and stopped['generation'] == 4, stopped
        deadline = time.monotonic() + 5
        while (locations[1] / 'compiler.sock').exists():
            assert time.monotonic() < deadline, 'Stopped service still has a socket'
            time.sleep(.025)
        assert frontend(sdks[0], records, 'status') == {'running': False}
        assert frontend(preview, records, 'status')['pid'] == pids[0]
        assert frontend(sdks[1], records, 'status')['pid'] == pids[2]
        restarted = frontend(sdks[0], records)
        assert restarted['pid'] not in pids, restarted
        assert_generation(restarted, restarted['pid'], 1, 0)
        assert all(not list(location.rglob('*.cpp')) for location in locations[1:])
        return dict(pids=pids, restarted=restarted['pid'], archive=archive_pin,
                    archive_diagnostic=diagnostic, facts_diagnostic=facts_diagnostic)
    finally:
        for sdk in clients:
            frontend(sdk, records, 'stop')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--preview', type=Path, required=True)
    parser.add_argument('--runtime2', type=Path, required=True)
    parser.add_argument('--work', type=Path, required=True)
    args = parser.parse_args()
    print(json.dumps(qualify(args.preview.resolve(strict=True), args.runtime2.resolve(strict=True), args.work.resolve())))


if __name__ == '__main__':
    main()
