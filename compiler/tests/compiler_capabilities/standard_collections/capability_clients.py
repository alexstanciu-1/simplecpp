"""Run grouped capability fixtures as isolated projects with the published SDK.

Use the same WORK as compatibility.py. Native-only instrumentation and
declaration failures remain in the original capability driver.
"""
import importlib.util
import subprocess

import compatibility
from run import ENV, TESTS

spec = importlib.util.spec_from_file_location('capability_driver', TESTS.parent/'run.py')
driver = importlib.util.module_from_spec(spec)
spec.loader.exec_module(driver)


def prepare(name, source):
    source.mkdir()
    driver.stage_fixture(name, source)


def verify(name, program, folder):
    folder.mkdir()
    cases = [(0, driver.SUCCESS_OUTPUT.get(name, b''), b''), *driver.RUNTIME_FAILURES.get(name, ())]
    for argc, stdout, stderr in cases:
        p = subprocess.run([program, *(['arg'] * argc)], cwd=folder, env=ENV, stdin=subprocess.DEVNULL,
                           capture_output=True, timeout=15)
        assert (p.returncode, p.stdout, p.stderr) == (int(bool(stderr)), stdout, stderr), (name, argc, p)
    return len(cases)


if __name__ == '__main__':
    compatibility.main(driver.FIXTURE_NAMES, prepare, verify, __doc__)
