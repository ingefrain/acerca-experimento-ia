"""Private CLI converter. Python stdlib only; Poppler and PHP GD are required.

No database, URLs or shell commands. All descendants inherit OS resource limits.
Windows Job Object limits aggregate CPU/memory and kills children on exit.
Linux rlimits bound each process; wall time and sequential execution bound the job.
"""
import ctypes
import hashlib
import json
import math
import os
from pathlib import Path
import re
import signal
import struct
import stat
import subprocess
import sys
import time


def host_slot():
    """One shared inode, no document or tenant data. Descendants retain the lock."""
    path = os.environ.get('MENU_PDF_HOST_LOCK')
    if not path:
        raise RuntimeError('Host lock not configured')
    fd = os.open(path, os.O_RDWR | (os.O_CREAT if os.name == 'nt' else os.O_NOFOLLOW), 0o600)
    if not stat.S_ISREG(os.fstat(fd).st_mode): raise RuntimeError('Invalid host lock')
    try:
        if os.name == 'nt':
            import msvcrt
            if os.fstat(fd).st_size == 0: os.write(fd, b'0')
            os.lseek(fd, 0, os.SEEK_SET)
            msvcrt.locking(fd, msvcrt.LK_NBLCK, 1)
        else:
            import fcntl
            fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
            os.nice(10)
            os.sched_setaffinity(0, {min(os.sched_getaffinity(0))})
    except (BlockingIOError, PermissionError, OSError):
        os.close(fd)
        sys.exit(75)
    return fd


def emit(event):
    print(json.dumps(event), flush=True)


def limits(memory, cpu):
    if os.name != 'nt':
        import resource
        # A timeout must terminate Poppler/PHP too, not leave orphan converters.
        if os.getpgrp() != os.getpid():
            os.setsid()
        signal.signal(signal.SIGTERM, lambda *_: os.killpg(os.getpgrp(), signal.SIGKILL))
        # Python coordinator <=128 MiB; one child <= configured cap (never two).
        resource.setrlimit(resource.RLIMIT_AS, (min(memory, 128*1024*1024), memory))
        resource.setrlimit(resource.RLIMIT_CPU, (cpu, cpu))
        resource.setrlimit(resource.RLIMIT_FSIZE, (64 * 1024 * 1024,) * 2)
        resource.setrlimit(resource.RLIMIT_NOFILE, (64, 64))
        return None
    from ctypes import wintypes as w
    class Basic(ctypes.Structure):
        _fields_ = [('processTime', ctypes.c_longlong), ('jobTime', ctypes.c_longlong), ('flags', w.DWORD),
                    ('minWS', ctypes.c_size_t), ('maxWS', ctypes.c_size_t), ('active', w.DWORD),
                    ('affinity', ctypes.c_size_t), ('priority', w.DWORD), ('scheduling', w.DWORD)]
    class IO(ctypes.Structure):
        _fields_ = [(x, ctypes.c_ulonglong) for x in ['ro', 'wo', 'oo', 'rb', 'wb', 'ob']]
    class Extended(ctypes.Structure):
        _fields_ = [('basic', Basic), ('io', IO), ('processMemory', ctypes.c_size_t),
                    ('jobMemory', ctypes.c_size_t), ('peakProcess', ctypes.c_size_t), ('peakJob', ctypes.c_size_t)]
    kernel = ctypes.WinDLL('kernel32', use_last_error=True)
    kernel.CreateJobObjectW.restype = w.HANDLE
    kernel.CreateJobObjectW.argtypes = [ctypes.c_void_p, w.LPCWSTR]
    kernel.SetInformationJobObject.argtypes = [w.HANDLE, ctypes.c_int, ctypes.c_void_p, w.DWORD]
    kernel.AssignProcessToJobObject.argtypes = [w.HANDLE, w.HANDLE]
    kernel.GetCurrentProcess.restype = w.HANDLE
    handle = kernel.CreateJobObjectW(None, None)
    info = Extended()
    info.basic.flags = 0x2000 | 0x100 | 0x200 | 0x4 | 0x8  # kill, process/job memory, job CPU, active count
    info.basic.jobTime = cpu * 10000000
    info.basic.active = 3
    info.processMemory = memory
    info.jobMemory = memory
    if not handle or not kernel.SetInformationJobObject(handle, 9, ctypes.byref(info), ctypes.sizeof(info)) or not kernel.AssignProcessToJobObject(handle, kernel.GetCurrentProcess()):
        raise RuntimeError('OS resource limits unavailable')
    return handle  # deliberately kept open until process exits


