#!/usr/bin/env python3
"""Stand-in for the OpenM3 build tool. The ordinary runtime helper lives in main.phs."""
import json
import re
import sys

sources = {}
plans = {}
grammar = re.compile(rb'\{\s*(ROOT\s+)?Invoices\.\{Id WHERE Id=(\$?\w+)\}\s*\}')
for line in sys.stdin.buffer:
    request = json.loads(line)
    response = dict(version=1, id=request['id'])
    if request['op'] == 'source':
        sources[request['source']] = request['text'].encode()
    elif request['op'] == 'parse':
        opening = request['opening']
        match = grammar.match(sources[request['source']], opening)
        if match:
            handle = str(len(plans))
            plans[handle] = 'orm_read_invoices'
            response.update(handle=handle, end=match.end(), captures=[match.start(2)],
                            root_type='App', result_property=None if match[1] else 'Invoices')
        else:
            response['error'] = dict(offset=opening, message='Expected invoice selection')
    elif request['op'] == 'generate':
        param, = request['parameters']
        if param['type'] not in ('int', 'int64'):
            response['error'] = dict(message='Invoice Id requires an integer')
        else:
            helper = plans[request['handle']]
            response['body'] = f"return {helper}(${param['name']});"
    print(json.dumps(response), flush=True)
