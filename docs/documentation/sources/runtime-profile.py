import pathlib,configparser,json,hashlib,subprocess,re
r=pathlib.Path('/home/ubuntu/beply-docs-mod-20261209/core-plantillas-pdf')
out={'schema':1,'profile':'Core FS 2025.71, plantilla core-bt8 aislada y tags solicitados; regla 2','coreVersion':re.search(r'function version.*?return ([0-9.]+);',(r/'core/Core/Kernel.php').read_text(),re.S).group(1),'plugins':{},'host':'devtono-e2e','port':18502,'source':'Core 2025.71 de release oficial; perfil aislado con PDF 6.9, Theme 8.6, Biblioteca 2.0 y OCR 22.6 de ZIP oficiales'}
for d in sorted((r/'Plugins').iterdir()):
 if not (d/'facturascripts.ini').exists():continue
 cp=configparser.ConfigParser();cp.read_string('[p]\n'+(d/'facturascripts.ini').read_text());v=cp['p'].get('version','').strip('"')
 h=hashlib.sha256();count=0
 for f in sorted(d.rglob('*')):
  if f.is_file() and '.git' not in f.parts:
   h.update(str(f.relative_to(d)).encode());h.update(hashlib.sha256(f.read_bytes()).digest());count+=1
 out['plugins'][d.name]={'version':v,'source':'release ZIP oficial' if d.name in ['BeplyPDFStudio','BeplyTheme','BeplyBiblioteca','BeplyOCR'] else 'plantilla core-bt8 autorizada','fileCount':count,'treeSha256':h.hexdigest()}
(r/'recording-profile.json').write_text(json.dumps(out,ensure_ascii=False,indent=2)+'\n')
print(json.dumps({k:v['version'] for k,v in out['plugins'].items()}))