def main():
    source, output, info_bin, render_bin, php, dpi, quality, thumb, memory, cpu, max_pixels, max_bytes = sys.argv[1:]
    dpi, quality, thumb, memory, cpu, max_pixels, max_bytes = map(int, [dpi, quality, thumb, memory, cpu, max_pixels, max_bytes])
    slot = host_slot()
    job = limits(memory * 1024 * 1024, cpu)
    source, output = Path(source).resolve(strict=True), Path(output).resolve(strict=True)
    start = time.monotonic()
    def child_limits():
        import resource
        resource.setrlimit(resource.RLIMIT_AS, (memory*1024*1024, memory*1024*1024))
    def run(args):
        # On Linux the whole tree is pinned to one CPU; elapsed bound also bounds CPU.
        remaining = min(cpu, 285) - (time.monotonic() - start)
        if remaining <= 0: raise RuntimeError('Document time limit')
        p = subprocess.run(args, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                           timeout=min(60, remaining), creationflags=subprocess.CREATE_NO_WINDOW if os.name == 'nt' else 0,
                           pass_fds=(slot,) if os.name != 'nt' else (),
                           preexec_fn=child_limits if os.name != 'nt' else None,
                           env={**os.environ, 'LC_ALL': 'C', 'LANG': 'C'})
        if p.returncode: raise RuntimeError('Invalid document or conversion failed')
        return p.stdout.decode('utf-8', errors='replace'), bool(p.stderr)
    metadata, warning = run([info_bin, '-box', '-f', '1', '-l', '20', str(source)])
    if warning:
        raise RuntimeError('Invalid PDF structure')
    pages = re.search(r'^Pages:\s+(\d+)', metadata, re.M)
    if not pages or not 1 <= int(pages[1]) <= 20 or not re.search(r'^Encrypted:\s+no', metadata, re.M):
        raise RuntimeError('Page limit or encrypted document')
    count = int(pages[1])
    emit({'total': count})
    sizes = re.findall(r'^Page\s+\d+\s+size:\s+([\d.]+) x ([\d.]+) pts', metadata, re.M)
    if len(sizes) != count: raise RuntimeError('Missing page geometry')
    for width, height in sizes:
        w, h = math.ceil(float(width)*dpi/72), math.ceil(float(height)*dpi/72)
        if min(w, h) < 1 or max(w, h) > 8000 or w*h > max_pixels: raise RuntimeError('Page dimension limit')
    result = []
    total = 0
    source_hash = hashlib.sha256(source.read_bytes()).hexdigest()
    saved = output / 'progress.json'
    previous = json.loads(saved.read_text()) if saved.exists() else {}
    resume = previous.get('pages', []) if previous.get('pdf_sha256') == source_hash else []
    for index in range(1, count + 1):
        emit({'current': index})
        target = output / f'page-{index:02}.webp'
        if index <= len(resume) and target.exists():
            entry = resume[index-1]
            if entry['file'] == target.name and target.stat().st_size == entry['bytes'] and hashlib.sha256(target.read_bytes()).hexdigest() == entry['sha256'] and (index != 1 or (output/'thumbnail.webp').exists()):
                result.append(entry)
                total += entry['bytes']
                emit({'page': entry, 'completed': index})
                continue
        before = time.monotonic()
        prefix = output / 'raster'
        _, warn = run([render_bin, '-f', str(index), '-l', str(index), '-singlefile', '-cropbox', '-r', str(dpi), '-png', str(source), str(prefix)])
        warning = warning or warn
        png = prefix.with_suffix('.png')
        if png.stat().st_size > 64*1024*1024: raise RuntimeError('Temporary size limit')
        with png.open('rb') as stream: header = stream.read(24)
        if header[:8] != b'\x89PNG\r\n\x1a\n': raise RuntimeError('Invalid raster')
        w, h = struct.unpack('>II', header[16:24])
        if min(w, h) < 1 or max(w, h) > 8000 or w*h > max_pixels: raise RuntimeError('Raster dimension limit')
        target = output / f'page-{index:02}.webp'
        run([php, '-d', 'memory_limit=256M', str(Path(__file__).with_name('menu-pdf-encode.php')), str(png), str(target), str(quality), str(thumb if index == 1 else 0)])
        png.unlink()  # only the raster created by this operation
        data = target.read_bytes()
        total += len(data)
        if total > max_bytes or data[:4] != b'RIFF' or data[8:12] != b'WEBP': raise RuntimeError('Derivative integrity/size limit')
        result.append({'file': target.name, 'width': w, 'height': h, 'bytes': len(data), 'sha256': hashlib.sha256(data).hexdigest(), 'seconds': time.monotonic()-before})
        temporary = output/'progress.tmp'
        temporary.write_text(json.dumps({'pdf_sha256': source_hash, 'pages': result}), encoding='utf-8')
        os.replace(temporary, saved)
        emit({'page': result[-1], 'completed': index})
    manifest = {'engine': 'poppler-gd-webp-v1', 'dpi': dpi, 'quality': quality, 'pages': result,
                'thumbnail_sha256': hashlib.sha256((output/'thumbnail.webp').read_bytes()).hexdigest(),
                'pdf_sha256': source_hash, 'seconds': time.monotonic()-start, 'font_or_renderer_warnings': warning}
    (output/'manifest.json').write_text(json.dumps(manifest), encoding='utf-8')


if __name__ == '__main__':
    try:
        main()
    except Exception:
        # Never copy document text, names, paths, or tool diagnostics to application logs.
        print('PDF conversion rejected or unavailable', file=sys.stderr)
        sys.exit(1)
