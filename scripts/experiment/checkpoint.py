"""Closed checkpoint publication. Only the owner may invoke --publish.
Read-only --check validates files and index; --commit verifies final SHA/tree.
"""
import argparse,hashlib,json,os,pathlib,subprocess,sys,urllib.request
ROOT=pathlib.Path(__file__).resolve().parents[2]
BASE='31dc175023d6ce4b535638fba525810ae59e524c'
BRANCH='checkpoint/experimento-ia-20261130'
REMOTE='https://github.com/ingefrain/acerca-experimento-ia.git'
MANIFEST='docs/EXPERIMENTO_IA_MANIFIESTO.json'
def require(ok,message):
 if not ok:raise RuntimeError(message)
def git(*args,data=None):
 p=subprocess.run(['git','-C',str(ROOT),*args],input=data,stdout=subprocess.PIPE,stderr=subprocess.PIPE)
 require(p.returncode==0,'Git operation failed: '+str(args[:2]))
 return p.stdout
def digest(b):return hashlib.sha256(b).hexdigest()
def blob(path,b):return git('hash-object','--path='+path,'--stdin',data=b).decode().strip()
def tree(ref):
 out={}
 for row in git('ls-tree','-rz',ref).split(b'\0'):
  if not row:continue
  meta,p=row.split(b'\t',1);mode,kind,oid=meta.split();require(kind==b'blob','Non-file tree entry rejected')
  out[p.decode()]={'blob':oid.decode(),'mode':mode.decode()}
 return out
def index():
 out={}
 for row in git('ls-files','--stage','-z').split(b'\0'):
  if not row:continue
  meta,p=row.split(b'\t',1);mode,oid,stage=meta.split();require(stage==b'0','Unmerged index')
  out[p.decode()]={'blob':oid.decode(),'mode':mode.decode()}
 return out
def load(expected):
 raw=(ROOT/MANIFEST).read_bytes();require(digest(raw)==expected,'Manifest seal differs')
 m=json.loads(raw);require(m['base']==BASE and m['branch']==BRANCH,'Wrong checkpoint identity')
 files=m['files'];require(MANIFEST not in files,'Manifest cannot hash itself')
 for path,meta in files.items():
  require(not pathlib.PurePosixPath(path).is_absolute() and '..' not in pathlib.PurePosixPath(path).parts and '\\' not in path,'Unsafe manifest path')
  require(meta['mode'] in ('100644','100755'),'Links/submodules forbidden')
 files={**files,MANIFEST:{'sha256':digest(raw),'blob':blob(MANIFEST,raw),'mode':'100644'}}
 return files

def worktree(files):
 for path,meta in files.items():
  f=ROOT/path;require(f.is_file() and not f.is_symlink(),'Missing or linked file: '+path)
  data=f.read_bytes(); normalized=data.replace(b'\r\n',b'\n') if b'\0' not in data[:8192] else data
  require(digest(normalized)==meta['sha256'],'File hash differs: '+path)
  # SHA-1 blob was sealed after Git clean normalization; only SHA-256 needs recomputing here.
 visible=set(x.decode() for x in git('ls-files','--others','--exclude-standard','-z').split(b'\0') if x)
 require(visible<=set(files),'Unexpected untracked files: '+', '.join(sorted(visible-set(files))[:8]))


def expected_tree(files):return {p:{'blob':m['blob'],'mode':m['mode']} for p,m in files.items()}
def check_index(files):
 current=index();wanted=expected_tree(files);base={}
 require(current==base or current==wanted,'Index is neither empty nor exact approved package')
 return current==wanted

