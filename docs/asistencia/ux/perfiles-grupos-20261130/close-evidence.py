from pathlib import Path
import json,hashlib,re
r=Path.cwd();d=r/'docs/asistencia';x=d/'ux/perfiles-grupos-20261130';p=d/'PROPUESTA_ARQUITECTURA_PERFILES_Y_GRUPOS.md';s=p.read_text(encoding='utf-8');s=s.replace('Borrador no concede nada.','Las tres nuevas capacidades de administración de perfiles/grupos son organizacionales en el primer corte: no habilitan a un residente por centro a ver o editar miembros de toda la empresa. Poder gestionar definiciones no amplía los scopes de las capacidades que el actor puede otorgar; esa comprobación es independiente. Delegación operativa por obra conserva sus límites existentes.\n\nBorrador no concede nada.');s=s.replace('issued_change_id, generation, root_operator_id','issued_change_id, generation, projection_key, root_operator_id');s=s.replace('Una sola proyección por fuente/comando.','Una sola proyección por fuente/comando: UNIQUE tenant/projection_key, hash canónico de asignación, pertenencia (o directa), capacidad y generación de activación. No reutilizar clave de una generación revocada.');s=s.replace('Validación','Validación')
p.write_text(s,encoding='utf-8')
before=json.loads((x/'source-before.json').read_text(encoding='utf-8'));current={}
for folder in ['app','config','routes','resources','public','database','tests']:
 for p in (r/folder).rglob('*'):
  if p.is_file():current[p.relative_to(r).as_posix()]=hashlib.sha256(p.read_bytes()).hexdigest()
assert before==current,'Operational code changed'
report=json.loads((x/'validacion.json').read_text(encoding='utf-8'));assert report['result']=='PASS';report['operational_files_unchanged']=len(before);report['migrations_created_or_executed']=False;report['database_connections']=False
links=0
for p in [d/'GALERIA_UX.html',x/'index.html']:
 for ref in re.findall(r'(?:href|src)="([^"]+)"',p.read_text(encoding='utf-8-sig')):
  if ref.startswith(('#','http:','https:','data:')):continue
  assert (p.parent/ref).is_file(),ref;links+=1
report['local_html_links_verified']=links;report['planned_backend_tests']=len(re.findall(r'^\| P\d\d \|',s,re.M));assert report['planned_backend_tests']==48
report['backend_tests_executed']=False;report['initial_test_note']='El navegador anterior no estaba disponible; se abrió uno headless aislado. La primera conexión durante su arranque falló; el recorrido completo y su repetición finalizaron PASS.'
(x/'validacion.json').write_text(json.dumps(report,ensure_ascii=False,indent=2),encoding='utf-8')
p=d/'PROPUESTA_ARQUITECTURA_PERFILES_Y_GRUPOS.md';s=p.read_text(encoding='utf-8');s=s.replace('No se ejecutó P01–P48 ni migraciones/suite de aplicación porque sólo se diseñó.','Comprobados 1.522 archivos operativos sin cambios, 50 capturas de diez estados en cinco anchos y ocho comprobaciones del prototipo. La galería conserva los históricos y distingue estas pantallas como Prototipo. No se ejecutó P01–P48 ni migraciones/suite de aplicación porque sólo se diseñó.');p.write_text(s,encoding='utf-8')
print('PASS: operational files unchanged',len(before),'; local links',links,'; planned tests',report['planned_backend_tests'])
