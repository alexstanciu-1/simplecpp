"""Replay the private loopback walkthroughs on a completed sample_clients.py trial.

Run on dev002 with cgi-fcgi and Apache available. Use a short TMPDIR for Unix sockets.
"""
from pathlib import Path
import sys
import tempfile

from compatibility import walkthroughs
from run import TARGETS


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve(strict=True)
    for sdk in ('production', *TARGETS):
        for target in TARGETS:
            pair = root / (sdk + '-' + target)
            server = pair / 'preferences-api/bin/program'
            client = pair / 'preference-client/bin/program'
            with tempfile.TemporaryDirectory(prefix='prefs-') as work:
                walkthroughs.preferences_api(server, Path(work))
                walkthroughs.check_preference_pair(client, server, Path(work))
            print(pair.name, 'single and persistent requests passed', flush=True)
