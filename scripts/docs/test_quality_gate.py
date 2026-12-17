import hashlib,json,subprocess,tempfile,unittest
from pathlib import Path
from quality_gate import verify,MANIFEST,TEXT,SHOTS,VIDEO

class QualityGateTest(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory();self.root=Path(self.tmp.name)
  subprocess.run(['git','init','-q',str(self.root)],check=True)
  self.files={'catalog.json':json.dumps({'pages':[{'id':'invoice'}]}),'article.html':'<h2 id="customer">Cliente</h2><p>Explanation with actual field effects.</p>',
   'coverage.json':json.dumps({'inventoryReviewed':True,'elements':[{'id':'customer','pageId':'invoice','anchor':'customer','status':'reviewed','explanationEvidence':'Customer effect reviewed against code and actual screen.'}]}),
   'video.mp4':'fixture','captions.vtt':'WEBVTT','screenshot.png':'fixture','capture.mjs':'fixture','review.md':'Specific playback observations and functional checks.'}
  for n,s in self.files.items():(self.root/n).write_text(s)
  self.data={'schema':1,'status':'ready-for-user-review','producer':'producer','reviewer':'coordinator','catalog':'catalog.json','coverage':'coverage.json',
   'inputs':{n:hashlib.sha256(s.encode()).hexdigest() for n,s in self.files.items()},'pages':{'invoice':{'article':'article.html','video':'video.mp4','captions':'captions.vtt','recordingScript':'capture.mjs','scenarioEvidence':'review.md','screenshots':['screenshot.png'],'voiceStatus':'provisional-local','segments':[{'kind':k,'start':i*10,'end':(i+1)*10} for i,k in enumerate(['intro','cover','walkthrough','outro'])]}}}
  for group,checks in [('textChecks',TEXT),('screenshotChecks',SHOTS),('videoChecks',VIDEO)]:self.data['pages']['invoice'][group]={k:{'status':'passed','note':'Specific observation from independent review.','evidence':'review.md'} for k in checks}
  self.save()
 def tearDown(self):self.tmp.cleanup()
 def save(self):
  p=self.root/MANIFEST;p.parent.mkdir(parents=True,exist_ok=True);p.write_text(json.dumps(self.data));subprocess.run(['git','-C',str(self.root),'add','.'],check=True)
 def test_valid_receipt_is_not_user_approval(self):self.assertEqual(verify(self.root)['status'],'quality-reviewed-not-user-approved')
 def test_changed_video_requires_new_review(self):
  (self.root/'video.mp4').write_text('changed')
  with self.assertRaisesRegex(ValueError,'input changed'):verify(self.root)
 def test_missing_intro_blocks(self):
  self.data['pages']['invoice']['segments'].pop(0);self.save()
  with self.assertRaisesRegex(ValueError,'intro/cover'):verify(self.root)
 def test_missing_page_review_blocks(self):
  self.data['pages']={};self.save()
  with self.assertRaisesRegex(ValueError,'every catalog'):verify(self.root)
 def test_self_approval_blocks(self):
  self.data['reviewer']='producer';self.save()
  with self.assertRaisesRegex(ValueError,'independent'):verify(self.root)
 def test_missing_click_review_blocks(self):
  del self.data['pages']['invoice']['videoChecks']['cursor_and_clicks'];self.save()
  with self.assertRaisesRegex(ValueError,'cursor_and_clicks'):verify(self.root)
 def test_no_inventory_approval_blocks(self):
  p=self.root/'coverage.json';c=json.loads(p.read_text());c['inventoryReviewed']=False;p.write_text(json.dumps(c));self.data['inputs']['coverage.json']=hashlib.sha256(p.read_bytes()).hexdigest();self.save()
  with self.assertRaisesRegex(ValueError,'inventory not reviewed'):verify(self.root)
if __name__=='__main__':unittest.main()
