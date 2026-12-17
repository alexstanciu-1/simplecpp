"""Run after batch.py setup. Memory samples are kept outside the timed trials."""
from batch import *
import threading, signal, shutil

def children():
    ids = set()
    for path in P('/proc/self/task').glob('*/children'):
        try:ids.update(map(int,path.read_text().split()))
        except ProcessLookupError:pass
        except FileNotFoundError:pass
    return ids

def sample(stop,rows):
    while not stop.wait(.005):
        rss = pss = count = 0
        for pid in children():
            try:
                status = (P('/proc')/str(pid)/'smaps_rollup').read_text()
            except (FileNotFoundError,ProcessLookupError,PermissionError):continue
            mem = {r.split(':')[0]:int(r.split()[1]) for r in status.splitlines()
                   if r.startswith(('Pss:', 'Rss:'))}
            rss += mem.get('Rss',0)
            pss += mem.get('Pss',0)
            count += 1
        rows.append((rss,pss,count))

def memory():
    for order in (arms,arms[1:]+arms[:1],arms[::-1]):
        for arm in order:
            stop = threading.Event()
            rows = []
            monitor = threading.Thread(target=sample,args=(stop,rows))
            monitor.start()
            try:build(arm,sources('mixed',256),objects(256))
            finally:
                stop.set()
                monitor.join()
            verify(objects(256))
            print('peak',arm,*[max(col) for col in zip(*rows)],flush=True)

def kill_backend(stop,killed):
    allowed = {P(shutil.which('clang-18')).resolve(), P('./worker').resolve()}
    while not stop.wait(.001):
        for pid in children():
            try:
                if (P('/proc')/str(pid)/'exe').resolve() in allowed:
                    # Only a child launched by the current isolated test process.
                    os.kill(pid,signal.SIGKILL)
                    killed.append(pid)
                    return
            except (FileNotFoundError,ProcessLookupError):pass

def digest(path):
    return hashlib.sha256(path.read_bytes()).digest()

def incremental():
    n = 256
    paths,objs = sources('mixed',n),objects(n)
    for arm in arms:
        generate('mixed')
        build(arm,paths,objs)
        verify(objs)
        keys = [digest(p) for p in paths]
        def edit_build():
            start = now()
            dirty = [i for i,p in enumerate(paths) if digest(p) != keys[i]]
            build(arm,[paths[i] for i in dirty],[objs[i] for i in dirty])
            elapsed = (now()-start)/1e6
            return dirty,elapsed
        assert edit_build()[0] == []
        noop = [edit_build()[1] for _ in range(6)]
        generate('mixed',True)
        rows = []
        for i in range(6):
            # Repeat the same dirty edit against the original key snapshot.
            dirty,ms = edit_build()
            assert dirty == [7],dirty
            rows.append(ms)
            verify(objs,True)
        print('incremental',arm,round(statistics.median(noop),3),round(statistics.median(rows),3))
        good = [digest(p) for p in objs]
        bad = P('malformed.ll')
        bad.write_text('define i64 @broken() { ret i64 }\n')
        for failure in ('parse','kill'):
            requests = list(paths)
            stop,killed = threading.Event(),[]
            if failure == 'parse':requests[18] = bad
            else:
                monitor = threading.Thread(target=kill_backend,args=(stop,killed))
                monitor.start()
            try:build(arm,requests,objs)
            except (RuntimeError,sp.CalledProcessError,BrokenPipeError):pass
            else:raise AssertionError('failed job reported success')
            finally:
                stop.set()
                if failure == 'kill':
                    monitor.join()
                    assert len(killed) == 1
            assert not children()
            assert good == [digest(p) for p in objs]
            build(arm,paths,objs)
            verify(objs,True)
            assert good == [digest(p) for p in objs]
            print('recovered',arm,failure,flush=True)
    generate('mixed')

def scaling():
    for lanes in (4,16):
        for arm in arms:
            rows = []
            for i in range(4):
                ms = build(arm,sources('mixed',256),objects(256),lanes)
                verify(objects(256))
                if i:rows.append(ms)
            print('scale',lanes,arm,round(statistics.median(rows),2),flush=True)

if __name__ == '__main__':
    for action in sys.argv[1:]:globals()[action]()
