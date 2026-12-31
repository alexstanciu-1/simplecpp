"""Refuse a mismatched clock declaration before publishing any datetime archive."""

from pathlib import Path
import os
import subprocess
import sys
import tempfile

sdk = Path(sys.argv[1]).resolve()
probe = sdk/'datetime/clock_abi.c'
original = probe.read_bytes()
catalog = sdk/'runtime_2/module.json'
before = catalog.read_bytes()
with tempfile.TemporaryDirectory() as work:
    try:
        record = b'clock_sample' if b'sizeof(clock_sample)' in original else b'struct timespec'
        expected = b'sizeof(' + record + b') == 16'
        assert original.count(expected) == 1
        probe.write_bytes(original.replace(expected, b'sizeof(' + record + b') == 24'))
        for role in ('utc', 'clock', 'date', 'strtotime'):
            archive = Path(work)/role
            seen = subprocess.run([os.environ.get('PHP', 'php8.5'), sdk/f'publish_datetime_{role}.php', archive],
                                  capture_output=True, cwd=sdk, timeout=30)
            assert seen.returncode == 1 and not seen.stdout, (role, seen)
            assert b'Incompatible Runtime 2 host clock ABI' in seen.stderr, (role, seen)
            assert b'static assertion failed' in seen.stderr and b'== 24' in seen.stderr, (role, seen)
            assert not archive.exists() and catalog.read_bytes() == before
    finally:
        probe.write_bytes(original)
print('All four datetime publishers rejected a failed native declaration check before publication')
