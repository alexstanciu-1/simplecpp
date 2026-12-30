"""Carry local Connector/C byte streams over the test parent's standard pipes."""

from contextlib import contextmanager
import os
import struct
import threading
import _winapi as win


@contextmanager
def serve(name):
    address = r'\\.\pipe' + '\\' + name
    start, stop = threading.Event(), threading.Event()
    streams, readers, errors = {}, [], []
    output, handles = threading.Lock(), threading.Lock()

    def send(number, data=b''):
        with output:
            packet = struct.pack('!II', number, len(data)) + data
            while packet:
                packet = packet[os.write(1, packet):]

    def read(number, handle):
        try:
            while not stop.is_set():
                request, _ = win.ReadFile(handle, 65536, overlapped=True)
                count, status = request.GetOverlappedResult(True)
                if status or not count:
                    break
                send(number, request.getbuffer())
        except BrokenPipeError:
            pass
        except BaseException as error:
            errors.append(error)
        finally:
            with handles:
                del streams[number]
                win.CloseHandle(handle)
            send(number)

    def receive(size):
        data = bytearray()
        while len(data) < size:
            part = os.read(0, size - len(data))
            if not part:
                raise EOFError('Database transport closed')
            data.extend(part)
        return bytes(data)

    def write():
        try:
            while True:
                number, size = struct.unpack('!II', receive(8))
                if not number:
                    break
                assert 0 < size <= 65536
                data = receive(size)
                with handles:
                    handle = streams.get(number)
                    if handle is not None:
                        request, _ = win.WriteFile(handle, data, overlapped=True)
                        assert request.GetOverlappedResult(True) == (size, 0)
        except BaseException as error:
            errors.append(error)

    def accept():
        try:
            while not stop.is_set():
                # PIPE_ACCESS_DUPLEX, byte mode, PIPE_REJECT_REMOTE_CLIENTS.
                handle = win.CreateNamedPipe(address, 3 | win.FILE_FLAG_OVERLAPPED, 8, 255, 65536, 65536, 5000, 0)
                pending = win.ConnectNamedPipe(handle, overlapped=True)
                start.set()
                while win.WaitForSingleObject(pending.event, 100) == win.WAIT_TIMEOUT:
                    if stop.is_set():
                        pending.cancel()
                        pending.GetOverlappedResult(True)
                        win.CloseHandle(handle)
                        return
                assert pending.GetOverlappedResult(True)[1] == 0
                number = len(readers) + 1
                with handles:
                    streams[number] = handle
                send(number)
                reader = threading.Thread(target=read, args=(number, handle), daemon=True)
                readers.append(reader)
                reader.start()
        except BaseException as error:
            errors.append(error)
            start.set()

    listener = threading.Thread(target=accept, daemon=True)
    writer = threading.Thread(target=write, daemon=True)
    writer.start()
    listener.start()
    try:
        assert start.wait(5)
        if errors:
            raise errors[0]
        yield
    finally:
        stop.set()
        listener.join(2)
        for reader in readers:
            reader.join(2)
        send(0)
        writer.join(2)
        if errors:
            raise errors[0]
        assert not streams and not listener.is_alive() and not writer.is_alive()
