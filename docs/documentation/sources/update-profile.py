import pathlib,subprocess,shutil,zipfile
R=pathlib.Path('/home/ubuntu/beply-docs-mod-20261209/core-plantillas-pdf');N='bdm-core-plantillas-pdf-fs'
def d(*a):subprocess.run(['sudo','-n','docker',*a],check=True,stdout=subprocess.DEVNULL)
if shutil.disk_usage('/').free<8_000_000_000:raise SystemExit('Disco inferior a 8 GB')
d('stop',N)
try:
 for name,tag in [('BeplyBiblioteca','v2.0'),('BeplyOCR','v22.6')]:
  target=R/'Plugins'/name;shutil.rmtree(target)
  with zipfile.ZipFile(R/f'{name}-{tag}.zip') as z:
   assert all(not x.startswith('/') and '..' not in pathlib.Path(x).parts for x in z.namelist());z.extractall(R/'Plugins')
finally:d('start',N)
print('Perfil actualizado: Biblioteca 2.0 y Escáner 22.6; solo entorno propio.')

import time
for _ in range(40):
 c=subprocess.run(['curl','-s','-o','/dev/null','-w','%{http_code}','http://127.0.0.1:18502/login'],capture_output=True,text=True)
 if c.stdout=='200':break
 time.sleep(1)
cfg=R/'runtime/config.php';txt=cfg.read_text();txt=txt.replace("define('FS_DEBUG', true);", "define('FS_DEBUG', false);");cfg.write_text(txt)
assert "define('FS_DEBUG', false);" in cfg.read_text()
print('FS_DEBUG=false verificado en configuración propia (la imagen escribía true).')
