<?php
/**
 * Prepara datos sintéticos y escribe los argumentos para ejecutar el kit de BeplyChatAI contra una
 * base de pruebas desechable (nunca contra un servicio real):
 *
 *   php Plugins/BeplyPDFStudio/Tests/seed-tool-args.php /tmp/tool-args.json
 *   php <BeplyChatAI>/scripts/plugin-tool-contract.php Plugins/BeplyPDFStudio \
 *       --args=/tmp/tool-args.json --fs-root=$PWD
 *
 * Crea los administradores con los que el kit construye su actor (kit-usuario, kit-mcp), tres
 * empresas más (para aplicar, duplicar y borrar plantillas de empresa), dos formatos de impresión
 * y un producto, una factura con una línea y un PDF adjunto. Las tools de documentos del chat no reciben argumentos: el kit solo
 * comprueba su puerta (403/422/409).
 */
if (!defined('FS_FOLDER')) {
    define('FS_FOLDER', dirname(__DIR__, 3));
}
error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);
chdir(FS_FOLDER);
require_once FS_FOLDER . '/vendor/autoload.php';
require_once FS_FOLDER . '/config.php';
\FacturaScripts\Core\Kernel::init();
\FacturaScripts\Core\Plugins::init();

use FacturaScripts\Core\Base\DataBase\DataBaseWhere;
use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Core\Lib\Export\PDFExport;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\AttachedFileRelation;
use FacturaScripts\Dinamic\Model\BeplyPdfStyle;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\FormatoDocumento;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\User;

$fail = static function (string $what): void {
    fwrite(STDERR, "No se pudo crear: {$what}\n");
    exit(1);
};

foreach (['kit-usuario', 'kit-mcp'] as $nick) {
    $user = new User();
    if (!$user->load($nick)) {
        $user->nick = $nick;
        $user->email = $nick . '@example.com';
        $user->setPassword('Kit-' . bin2hex(random_bytes(6)));
        $user->admin = true;
        $user->save() || $fail($nick);
    }
}

$suffix = (string) random_int(1000, 9999);
$companies = [];
foreach (['plantilla', 'diseno', 'copia'] as $label) {
    $company = new Empresa();
    $company->nombre = 'Kit ' . $label . ' ' . $suffix;
    $company->nombrecorto = 'Kit' . $label . $suffix;
    $company->cifnif = 'B' . random_int(10000000, 99999999);
    $company->save() || $fail('empresa ' . $label);
    $companies[$label] = (int) $company->idempresa;
}

$global = BeplyPdfStyle::all([new DataBaseWhere('idformato', null, 'IS'), new DataBaseWhere('idempresa', null, 'IS')], ['id' => 'ASC'], 0, 1)[0] ?? null;
$global !== null || $fail('plantilla global (¿plugin sin instalar?)');
$own = new BeplyPdfStyle();
$own->setConfig($global->buildConfig());
$own->nombre = 'Kit plantilla ' . $suffix;
$own->idempresa = $companies['plantilla'];
$own->save() || $fail('plantilla de empresa');

$formats = [];
foreach (['editar', 'borrar'] as $label) {
    $format = new FormatoDocumento();
    $format->nombre = 'Kit ' . $label . ' ' . $suffix;
    $format->titulo = 'KIT';
    $format->tipodoc = 'FacturaCliente';
    $format->autoaplicar = false;
    $format->save() || $fail('formato ' . $label);
    $formats[$label] = (int) $format->id;
}

$customer = new Cliente();
$customer->nombre = 'Cliente kit ' . $suffix;
$customer->cifnif = '';
$customer->save() || $fail('cliente');
$invoice = new FacturaCliente();
$invoice->setSubject($customer);
$invoice->save() || $fail('factura');
$line = $invoice->getNewLine();
$line->descripcion = 'Línea kit';
$line->cantidad = 1;
$line->pvpunitario = 10;
$lines = [$line];
Calculator::calculate($invoice, $lines, true) || $fail('líneas');

