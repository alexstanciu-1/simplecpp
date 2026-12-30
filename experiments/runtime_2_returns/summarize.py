"""Summarize probe CSVs with one unmodified run and two --merge runs."""
import collections
import csv
import statistics
import sys

samples = collections.defaultdict(list)
for index, filename in enumerate(sys.argv[1:]):
    with open(filename) as stream:
        for row in csv.DictReader(stream):
            key = ('merged' if index else 'baseline', row['mode'], row['case'],
                   int(row['errors']), row['arm'])
            samples[key].append(float(row['ns']))
writer = csv.writer(sys.stdout, lineterminator='\n')
writer.writerow(['packing', 'mode', 'case', 'failures_per_4096', 'arm', 'samples', 'p25_ns', 'median_ns', 'p75_ns'])
for key, data in sorted(samples.items()):
    writer.writerow([*key, len(data), *(round(x, 4) for x in statistics.quantiles(data, n=4, method='inclusive'))])
