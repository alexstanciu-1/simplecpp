"""Exercise selection and host evidence without installing Xcode or booting a device."""

from contextlib import redirect_stdout
from io import StringIO
import json
from pathlib import Path
import tempfile
import unittest

from simulator import select
from verify import PHASES, verify_report


def inventory(*versions):
    result = dict(runtimes=[], devices={})
    for value in versions:
        key = 'com.apple.CoreSimulator.SimRuntime.iOS-' + value.replace('.', '-')
        result['runtimes'].append(dict(isAvailable=True, identifier=key, version=value))
        result['devices'][key] = [dict(isAvailable=True, name='iPhone 16', state='Shutdown', udid='id-' + value)]
    return result


class SimulatorTest(unittest.TestCase):
    def test_prefer_minimum_over_model_and_boot_state(self):
        data = inventory('18.5', '18.0')
        next(iter(data['devices'].values()))[0].update(name='iPhone SE (3rd generation)', state='Booted')
        self.assertEqual(select(data)['udid'], 'id-18.0')
        self.assertEqual(select(data, 'id-18.5')['version'], '18.5')
        with self.assertRaises(SystemExit):
            select(data, 'id-18.5', minimum=True)

    def test_later_runtime_cannot_qualify_minimum(self):
        data = inventory('26.0', '18.6', '18.5', '18.0.1')
        self.assertEqual(select(data)['version'], '18.0.1')
        with self.assertRaises(SystemExit):
            select(data, minimum=True)
        with self.assertRaises(SystemExit):
            select(inventory('17.5', '26.0'))

    def test_unavailable_runtime_and_non_iphone(self):
        data = inventory('18.0', '18.5')
        data['runtimes'][0]['isAvailable'] = False
        self.assertEqual(select(data)['version'], '18.5')
        data['runtimes'][0]['isAvailable'] = True
        next(iter(data['devices'].values()))[0]['name'] = 'iPad'
        with self.assertRaises(SystemExit):
            select(data, minimum=True)

    def test_observed_version_and_authored_responses(self):
        with tempfile.TemporaryDirectory() as work, redirect_stdout(StringIO()):
            for label, os in [('minimum', '18.0'), ('later', '18.5')]:
                directory = Path(work) / label
                directory.mkdir()
                (directory / 'simulator.json').write_text(json.dumps(select(inventory(os))))
                observations = []
                for phase, ready in zip(PHASES, (0, 1, 0)):
                    artifact = phase + '.json'
                    observations.append(dict(phase=phase, host_ready=ready, status=0, artifact=artifact))
                    (directory / artifact).write_text(json.dumps(dict(
                        platform_info=dict(os='IOS', architecture='Arm64', os_version=None),
                        webview_status='Available' if ready else 'NeedsHost',
                        text_ok=True, vector_ok=True, checked_failure_preserved=True, retry_ok=True, cleaned=1)))
                report = directory / 'report.json'
                receipt = dict(observed_ios=os + '.0', observations=observations, failure=None)
                report.write_text(json.dumps(receipt))
                verify_report(directory, minimum=label == 'minimum')
                if label == 'later':
                    with self.assertRaises(SystemExit):
                        verify_report(directory, minimum=True)
                for observed in (None, '18.0.1', '26.0', 'invalid'):
                    report.write_text(json.dumps(dict(receipt, observed_ios=observed)))
                    with self.assertRaises(SystemExit):
                        verify_report(directory)


if __name__ == '__main__':
    unittest.main()