$product = new Producto();
$product->referencia = 'KIT-BRIDGE-' . $suffix;
$product->descripcion = 'Ejemplo de descripción';
$product->save() || $fail('producto');

$export = new PDFExport();
$export->newDoc('Kit PDF adjunto', 0, 'es_ES');
$export->addTablePage(['a' => 'Adjunto para el kit'], [['a' => 'Datos sintéticos']]);
$file = new AttachedFile();
$file->path = 'kit-bridge-' . $suffix . '.pdf';
file_put_contents(FS_FOLDER . '/MyFiles/' . $file->path, $export->getDoc()) || $fail('archivo PDF');
$file->save() || $fail('adjunto PDF');
$relation = new AttachedFileRelation();
$relation->idfile = $file->idfile;
$relation->model = 'FacturaCliente';
$relation->modelid = (int) $invoice->id();
$relation->modelcode = (string) $invoice->id();
$relation->nick = 'kit-usuario';
$relation->save() || $fail('relación con factura');

$document = ['document_type' => 'FacturaCliente', 'document_id' => (int) $invoice->id()];
$productId = ['product_id' => (int) $product->id()];
$args = [
    'beplypdfstudio.list_designs' => [],
    'beplypdfstudio.list_templates' => ['scope' => 'all', 'limit' => 10],
    'beplypdfstudio.get_template' => ['template_id' => (int) $global->id],
    'beplypdfstudio.apply_design' => ['design' => 'prisma', 'company_id' => $companies['diseno']],
    'beplypdfstudio.duplicate_template' => ['template_id' => (int) $global->id, 'target_company_id' => $companies['copia']],
    'beplypdfstudio.update_template' => ['template_id' => (int) $global->id, 'color_primary' => '#224466', 'visible_data' => ['show_agent' => true]],
    'beplypdfstudio.set_template_columns' => ['template_id' => (int) $global->id, 'columns' => [['field' => 'descripcion'], ['field' => 'cantidad'], ['field' => 'pvptotal', 'type' => 'money']]],
    'beplypdfstudio.delete_template' => ['template_id' => (int) $own->id],
    'beplypdfstudio.list_print_formats' => ['document_type' => 'FacturaCliente'],
    'beplypdfstudio.get_print_format' => ['format_id' => $formats['editar']],
    'beplypdfstudio.create_print_format' => ['name' => 'Kit nuevo ' . $suffix, 'document_type' => 'PresupuestoCliente', 'auto_apply' => false],
    'beplypdfstudio.update_print_format' => ['format_id' => $formats['editar'], 'title' => 'KIT EDITADO'],
    'beplypdfstudio.update_print_format_design' => ['format_id' => $formats['editar'], 'thanks_title' => 'Gracias'],
    'beplypdfstudio.delete_print_format' => ['format_id' => $formats['borrar']],
    'beplypdfstudio.get_applicable_format' => ['document_type' => 'FacturaCliente'],
    'beplypdfstudio.preview_template' => ['template_id' => (int) $global->id],
    'beplypdfstudio.generate_document_pdf' => ['document_type' => 'FacturaCliente', 'code' => (string) $invoice->codigo],
    'beplypdfstudio.get_product_pdf_description' => $productId,
    'beplypdfstudio.update_product_pdf_description' => $productId + ['text' => '**Producto del kit**'],
    'beplypdfstudio.get_document_pdf_observations' => $document,
    'beplypdfstudio.update_document_pdf_observations' => $document + ['text' => '**Observaciones del kit**'],
    'beplypdfstudio.list_sales_pdf_line_descriptions' => $document,
    'beplypdfstudio.update_sales_pdf_line_description' => $document + ['line_id' => (int) $invoice->getLines()[0]->id(), 'text' => '**Línea del kit**'],
    'beplypdfstudio.list_document_print_attachments' => $document,
    'beplypdfstudio.set_document_attachment_print' => $document + ['relation_id' => (int) $relation->id(), 'print' => true],
];
$target = $argv[1] ?? sys_get_temp_dir() . '/beplypdfstudio-tool-args.json';
file_put_contents($target, json_encode($args, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
echo $target, "\n";
