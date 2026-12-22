import pathlib,subprocess,json,zipfile,shutil,time,hashlib,re
R=pathlib.Path('/home/ubuntu/beply-docs-mod-20261209/core-plantillas-pdf');N='bdm-core-plantillas-pdf'
def d(*a):return subprocess.run(['sudo','-n','docker',*a],check=True,stdout=subprocess.DEVNULL)
# Instalación de core, sin captura: se necesitan menos de 50 MB.
# La captura se bloquea por separado bajo el umbral contractual de 8 GB.
if shutil.disk_usage('/').free<500_000_000:raise SystemExit('Sin margen para instalar el core.')
old=json.loads(subprocess.check_output(['sudo','-n','docker','inspect',N+'-fs'],text=True))[0]
d('stop',N+'-fs');d('rm',N+'-fs')
prior=R/'core-prior-2026.72'
if not prior.exists():(R/'core').rename(prior)
tmp=R/'core-unpack';tmp.mkdir(exist_ok=True)
with zipfile.ZipFile(R/'core-2025.71.zip') as z:
 assert all(not x.startswith('/') and '..' not in pathlib.Path(x).parts for x in z.namelist());z.extractall(tmp)
(tmp/'facturascripts').rename(R/'core');tmp.rmdir()
assert (R/'core/vendor/autoload.php').is_file()
kernel=R/'core/Core/Kernel.php';assert re.search(r'function version.*?return 2025\.71;',kernel.read_text(),re.S)
for name in ['Dinamic','MyFiles','Plugins']:(R/'core'/name).mkdir(exist_ok=True)
(R/'core/config.php').touch(exist_ok=True);shutil.copy2(R/'core/htaccess-sample',R/'core/.htaccess')
for folder in [R/'runtime/Dinamic',R/'runtime/MyFiles/Cache',R/'runtime/MyFiles/Tmp']:
 if folder.exists():shutil.rmtree(folder)
 folder.mkdir();folder.chmod(0o777)
env=R/'.env';env.write_text(env.read_text().replace('COREDOCS_WRITE_CONFIG=true','COREDOCS_WRITE_CONFIG=false'));env.chmod(0o600)
cfg=R/'runtime/config.php';cfg.write_text(cfg.read_text().replace("define('FS_DEBUG', true);","define('FS_DEBUG', false);"))
args=['run','-d','--name',N+'-fs','--network',N,'--env-file',str(env),'-p','127.0.0.1:18502:80']
for src,dst,mode in [(R/'core','/var/www/html','ro'),(R/'runtime/Dinamic','/var/www/html/Dinamic','rw'),(R/'runtime/MyFiles','/var/www/html/MyFiles','rw'),(R/'runtime/config.php','/var/www/html/config.php','rw'),(R/'Plugins','/var/www/html/Plugins','rw')]:args+=['-v',f'{src}:{dst}:{mode}']
d(*args,old['Config']['Image'])
for _ in range(60):
 c=subprocess.run(['curl','-s','-o','/dev/null','-w','%{http_code}','http://127.0.0.1:18502/login'],capture_output=True,text=True)
 if c.stdout=='200':break
 time.sleep(1)
else:raise SystemExit('Core 2025.71 no responde 200')
rt=json.loads((R/'runtime.json').read_text());rt['coreVersion']='2025.71';(R/'runtime.json').write_text(json.dumps(rt))
receipt={'coreVersion':'2025.71','source':'NeoRazorX/facturascripts release v2025.71 CORE.zip','zipSha256':hashlib.sha256((R/'core-2025.71.zip').read_bytes()).hexdigest(),'kernelSha256':hashlib.sha256(kernel.read_bytes()).hexdigest(),'priorTemplateCore':'2026.72','databaseSeed':'seeded-clean.dump de plantilla; recorridos por verificar en core 2025.71','loginHTTP':200,'debugConfigFalse':"define('FS_DEBUG', false);" in cfg.read_text()}
(R/'core-provenance.json').write_text(json.dumps(receipt,indent=2)+'\n')
print(json.dumps(receipt))
