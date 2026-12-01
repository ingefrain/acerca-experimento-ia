import importlib.util,pathlib,tempfile,unittest,json,hashlib
from unittest.mock import patch
spec=importlib.util.spec_from_file_location('checkpoint',pathlib.Path(__file__).with_name('checkpoint.py'));c=importlib.util.module_from_spec(spec);spec.loader.exec_module(c)
class PublisherIntegrity(unittest.TestCase):
 def setUp(self):
  self.temp=tempfile.TemporaryDirectory();self.root=pathlib.Path(self.temp.name);self.p=patch.object(c,'ROOT',self.root);self.p.start();(self.root/'docs').mkdir();self.files={'safe.txt':{'sha256':hashlib.sha256(b'approved\n').hexdigest(),'blob':'a'*40,'mode':'100644'}};(self.root/'safe.txt').write_bytes(b'approved\n')
 def tearDown(self):self.p.stop();self.temp.cleanup()
 def manifest(self,files=None):
  data=json.dumps({'base':c.BASE,'branch':c.BRANCH,'files':self.files if files is None else files}).encode();(self.root/c.MANIFEST).write_bytes(data);return hashlib.sha256(data).hexdigest()
 def test_valid_manifest(self):
  seal=self.manifest()
  with patch.object(c,'blob',return_value='b'*40):self.assertEqual(set(c.load(seal)),{'safe.txt',c.MANIFEST})
 def test_tampered_seal(self):
  self.manifest()
  with self.assertRaisesRegex(RuntimeError,'seal'):c.load('0'*64)
 def test_unsafe_path(self):
  seal=self.manifest({'../outside':self.files['safe.txt']})
  with self.assertRaisesRegex(RuntimeError,'Unsafe'):c.load(seal)
 def test_symlink_mode(self):
  seal=self.manifest({'safe.txt':{**self.files['safe.txt'],'mode':'120000'}})
  with self.assertRaisesRegex(RuntimeError,'Links'):c.load(seal)
 def test_index_empty(self):
  with patch.object(c,'index',return_value={}):self.assertFalse(c.check_index(self.files))
 def test_index_exact_resume(self):
  with patch.object(c,'index',return_value=c.expected_tree(self.files)):self.assertTrue(c.check_index(self.files))
 def test_index_altered(self):
  with patch.object(c,'index',return_value={'outside':{'blob':'c'*40,'mode':'100644'}}):
   with self.assertRaisesRegex(RuntimeError,'Index'):c.check_index(self.files)
 def test_worktree_changed(self):
  (self.root/'safe.txt').write_bytes(b'not approved')
  with self.assertRaisesRegex(RuntimeError,'hash'):c.worktree(self.files)
 def test_crlf_allowed_only_for_text(self):
  (self.root/'safe.txt').write_bytes(b'approved\r\n')
  with patch.object(c,'git',return_value=b'safe.txt\0'):c.worktree(self.files)
 def test_unlisted_file(self):
  with patch.object(c,'git',return_value=b'unlisted.txt\0'):
   with self.assertRaisesRegex(RuntimeError,'Unexpected'):c.worktree(self.files)
 def test_wrong_remote_never_reaches_credentials(self):
  with patch.object(c,'git',return_value=b'https://github.com/ingefrain/acerca.git\n'):
   with self.assertRaisesRegex(RuntimeError,'remote'):c.remote_guard(None)
 def test_preexisting_branch_rejected(self):
  with patch.object(c,'git',side_effect=[c.REMOTE.encode(),b'abc refs/heads/master\n']):
   with self.assertRaisesRegex(RuntimeError,'other branches'):c.remote_guard(None)
if __name__=='__main__':unittest.main()
