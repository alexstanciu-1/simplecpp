"""Verify hosted jobs from the current joined replay, including matrix children."""

import json
import re
import sys


def expected_jobs():
    linux = 'ubuntu-24.04'
    arm = 'ubuntu-24.04-arm'
    mac = 'macos-15'
    jobs = {
        'linux-tools / detached': (linux, 'Install detached ARM64 Core with its own audited sysroot and notices'),
        'linux-cross / build': (linux, 'Cross-compile ARMv8-A executables'),
        'linux-cross / execute': (arm, 'Run exact cross-built bytes on native ARM64'),
        'linux-target / native-x64': (linux, 'Prebuild under ARM64 emulation and install offline in a fresh native x86-64 SDK'),
        'linux-target / native-arm64': (arm, 'Rebuild with emulated x86-64 tools and execute natively on ARM64',
                                        'Install Wide offline under emulated x86-64 and execute matching bytes on native ARM64',
                                        'Check both detached targets against one source archive set on native ARM64'),
        'linux-target / compare': (linux, 'Match the native x86-64 cross builds to every application executed on ARM64'),
        'apple / apple': (mac, 'Run the authored fixture with AppKit and WKWebView',
                          'Publish and run the authored embedded fixture'),
        'apple / staged-sdk': (mac, 'Install ordinary Core and execute the frozen fixture',
                               'Inventory Darwin Wide publishers and consumers',
                               'Relocate the private Core package and run both standalone clients'),
        'apple-tools / package': (mac, 'Restore and link detached iPhone packages',
                                  'Verify the installed selector and detached ARM64 archive',
                                  'Replay archive without Homebrew or outgoing IP connections',
                                  'Qualify optional Android packages on macOS',
                                  'Verify independent Wide modules and private services',
                                  'Require captured notices from all producer inputs'),
    }
    for runner, cpu in [(linux, 'x86_64'), (arm, 'aarch64')]:
        jobs[f'linux / probe ({runner}, {cpu})'] = (runner, 'Build and execute a project after relocating the staged SDK')
        jobs[f'linux-wide / wide ({runner})'] = (runner, 'Publish, relocate and exercise the twelve-module SDK')
        jobs[f'linux-parity / installed ({runner})'] = (
            runner, 'Exercise local file transfer, database, FastCGI, module and desktop fixtures')
        for profile in ['core', 'wide']:
            jobs[f'linux-tools / host ({runner}, {profile})'] = (
                runner, 'Build locally and replay inside a fresh offline Ubuntu image',
                'Check packaged notices and actual relocated dependency closure',
                'Verify that all bundled package versions have indexed SHA-256 digests',
                'Match package source versions and archive members')
    for api, profile in [(33, 'core'), (35, 'core'), (35, 'wide')]:
        jobs[f'linux-android / installed ({api}, {profile})'] = (
            linux, 'Install Android offline and link the three JNI libraries',
            f'Exercise the installed JNI library on API {api}')
    for runner, host in [('windows-2025', 'windows'), (mac, 'darwin')]:
        jobs[f'desktop-android / build ({runner}, {host})'] = (runner, 'Link the three Android shells with native host tools')
        for api in [33, 35]:
            jobs[f'desktop-android / emulator ({host}, {api})'] = (
                linux, 'Provision emulator and inspect the host-linked library in the app')
    for runner in ['windows-2022', 'windows-2025']:
        jobs[f'windows / windows ({runner})'] = (
            runner, 'Publish Core and compare all frozen results on Windows',
            'Verify native filesystem errors, cleanup and retry')
    return jobs


def check(report, revision):
    if not re.fullmatch('[a-f0-9]{40}', revision) or report['total_count'] != len(report['jobs']):
        raise ValueError('Expected the complete job list and full commit ID')
    pending = expected_jobs()
    receipts = []
    for job in report['jobs']:
        name = job['name']
        if name == 'evidence':
            continue
        if name not in pending:
            raise ValueError(f'Unexpected or duplicate job: {name}')
        runner, *steps = pending.pop(name)
        if job['head_sha'] != revision or job['labels'] != [runner]:
            raise ValueError(f'Wrong revision or host: {name}')
        if job['status'] != 'completed' or job['conclusion'] != 'success':
            raise ValueError(f'Incomplete or failed job: {name}')
        passed = {step['name'] for step in job['steps'] if step['conclusion'] == 'success'}
        missing = set(steps) - passed
        if missing:
            raise ValueError(f'Unverified steps in {name}: {sorted(missing)}')
        receipts.append((name, runner, job['html_url']))
    if pending:
        raise ValueError(f'Missing jobs: {sorted(pending)}')
    return sorted(receipts)


if __name__ == '__main__':
    rows = check(json.load(sys.stdin), sys.argv[1])
    print(f'\n### {len(rows)} hosted jobs verified\n')
    print('| Job | Runner |\n| --- | --- |')
    for name, runner, url in rows:
        print(f'| [{name}]({url}) | {runner} |')
