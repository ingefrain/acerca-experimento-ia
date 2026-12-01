"""Read-only scan. Output never includes candidate secret values. Python 3.10+."""
import argparse,hashlib,json,pathlib,re,subprocess
ROOT=pathlib.Path(__file__).resolve().parents[2]
PATTERNS={
 'private_key':rb'-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----',
 'github_token':rb'\b(?:gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,})\b',
 'aws_access':rb'\bAKIA[A-Z0-9]{16}\b',
 'telegram_token':rb'\b[0-9]{7,12}:[A-Za-z0-9_-]{30,}\b',
 'env_secret':rb'(?mi)^[ \t]*(?:DB_PASSWORD|APP_KEY|[A-Z_]*(?:TOKEN|SECRET|PRIVATE_KEY))[ \t]*=[ \t]*([^\r\n]+)',
 'literal_password':rb"(?i)['\"](?:password|passwd|secret|bot_token|access_token)['\"][ \t]*=>[ \t]*['\"]([^'\"\r\n]+)['\"]",
 'credential_url':rb'\b(?:postgres(?:ql)?|mysql|https?)://[^\s/:]+:[^\s/@]+@',
}
EXCLUDED={'.git','vendor','node_modules','.experiment','artifacts','__pycache__','storage','cache'}
def git(*args):return subprocess.check_output(['git','-C',str(ROOT),*args])
def classify(kind,value,path):
 text=value.decode('utf-8',errors='replace').strip().strip('\"\'')
 if kind=='env_secret':
  if text in ('','null','false','true','base64:') or text.startswith(('${','<','your','example','test','FAKE')):return 'placeholder'
  if path.endswith('.md') and any(x in text.lower() for x in ['example','prueba','fictic','…','...']):return 'documented_placeholder'
 if kind=='literal_password':
  if text in ('contraseña','La contraseña actual no es correcta.'):return 'translation'
  if path.startswith(('tests/','database/factories/')):return 'test_literal_review'
 return 'review_required'
def scan(data,path,oid=None):
 found=[]
 if b'\0' in data[:8192]:return found
 for kind,pat in PATTERNS.items():
  for m in re.finditer(pat,data):
   value=m.group(1) if m.lastindex else m.group()
   found.append(dict(path=path,object=oid,kind=kind,line=data[:m.start()].count(b'\n')+1,fingerprint=hashlib.sha256(value).hexdigest(),classification=classify(kind,value,path)))
 return found
ap=argparse.ArgumentParser();ap.add_argument('--history',action='store_true');ap.add_argument('--output',required=True);a=ap.parse_args()
findings=[];count=0;binary=0
if a.history:
 objects=git('rev-list','--objects','--all').splitlines();proc=subprocess.Popen(['git','-C',str(ROOT),'cat-file','--batch'],stdin=subprocess.PIPE,stdout=subprocess.PIPE)
 for row in objects:
  parts=row.split(b' ',1);oid=parts[0];path=parts[1].decode('utf-8','replace') if len(parts)>1 else ''
  proc.stdin.write(oid+b'\n');proc.stdin.flush();hdr=proc.stdout.readline().split();size=int(hdr[2]);data=proc.stdout.read(size);proc.stdout.read(1)
  if hdr[1]==b'blob':
   count+=1;binary+=int(b'\0' in data[:8192]);findings.extend(scan(data,path,oid.decode()))
 proc.stdin.close();proc.wait()
else:
 import os
 for folder,dirs,files in os.walk(ROOT):
  dirs[:]=[d for d in dirs if d not in EXCLUDED and not d.startswith('.experiment-') and not (pathlib.Path(folder)/d).is_symlink()]
  for name in files:
   f=pathlib.Path(folder)/name;rel=f.relative_to(ROOT).as_posix()
   if rel.startswith(('public/build/','public/hot')):continue
   data=f.read_bytes();count+=1;binary+=int(b'\0' in data[:8192]);findings.extend(scan(data,rel))
result=dict(history=a.history,files_or_blobs=count,binary_not_text_scanned=binary,findings=findings)
pathlib.Path(a.output).write_text(json.dumps(result,indent=2),encoding='utf-8')
from collections import Counter
print(json.dumps(dict(files_or_blobs=count,binary_not_text_scanned=binary,classifications=dict(Counter(x['classification'] for x in findings)),kinds=dict(Counter(x['kind'] for x in findings)))))
