import pathlib,subprocess,json,secrets,shutil,zipfile,time,os
R=pathlib.Path('/home/ubuntu/beply-docs-mod-20261209/core-plantillas-pdf');T=pathlib.Path('/home/ubuntu/beply-docs-core-bt8-20261206');N='bdm-core-plantillas-pdf'
def run(*a,**kw):return subprocess.run(a,check=True,**kw)
def docker(*a,**kw):return run('sudo','-n','docker',*a,**kw)
if shutil.disk_usage('/').free<8_000_000_000:raise SystemExit('Disco inferior a 8 GB')
R.mkdir(parents=True,exist_ok=True)
for src,dst in [(T/'core/facturascripts',R/'core'),(T/'Plugins',R/'Plugins'),(T/'runtime',R/'runtime')]:
 if not dst.exists():run('sudo','-n','cp','-a','--reflink=auto',str(src),str(dst))
for plug,tag in [('BeplyPDFStudio','v6.9'),('BeplyTheme','v8.6')]:
 target=R/'Plugins'/plug
 run('sudo','-n','rm','-rf',str(target))
 run('sudo','-n','python3','-m','zipfile','-e',str(R/f'{plug}-{tag}.zip'),str(R/'Plugins'))
run('sudo','-n','cp',str(T/'credentials.json'),str(R/'credentials.json'))
run('sudo','-n','chown','-R','ubuntu:ubuntu',str(R))
cred=json.loads((R/'credentials.json').read_text());cred['url']='http://127.0.0.1:18502';(R/'credentials.json').write_text(json.dumps(cred));(R/'credentials.json').chmod(0o600)
old=json.loads(subprocess.check_output(['sudo','-n','docker','inspect','beplydocs-core-bt8-fs'],text=True))[0]
env={x.split('=',1)[0]:x.split('=',1)[1] for x in old['Config']['Env']}
keep={k:v for k,v in env.items() if k.startswith('COREDOCS_')}
password=secrets.token_hex(24)
keep.update(POSTGRES_USER='docs',POSTGRES_PASSWORD=password,POSTGRES_DB='docs',FS_DB_TYPE='postgresql',FS_DB_HOST=N+'-pg',FS_DB_PORT='5432',FS_DB_NAME='docs',FS_DB_USER='docs',FS_DB_PASS=password,FS_DEBUG='false',FS_PORT='18502',WORKSPACE_ENV_PREFIX='COREDOCS',AUTO_BOOTSTRAP='false',COREDOCS_AUTO_BOOTSTRAP='false',COREDOCS_BASE_SEED='false',COREDOCS_BASE_SEED_FORCE='false',COREDOCS_WRITE_CONFIG='true',COREDOCS_SITE_URL='http://127.0.0.1:18502',PLUGIN_ARTIFACT_ATTESTATION_REQUIRED='false',BEPLY_CHAT_API_URL='')
(R/'.env').write_text(''.join(f'{k}={v}\n' for k,v in keep.items()));(R/'.env').chmod(0o600)
if subprocess.run(['sudo','-n','docker','network','inspect',N],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode:docker('network','create','--subnet','10.245.202.0/28',N,stdout=subprocess.DEVNULL)
exists=lambda name:subprocess.run(['sudo','-n','docker','inspect',name],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode==0
if not exists(N+'-pg'):
 docker('run','-d','--name',N+'-pg','--network',N,'--env-file',str(R/'.env'),'-v',str(R/'pgdata')+':/var/lib/postgresql/data','postgres:17.4',stdout=subprocess.DEVNULL)
for _ in range(40):
 if subprocess.run(['sudo','-n','docker','exec',N+'-pg','pg_isready','-U','docs','-d','docs'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode==0:break
 time.sleep(1)
else:raise SystemExit('DB no lista')
if not (R/'restored').exists():
 with (T/'seeded-clean.dump').open('rb') as f:docker('exec','-i',N+'-pg','pg_restore','-U','docs','-d','docs','--no-owner','--no-privileges',stdin=f,stdout=subprocess.DEVNULL)
 (R/'restored').touch()
if not exists(N+'-fs'):
 args=['run','-d','--name',N+'-fs','--network',N,'--env-file',str(R/'.env'),'-p','127.0.0.1:18502:80']
 for src,dst,mode in [(R/'core','/var/www/html','ro'),(R/'runtime/Dinamic','/var/www/html/Dinamic','rw'),(R/'runtime/MyFiles','/var/www/html/MyFiles','rw'),(R/'runtime/config.php','/var/www/html/config.php','rw'),(R/'Plugins','/var/www/html/Plugins','rw')]:args+=['-v',f'{src}:{dst}:{mode}']
 docker(*args,old['Config']['Image'],stdout=subprocess.DEVNULL)
(R/'runtime.json').write_text(json.dumps({'project':N,'url':'http://127.0.0.1:18502','coreVersion':'2025.71','plugin':'BeplyPDFStudio','runtimeDir':str(R)}))
print('Entorno propio creado: '+N+'; puerto 127.0.0.1:18502. Credenciales solo en archivo privado.')
