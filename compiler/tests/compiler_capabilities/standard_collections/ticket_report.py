"""Replay ticket-report and both alternate entry points from a sample_clients.py trial.

Requires the MariaDB tools and a short TMPDIR. Each run uses a private Unix socket.
"""
from pathlib import Path
import sys
import tempfile

from compatibility import walkthroughs
from run import TARGETS


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve(strict=True)
    for provider in ('production', *TARGETS):
        for target in TARGETS:
            pair = root / (provider + '-' + target)
            with tempfile.TemporaryDirectory(prefix='tickets-') as work:
                walkthroughs.ticket_report(pair / 'ticket-report/bin/program', Path(work),
                                           checked=pair / 'checked-count/bin/program',
                                           alternate=pair / 'query-states/bin/program')
            print(pair.name, 'ticket reporting and query states passed', flush=True)
