from pathlib import Path
import json,re
B=Path(__file__).parent
def table(rows):
 return '<table><thead><tr><th>Campo o acción</th><th>Qué cambia y cómo usarlo</th></tr></thead><tbody>'+''.join('<tr><td><strong>'+a+'</strong></td><td>'+b+'</td></tr>' for a,b in rows)+'</tbody></table>'
visibility=[
('Mostrar código de cliente / Mostrar teléfonos / Mostrar email','Añaden los datos disponibles de la ficha del destinatario. No crean ni corrigen esos datos.'),
('Aplicar idioma de cliente','Utiliza el idioma configurado en la ficha del cliente, cuando está disponible. No traduce automáticamente las descripciones escritas en el documento.'),
('Mostrar número 2 / Mostrar nº proveedor','Añaden la referencia adicional del documento o el número de la factura del proveedor, si están informados.'),
('Mostrar fecha de pago / Mostrar agente','Muestran la fecha de pago disponible y el agente asociado. No registran pagos ni asignan agentes.'),
('Activar aviso banner boceto','Muestra el aviso de borrador en los documentos editables a los que corresponde. No cambia su estado.'),
('Mostrar documentos padre','Añade las referencias de documentos de origen cuando existen.'),
('Mostrar total de unidades','Añade el total de unidades de las líneas.'),
('Ocultar dirección de envío / Ocultar número de factura / Ocultar serie','Retiran esos datos del PDF. El documento guardado conserva su dirección y numeración.'),
('Ocultar observaciones','Retira del PDF las observaciones del documento, sin borrarlas de la ficha.'),
('Ocultar formas de pago / Ocultar recibos / Ocultar vencimientos','Retiran esos bloques de la salida. No cambian los recibos, los vencimientos ni la situación de cobro.'),
('Imprimir adjuntos','Permite incorporar los archivos asociados que tengan marcada su impresión. Consulta <a href="/help/programa/documentos-correo-archivos/pdf-adjuntos/">cómo añadir archivos al PDF</a>.'),
('Ocultar IVA','Omite el desglose de impuestos y presenta el neto como total de esa salida. No cambia los impuestos ni el total guardados en la factura. Al comparar esta salida, comprueba el neto en lugar del total con impuestos.')
]
lines=[
('Orden','Un número menor coloca la columna antes en la tabla. Comprueba el orden en la vista previa y en el PDF final.'),
('Campo','Elige entre Descripción, Nº línea, Referencia, Cantidad, Precio unitario, Precio unitario con IVA, Dto. %, Importe, IVA, Recargo de equivalencia, IRPF y Total con IVA. Mantén Descripción y evita columnas repetidas.'),
('Alineación','Izquierda, Centro o Derecha. Alinea los importes de forma que puedan compararse.'),
('Tipo','Texto, Número, Importe o Porcentaje. Cambia la presentación de la columna, no el cálculo guardado de la línea.'),
('Ancho relativo (%)','Reparte el espacio entre las columnas. El valor 0 deja que se calcule según el contenido; no admite valores negativos. Si hay solapamientos, reduce columnas o revisa papel y márgenes.')
]
texts=[
('Texto final / legal','Texto que se imprime al final del documento; hasta 2.000 caracteres. Se guarda como texto sin etiquetas HTML. Su contenido debe corresponder al documento que vas a compartir.'),
('Alineación texto final / Tamaño fuente texto final (pt)','Alinea a izquierda, centro, derecha o justificado. El tamaño se expresa en puntos, de 5 a 40.'),
('Imagen pie de página','Selecciona una imagen desde la Biblioteca. Ajusta Alineación imagen pie y Ancho imagen pie (px); el ancho se expresa en píxeles y no puede ser negativo.'),
('Título agradecimiento / Texto agradecimiento','Añaden el cierre de agradecimiento. Se guardan como texto sin etiquetas HTML.'),
('Pie de página','Texto de pie de las páginas. Revisa su alineación y tamaño en puntos, de 5 a 40. No lo confundas con el texto final del documento.')
]
design=[
('Plantillas','Galería de Clásico, Resumen, Cajas, Marco, Banda, Corporativo, Moderno y Prisma. Elegir otro diseño carga sus valores iniciales y sustituye los ajustes anteriores.'),
('Seleccionar archivo','Dentro de Logo, elige una imagen de la Biblioteca. El tamaño del logo está en píxeles y debe ser mayor que cero; su posición puede ser izquierda, centro o derecha.'),
('Colores','Primario, secundario, terciario y texto. Admiten colores hexadecimales, como #225588. El efecto de cada color depende del diseño elegido.'),
('Página y tipografía','Papel A4, A5, Letter o Legal; orientación Vertical u Horizontal. Los márgenes están en milímetros, entre 0 y 80. La fuente se elige de la lista disponible; el cuerpo y el título usan tamaños en puntos, de 5 a 40. Revisa los valores cargados por el diseño antes de guardarlos.'),
('Guardar','Cada pestaña conserva sus propios cambios. Espera la confirmación y genera un PDF nuevo: la vista previa usa datos de muestra y no sustituye la comprobación de la factura real.'),
('Avanzado','Configura la contraseña del PDF. Las fechas de creación y modificación son de consulta; no se usan para cambiar fechas del documento.')
]
path=B/'web/core-pages.json';pages=json.loads(path.read_text())
for p in pages:
 if p['id']=='documentos-correo-archivos.disenar-plantilla-pdf':
  p['content']=p['content'].replace('En el diseño activo, pulsa <strong>Configurar</strong>. Para elegir otro diseño,', 'En el diseño activo, pulsa <strong>Configurar</strong>. Si aparece <strong>Heredado</strong>, pulsa <strong>Personalizar para esta empresa</strong> para crear primero su configuración propia. Para elegir otro diseño,')
  ref='<h2 id="campos">Campos y acciones</h2>'+table(design)+'<h3 id="datos-visibles">Datos visibles</h3><p>Marca las opciones que necesitas. Los valores iniciales dependen del diseño; revisa qué casillas están activas antes de guardar. Solo aparecen las opciones disponibles en tu servicio.</p>'+table(visibility)+'<h3 id="columnas">Columnas de las líneas</h3>'+table(lines)+'<h3 id="textos-finales">Textos, agradecimiento y pie</h3>'+table(texts)
  p['content']=re.sub(r'<h2 id="campos">.*?(?=<h2 id="otras-situaciones">)',lambda _:ref,p['content'],flags=re.S)
 if p['id']=='documentos-correo-archivos.formatos-impresion':
  p['content']=p['content'].replace('la <strong>Empresa</strong> si aparece','la <strong>Empresa</strong> cuando aparezca: es obligatoria si gestionas varias empresas')
  p['content']=p['content'].replace('Si marcas la opción de documento sin IVA','Si marcas <strong>Ocultar IVA</strong>')
  p['content']=p['content'].replace('<h2 id="otras-situaciones">','<h3 id="visibilidad-del-formato">Visibilidad del formato</h3><p>El formato tiene sus propias opciones de visibilidad. <a href="/help/programa/documentos-correo-archivos/disenar-plantilla-pdf/#datos-visibles">Consulta el efecto de cada casilla</a>, especialmente <strong>Ocultar IVA</strong>, que presenta el neto en lugar del total con impuestos.</p><h3 id="columnas-del-formato">Columnas del formato</h3>'+table(lines)+'<h2 id="otras-situaciones">',1) if 'id="visibilidad-del-formato"' not in p['content'] else p['content']
 if p['id']=='documentos-correo-archivos.pdf' and 'id="salida-sin-iva"' not in p['content']:
  p['content']=p['content'].replace('<h2 id="otras-situaciones">','<h3 id="salida-sin-iva">Salida sin IVA</h3><p>Si el estilo o formato tiene <strong>Ocultar IVA</strong> activado, el PDF presenta el neto y omite el desglose de impuestos. Compara esa cifra con el neto de la ficha; el total y los impuestos guardados de la factura no cambian.</p><h2 id="otras-situaciones">',1)
path.write_text(json.dumps(pages,ensure_ascii=False,indent=2)+'\n')
print('Referencias ampliadas con efectos y unidades; pendientes de contraste funcional, sin aprobar cobertura.')
