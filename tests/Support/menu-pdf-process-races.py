"""Opt-in real process isolation/restart test. Only creates/removes its own temp files."""
import json, os, shutil, subprocess, sys, tempfile, time
from pathlib import Path
root=Path(__file__).resolve().parents[2]
source=Path(sys.argv[1]).resolve(strict=True)
work=Path(tempfile.mkdtemp(prefix='acerca-pdf-process-race-'))
lock=work/'host.lock';lock.write_bytes(b'0')
env={**os.environ,'MENU_PDF_HOST_LOCK':str(lock),'PYTHONDONTWRITEBYTECODE':'1'}
def command(folder):
    folder.mkdir();shutil.copyfile(source,folder/'original.pdf')
    return [sys.executable,str(root/'scripts/menu-pdf-convert.py'),str(folder/'original.pdf'),str(folder),os.environ['MENU_PDF_INFO'],os.environ['MENU_PDF_RENDERER'],os.environ['MENU_PDF_PHP'],'150','80','500','512','180','12000000','104857600']
cmd_a=command(work/'domain-a');cmd_b=command(work/'domain-b')
flags=subprocess.CREATE_NO_WINDOW if os.name=='nt' else 0
first=subprocess.Popen(cmd_a,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True,env=env,creationflags=flags)
try:
    # Real progress event is the synchronization barrier: renderer owns the host slot.
    while True:
        line=first.stdout.readline()
        if not line: raise RuntimeError('First converter failed before barrier')
        event=json.loads(line)
        if event.get('completed')==1: break
    before=json.loads((work/'domain-a/progress.json').read_text())['pages'][0]
    probe=subprocess.run([os.environ['MENU_PDF_PHP'],'-r',"$f=fopen($argv[1],'r+');exit(flock($f,LOCK_EX|LOCK_NB)?1:0);",str(lock)],capture_output=True,timeout=10,creationflags=flags)
    assert probe.returncode==0, 'PHP cleanup lock must interoperate with Python conversion lock'
    other=subprocess.run(cmd_b,capture_output=True,text=True,env=env,timeout=20,creationflags=flags)
    assert other.returncode==75, ('Second physical-host conversion was not rejected',other.returncode)
    first.terminate();first.communicate(timeout=20)
    retry=subprocess.run(cmd_a,capture_output=True,text=True,env=env,timeout=300,creationflags=flags)
    assert retry.returncode==0, 'Restart failed'
    manifest=json.loads((work/'domain-a/manifest.json').read_text())
    assert manifest['pages'][0]==before, 'Verified page was rendered again'
    assert not list((work/'domain-a').glob('*.png')), 'Raster leaked'
    result={'shared_slot_rejected_second_process':True,'php_cleanup_blocked_by_python':True,'restart_completed':True,'verified_first_page_reused':True,'pages':len(manifest['pages']),'work_directory':str(work)}
    (work/'result.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
finally:
    if first.poll() is None: first.terminate();first.communicate(timeout=20)