def remote_guard(head):
 require(git('remote','get-url','origin').decode().strip()==REMOTE,'Unexpected remote')
 refs={r.split()[1].decode():r.split()[0].decode() for r in git('ls-remote','--refs','origin').splitlines()}
 require(set(refs)<= {'refs/heads/'+BRANCH},'Destination has other branches or tags; empty repository required')
 remote=refs.get('refs/heads/'+BRANCH);require(remote is None or remote==head,'Checkpoint branch already points elsewhere')
 # Credential manager response remains in memory and is never logged.
 env={**os.environ,'GIT_TERMINAL_PROMPT':'0','GCM_INTERACTIVE':'Never'}
 c=subprocess.run(['git','-C',str(ROOT),'credential','fill'],input=b'protocol=https\nhost=github.com\npath=ingefrain/acerca-experimento-ia.git\n\n',stdout=subprocess.PIPE,stderr=subprocess.PIPE,env=env)
 require(c.returncode==0,'Cannot verify GitHub privacy without owner credential manager')
 cred=dict(line.split('=',1) for line in c.stdout.decode().splitlines() if '=' in line)
 token=cred.get('password');require(bool(token),'Missing credential manager token')
 def api(suffix):
  req=urllib.request.Request('https://api.github.com/repos/ingefrain/acerca-experimento-ia'+suffix,headers={'Authorization':'Bearer '+token,'Accept':'application/vnd.github+json','User-Agent':'Acerca-checkpoint-readonly'})
  with urllib.request.urlopen(req,timeout=20) as r:return json.load(r)
 repo=api('');require(repo.get('private') is True,'Repository privacy/default branch changed')
 require(api('/hooks')==[],'Repository webhook detected; review before push')
 require(api('/actions/workflows').get('total_count')==0,'Actions workflow detected; review before push')
 return remote

def main():
 ap=argparse.ArgumentParser();ap.add_argument('--seal',required=True);g=ap.add_mutually_exclusive_group(required=True);g.add_argument('--check',action='store_true');g.add_argument('--publish',action='store_true');g.add_argument('--commit');ap.add_argument('--check-remote',action='store_true');a=ap.parse_args()
 require((ROOT/'.git').is_dir(),'Standalone clone required')
 require(git('branch','--show-current').decode().strip()==BRANCH,'Wrong branch; master is never a target')
 require(not git('for-each-ref','--format=%(refname)','refs/heads/master').strip(),'No master is allowed in this clean experimental repository')
 files=load(a.seal);wanted=expected_tree(files);h=subprocess.run(['git','-C',str(ROOT),'rev-parse','--verify','HEAD'],capture_output=True);head=h.stdout.decode().strip() if h.returncode==0 else None
 if a.commit:
  require(a.commit==head and len(a.commit)==40,'Expected definitive full SHA must equal HEAD')
  require(tree(head)==wanted and len(git('rev-list','--parents','-n','1',head).split())==1,'Root commit tree differs or historical parent found')
  print('Verified definitive SHA: '+head);return
 require(head is None or (tree(head)==wanted and len(git('rev-list','--parents','-n','1',head).split())==1),'Unexpected HEAD')
 worktree(files);staged=check_index(files)
 if a.check_remote:remote_guard(head)
 if a.check:
  print('OK: sealed worktree; index '+('exact package' if staged else 'empty')+'; no Git mutation.');return
 # Owner-only explicit publication, no force and no merge.
 require(a.publish,'Publication not requested');remote=remote_guard(head)
 if head is None:
  if not staged:
   delta=sorted(wanted)
   git('--literal-pathspecs','add','--pathspec-from-file=-','--pathspec-file-nul',data=b'\0'.join(p.encode() for p in delta)+b'\0')
  require(index()==wanted,'Staged content differs; preserve index and inspect')
  sys.stdout.write(git('--no-pager','diff','--cached','--stat').decode('utf-8','replace'))
  git('commit','-m','Checkpoint experimental Acerca 2026-11-30')
  head=git('rev-parse','HEAD').decode().strip()
 require(tree(head)==wanted and len(git('rev-list','--parents','-n','1',head).split())==1,'Committed content differs; do not push')
 require(index()==wanted,'Index changed after commit')
 worktree(files);remote=remote_guard(head)
 if remote!=head:git('push','origin','HEAD:refs/heads/'+BRANCH)
 require(git('ls-remote','origin','refs/heads/'+BRANCH).decode().split()[0]==head,'Remote checkpoint SHA mismatch')
 require(not git('ls-remote','origin','refs/heads/master').strip(),'Unexpected master in experimental destination')
 print('Verified SHA: '+head+'\nOnly checkpoint branch published. Original checkouts and master untouched.')
if __name__=='__main__':
 try:main()
 except Exception as e:
  print('STOP: '+str(e) if isinstance(e,RuntimeError) else 'STOP: verification failed; no credentials printed',file=sys.stderr);sys.exit(1)
