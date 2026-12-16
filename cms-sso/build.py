"""Build inspectable CMS connector candidates; never deploy or read credentials."""
import argparse,hashlib,io,json,subprocess,zipfile
from pathlib import Path
ROOT=Path(__file__).resolve().parent

def archive(files):
 buffer=io.BytesIO()
 with zipfile.ZipFile(buffer,'w',zipfile.ZIP_DEFLATED) as z:
  for name,data in sorted(files.items()):
   info=zipfile.ZipInfo(name,(2026,1,1,0,0,0));info.compress_type=zipfile.ZIP_DEFLATED;info.external_attr=0o644<<16;z.writestr(info,data)
 return buffer.getvalue()
def build(dest):
 dest=Path(dest).resolve();dest.mkdir(parents=True,exist_ok=True)
 common=(ROOT/'common/Protocol.php').read_bytes()
 for p in [ROOT/'wordpress/Protocol.php',ROOT/'joomla/system/src/Protocol.php']:
  if p.read_bytes()!=common:raise ValueError('COMMON_PROTOCOL_COPY_CHANGED')
 wp={f'dj-catalogue-sso/{p.relative_to(ROOT/"wordpress").as_posix()}':p.read_bytes() for p in (ROOT/'wordpress').rglob('*') if p.is_file()}
 packages={'dj-catalogue-sso-wordpress.zip':archive(wp)}
 nested={}
 for group in ['system','authentication']:
  folder=ROOT/'joomla'/group;nested['plg_'+group+'_djcatalogsso.zip']=archive({p.relative_to(folder).as_posix():p.read_bytes() for p in folder.rglob('*') if p.is_file()})
 nested.update({n:(ROOT/'joomla'/n).read_bytes() for n in ['pkg_djcatalogsso.xml','script.php']});packages['pkg_djcatalogsso-joomla.zip']=archive(nested)
 for name,data in packages.items():
  p=dest/name
  if p.exists() and p.read_bytes()!=data:raise ValueError('EXISTING_ARTIFACT_CHANGED')
  if not p.exists():p.write_bytes(data)
  p.chmod(0o644)
 revision=subprocess.check_output(['git','rev-parse','HEAD'],cwd=ROOT,text=True).strip();dirty=bool(subprocess.check_output(['git','status','--porcelain'],cwd=ROOT,text=True).strip())
 result={'format':'dj-cms-sso-artifacts/1','source_revision':revision,'candidate_worktree_dirty':dirty,'files':{n:hashlib.sha256(data).hexdigest() for n,data in packages.items()},'deployed':False,'credentials_included':False}
 (dest/'BUILD.json').write_text(json.dumps(result,indent=2)+'\n');return result
if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('destination');print(json.dumps(build(p.parse_args().destination)))
