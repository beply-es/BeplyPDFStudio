import json,pathlib
B=pathlib.Path('/tmp/beply-agent-artifacts/claude-docs-modulos-20261209/modules/core-plantillas-pdf')
man=json.loads((B/'staging-manifest-faseA.json').read_text()) if (B/'staging-manifest-faseA.json').exists() else None
# manifest llega por rsync desde devtono (evidence/)
ev=B/'evidence/manifest-faseA.json'
man=json.loads(ev.read_text())
results=man['results']; files_all=man['manifest']
def fig(name,alt,caption):
    r=results[name]; assert r['status'].startswith('ok'), name
    return {'path':'core-plantillas-pdf/'+r['file'],'alt':alt,'caption':caption}
def F(spec): return fig(*spec)
def step(main,add=()):
    o={'path':main['path'],'alt':main['alt'],'caption':main['caption']}
    if add: o['additional']=[{'path':a['path'],'alt':a['alt'],'caption':a['caption']} for a in add]
    return o
D='documentos-correo-archivos.'
guides={
 D+'disenar-plantilla-pdf':{
  '1':step(F(('galeria-empresa','Galería de Plantillas PDF con la empresa Suministros Levante seleccionada y el diseño Resumen En uso.','En Ajustes → Plantillas PDF, selecciona tu empresa.'))),
  '2':step(F(('empresa-propia','Tarjeta del diseño Resumen con la marca En uso y el botón Configurar.','Pulsa Configurar en el diseño activo.'))),
  '3':step(F(('estilo-logo','Pestaña Logo del estilo PDF con el tamaño del logo.','En Logo, elige logotipo, posición y tamaño.')),
        [F(('estilo-colores','Pestaña Colores del estilo PDF.','En Colores, ajusta los colores del documento.')),
         F(('movil-editor','Pestaña Logo en el móvil con logotipo, posición y tamaño del logo.','En el móvil, la pestaña Logo muestra los mismos ajustes.'))]),
  '4':step(F(('estilo-papel','Pestaña Página y tipografía con tamaño de papel A4 y orientación Vertical.','Configura papel, orientación y márgenes en Página y tipografía.')),
        [F(('estilo-datos-visibles','Pestaña Datos visibles con las casillas de los datos del documento.','En Datos visibles, marca solo los datos que quieras imprimir.'))]),
  '5':step(F(('estilo-lineas','Pestaña Líneas con las columnas Descripción, Cantidad, Precio unitario e Importe y su ancho relativo.','En Líneas, ajusta campo, orden, alineación, tipo y ancho de cada columna.'))),
  '6':step(F(('estilo-textos','Pestaña Textos del estilo PDF con el agradecimiento y el pie escritos.','En Textos, prepara el texto final y el agradecimiento.'))),
  '7':step(F(('pdf-diseno','PDF de la factura F2026A4 con el diseño, logotipo y columnas configurados.','Comprueba el resultado en el PDF de una factura guardada.')),
        [F(('factura-imprimir','Botón Imprimir en la ficha de la factura F2026A4.','Abre una factura guardada y pulsa Imprimir.'))]),
 },
 D+'formatos-impresion':{
  '1':step(F(('formatos-lista','Pestaña Formatos de Plantillas PDF con el formato Factura Levante en la lista.','En Plantillas PDF → Formatos, pulsa Nuevo o abre un formato.'))),
  '2':step(F(('formato-datos','Ficha del formato Factura Levante con Nombre y Título FACTURA LEVANTE.','Escribe el Nombre y el Título que aparecerá en el PDF.'))),
  '4':step(F(('formato-visibilidad','Pestaña Datos visibles del formato con las casillas de los datos del documento.','Revisa qué bloques se imprimen en Datos visibles.')),
        [F(('formato-textos','Pestaña Textos del formato con el agradecimiento escrito.','Prepara el agradecimiento y la imagen de pie en Textos.')),
         F(('formato-lineas','Pestaña Líneas del formato con sus columnas y anchos relativos.','Ajusta las columnas del formato en Líneas.'))]),
  '5':step(F(('formato-avanzado','Ventana Avanzado al imprimir con Opción Imprimir y Formato Por defecto.','Para probarlo manualmente, abre Más → Avanzado y pulsa Aceptar.'))),
  '6':step(F(('formato-resultado','PDF de la factura con el título FACTURA LEVANTE del formato aplicado.','Comprueba que el PDF muestra el título y las columnas del formato.'))),
 },
 D+'pdf':{
  '1':step(F(('facturas-lista','Listado de facturas con la factura F2026A4 de Clínica Alameda.','En Ventas → Facturas, localiza la factura que necesitas.'))),
  '2':step(F(('factura-ficha','Líneas, impuestos y total de la factura F2026A4 guardada.','Abre la factura y revisa líneas, impuestos y total antes de imprimir.'))),
  '3':step(F(('factura-imprimir','Botón Imprimir en la ficha de la factura F2026A4.','Pulsa Imprimir para abrir el PDF.'))),
  '4':step(F(('factura-pdf','PDF de la factura F2026A4 con empresa, cliente, líneas e importes.','Compara el PDF con la ficha: número, cantidades, precios e importes.'))),
 },
 D+'pdf-adjuntos':{
  '1':step(F(('adjunto-archivos','Pestaña Archivos de la factura F2026A4 con el archivo condiciones-suministro.pdf asociado.','Abre el documento guardado y entra en Archivos.'))),
  '3':step(F(('factura-imprimir','Botón Imprimir en la ficha de la factura F2026A4.','Pulsa Imprimir para generar un PDF nuevo.'))),
  '4':step(F(('factura-pdf','PDF de la factura F2026A4 generado desde su ficha.','Revisa todas las páginas del PDF y confirma qué archivos aparecen antes de compartirlo.'))),
 },
 D+'pdf-proteger':{
  '1':step(F(('empresa-propia','Tarjeta del diseño Resumen En uso con el botón Configurar.','Si el diseño está En uso, pulsa Configurar.'))),
  '2':step(F(('proteger-control','Pestaña Avanzado del estilo PDF con el campo Contraseña del PDF, antes de escribir la clave.','Escribe la Contraseña del PDF y pulsa Guardar, sin que nadie la vea.'))),
  '3':step(F(('factura-imprimir','Botón Imprimir en la ficha de la factura F2026A4.','Abre una factura guardada y pulsa Imprimir.'))),
  '4':step(F(('proteger-peticion','Ventana del visor que pide la contraseña antes de mostrar el documento.','El PDF pide la contraseña antes de mostrar su contenido.'))),
  '5':step(F(('factura-pdf','Contenido de la factura F2026A4 tras introducir la contraseña correcta.','Comprueba que el contenido coincide con el documento guardado.'))),
 },
 'informes-tableros.exportar-informe-pdf':{
  '1':step(F(('informe-filtro','Listado de facturas con el filtro de búsqueda por número.','Selecciona los filtros del listado y comprueba las filas.'))),
  '3':step(F(('informe-menu','Menú Exportar o imprimir del listado con la opción Imprimir.','Abre Exportar o imprimir y elige Imprimir.'))),
  '4':step(F(('informe-resultado','PDF del listado de facturas filtrado por F2026A4.','Comprueba que el PDF reproduce las filas del listado filtrado.'))),
 },
 '-977001':{
  '1':step(F(('menu-plantillas','Menú de Ajustes abierto con la opción Plantillas PDF.','Abre Ajustes → Plantillas PDF.')),
        [F(('galeria-empresa','Galería de Plantillas PDF con la empresa seleccionada.','Si gestionas varias empresas, elige la que necesitas.')),
         F(('movil-menu','Menú Más del móvil con la opción Plantillas PDF.','En el móvil, entra desde Más → Plantillas PDF.'))]),
  '2':step(F(('empresa-heredada','Tarjeta del diseño Resumen con la marca Heredado y el botón Personalizar para esta empresa.','Heredado indica que la empresa utiliza el estilo general.')),
        [F(('empresa-propia','Tarjeta del diseño Resumen con la marca En uso y el botón Configurar.','En uso identifica un estilo propio de la empresa.'))]),
  '3':step(F(('empresa-heredada','Tarjeta del diseño Resumen con la marca Heredado y el botón Personalizar para esta empresa.','Pulsa Personalizar para esta empresa para crear su configuración propia.'))),
  '4':step(F(('estilo-logo','Editor del estilo PDF abierto en la pestaña Logo.','Ajusta el estilo en el editor y guarda.'))),
  '5':step(F(('empresa-propia','Tarjeta del diseño En uso en la galería de la empresa.','Vuelve a la galería y verifica el diseño activo.')),
        [F(('factura-pdf','PDF de la factura F2026A4 con el diseño elegido.','Abre una factura guardada y comprueba su PDF.'))]),
 },
}
embeds=[
 {'pageId':D+'disenar-plantilla-pdf','afterHeadingId':'texto-enriquecido','figures':[
   F(('texto-enriquecido-editor','Editor de Observaciones con el modo Markdown y el texto de las condiciones de entrega.','Formatea descripciones y observaciones desde el editor del documento.')),
   F(('texto-enriquecido-pdf','PDF del presupuesto PRE2026A4 con la descripción y las condiciones formateadas.','El PDF conserva el formato aplicado a la descripción y las observaciones.'))]},
 {'pageId':D+'plantillas-herencia','afterHeadingId':'formato','figures':[
   F(('formato-resultado','PDF de la factura con el título FACTURA LEVANTE de un formato de impresión.','Un formato de impresión prevalece sobre la base para los documentos de su ámbito.'))]},
 {'pageId':D+'plantillas-herencia','afterHeadingId':'empresa','figures':[
   F(('empresa-propia','Tarjeta del diseño En uso: la empresa tiene un estilo propio.','Si la empresa tiene estilo propio, esa es la base del documento.'))]},
 {'pageId':D+'plantillas-herencia','afterHeadingId':'global','figures':[
   F(('empresa-heredada','Tarjeta del diseño Heredado: la empresa usa el estilo general.','Si la empresa no tiene estilo propio, se usa el estilo general heredado.'))]},
 {'pageId':'-977000','afterHeadingId':'orientarse','figures':[
   F(('menu-plantillas','Menú de Ajustes con la opción Plantillas PDF.','Las plantillas PDF se configuran desde Ajustes.')),
   F(('galeria-empresa','Galería de diseños de Plantillas PDF con la empresa seleccionada.','Elige la empresa y revisa el diseño activo.'))]},
]
used=set()
def collect(o):
    if isinstance(o,dict):
        if 'path' in o: used.add(o['path'])
        for v in o.values(): collect(v)
    elif isinstance(o,list):
        for v in o: collect(v)
collect([guides,embeds])
files={k:files_all[k] for k in sorted(used)}
assert set(files)==used, (set(files)^used)
out={'schema':1,'module':'core-plantillas-pdf','prefix':'core-plantillas-pdf/','guides':guides,'embeds':embeds,'files':files}
(B/'web/captures-overlay.json').write_text(json.dumps(out,ensure_ascii=False,indent=1)+'\n')
(B/'web/overlays.json').write_text(json.dumps({'videos':{},'media':files,'captures':{},'menus':{},'registry':{}},ensure_ascii=False,indent=1)+'\n')
unused=[k for k in files_all if k not in used]
print('used files',len(files),'unused',unused)
print('guides',{k:sum(1+len(v.get('additional',[])) for v in g.values()) for k,g in guides.items()})
