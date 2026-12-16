<?php

/**
 * Synthetic FacturaScripts and PostgreSQL integration test for PDF Studio's core bridges.
 * Run after the standard setup in a disposable runtime:
 * BEPDF_SYNTHETIC_BRIDGE_TEST=1 BEPDF_BRIDGE_EXPECTED_DB=facturascripts php Plugins/BeplyPDFStudio/Tests/run-bridge-tools.php
 */
declare(strict_types=1);

if (getenv('BEPDF_SYNTHETIC_BRIDGE_TEST') !== '1') {
    throw new RuntimeException('Explicit isolated synthetic runtime required');
}
error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);
define('FS_FOLDER', dirname(__DIR__, 3));
chdir(FS_FOLDER);
require FS_FOLDER . '/vendor/autoload.php';
require FS_FOLDER . '/config.php';
if (!getenv('BEPDF_BRIDGE_EXPECTED_DB') || FS_DB_NAME !== getenv('BEPDF_BRIDGE_EXPECTED_DB')) {
    throw new RuntimeException('Exact synthetic database required');
}

use FacturaScripts\Core\Base\DataBase\DataBaseWhere;
use FacturaScripts\Core\Kernel;
use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Core\Lib\Export\PDFExport;
use FacturaScripts\Core\Plugins;
use FacturaScripts\Core\Request;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Controller\EditFacturaCliente;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\AttachedFileRelation;
use FacturaScripts\Dinamic\Model\BeplyPdfStyle;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\EstadoDocumento;
use FacturaScripts\Dinamic\Model\FormatoDocumento;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\Proveedor;
use FacturaScripts\Dinamic\Model\Role;
use FacturaScripts\Dinamic\Model\RoleAccess;
use FacturaScripts\Dinamic\Model\RoleUser;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\BeplyChatAI\Lib\ToolCatalog\ToolActor;
use FacturaScripts\Plugins\BeplyChatAI\Lib\ToolCatalog\ToolCatalog;
use FacturaScripts\Plugins\BeplyChatAI\Lib\ToolCatalog\ToolGateway;
use FacturaScripts\Plugins\BeplyChatAI\Scripts\PluginToolContract\MemoryReceiptStore;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfFormatStyleService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyToolProvider;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfMergeException;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfMergeService;

Kernel::init();
Plugins::init();

$checks = 0;

function check(bool $condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS $message\n";
}

function save(object $model): void
{
    check($model->save(), 'Save fixture ' . get_class($model));
}

function actor(string $nickname): object
{
    return new class($nickname) {
        public function __construct(private string $nickname)
        {
        }

        public function nick(): string
        {
            return $this->nickname;
        }
    };
}

function runTool(string $tool, array $args, string $nick, bool $reviewed = true): array
{
    return BeplyToolProvider::execute('beplypdfstudio.' . $tool, $args, actor($nick), [
        'allow_mutations' => $reviewed,
        'reviewed' => $reviewed,
    ]);
}

function data(string $tool, array $args, string $nick = 'admin'): array
{
    $result = runTool($tool, $args, $nick);
    check($result['success'] === true, "$tool succeeds for $nick " . ($result['error'] ?? ''));
    return $result['data'];
}

function denied(string $tool, array $args, string $reason, string $nick = 'admin', bool $reviewed = true): void
{
    $result = runTool($tool, $args, $nick, $reviewed);
    check($result['success'] === false && $result['mutations_committed'] === false
        && $result['error'] === 'beplypdf-tool-error-' . $reason,
        "$tool rejects $reason (" . ($result['error'] ?? 'successful') . ')');
}

function addUser(string $nick, array $pages, ?Almacen $warehouse = null): User
{
    $role = new Role();
    $role->codrole = $nick;
    $role->descripcion = $nick;
    save($role);
    foreach ($pages as $page => [$write, $own]) {
        $grant = new RoleAccess();
        $grant->codrole = $role->codrole;
        $grant->pagename = $page;
        $grant->allowupdate = $write;
        $grant->onlyownerdata = $own;
        save($grant);
    }
    $user = new User();
    $user->nick = $nick;
    $user->email = "$nick@example.test";
    $user->setPassword('Synthetic-' . bin2hex(random_bytes(6)));
    if ($warehouse !== null) {
        $user->codalmacen = $warehouse->codalmacen;
        $user->idempresa = $warehouse->idempresa;
    }
    save($user);
    $roleUser = new RoleUser();
    $roleUser->codrole = $role->codrole;
    $roleUser->nick = $nick;
    save($roleUser);
    return $user;
}

function attachFile(string $filename, string $contents, array $document): AttachedFileRelation
{
    check(file_put_contents(FS_FOLDER . '/MyFiles/' . $filename, $contents) !== false, "Write synthetic $filename");
    $file = new AttachedFile();
    $file->path = $filename;
    save($file);

    $relation = new AttachedFileRelation();
    $relation->idfile = $file->idfile;
    $relation->model = $document['document_type'];
    $relation->modelid = $document['document_id'];
    $relation->modelcode = (string) $document['document_id'];
    $relation->nick = 'admin';
    save($relation);
    return $relation;
}

function extractedPdfText(array $document): string
{
    $result = runTool('generate_document_pdf', $document, 'admin');
    $file = new AttachedFile();
    check($result['success'] === true && $file->loadFromCode($result['generated_file']['idfile']), 'Generated real PDF');
    $proc = proc_open(
        ['gs', '-q', '-dSAFER', '-dNOPAUSE', '-dBATCH', '-sDEVICE=txtwrite', '-sOutputFile=-', $file->getFullPath()],
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
        $pipes
    );
    check(is_resource($proc), 'Open PDF text extractor');
    $text = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    check(proc_close($proc) === 0 && $text !== false, 'Extract real PDF text');
    return preg_replace('/\s+/', '', $text);
}

function staleReview(ToolGateway $gateway, ToolActor $actor, string $tool, array $arguments, callable $editInNativeModel): void
{
    $request = ['tool' => 'beplypdfstudio.' . $tool, 'tool_version' => '1.0.0', 'arguments' => $arguments];
    $response = $gateway->execute($actor, json_encode($request, JSON_THROW_ON_ERROR));
    check($response['status'] === 200 && isset($response['body']['review_token'])
        && $response['body']['mutations_committed'] === false, "$tool prepares a review without writing");
    $editInNativeModel();
    $response = $gateway->execute($actor, json_encode($request + ['review_token' => $response['body']['review_token']], JSON_THROW_ON_ERROR));
    check($response['status'] === 409 && $response['body']['error'] === 'review-state-changed'
        && $response['body']['mutations_committed'] === false, "$tool rejects stale review with 409");
}

check(!Tools::settings('default', 'telemetryinstall') && !Tools::settings('default', 'telemetrykey'), 'Synthetic runtime');
$product = new Producto();
$product->referencia = 'BRIDGE-SYNTHETIC';
$product->descripcion = 'Original';
save($product);
$productKey = ['product_id' => (int) $product->id()];
$rich = "**PDFBRIDGESTUDIO**\n- Texto de prueba";
$productChange = $productKey + ['text' => $rich];

$base = ['AdminBeplyPdf' => [true, false]];
addUser('pdfbridge-editor', $base + ['EditProducto' => [true, false], 'EditFacturaCliente' => [true, true]]);
addUser('pdfbridge-reader', ['AdminBeplyPdf' => [false, false], 'EditProducto' => [false, false], 'EditFacturaCliente' => [false, false]]);
addUser('pdfbridge-nocore', $base);
addUser('pdfbridge-nostudio', ['EditProducto' => [true, false], 'EditFacturaCliente' => [true, false]]);

check(data('get_product_pdf_description', $productKey, 'pdfbridge-reader')['description'] === 'Original', 'Read product description');
denied('update_product_pdf_description', $productChange, 'review-required', 'pdfbridge-editor', false);
denied('update_product_pdf_description', $productChange, 'bridge-forbidden', 'pdfbridge-reader');
denied('get_product_pdf_description', $productKey, 'bridge-forbidden', 'pdfbridge-nocore');
denied('get_product_pdf_description', $productKey, 'bridge-forbidden', 'pdfbridge-nostudio');
denied('get_product_pdf_description', ['product_id' => 999999], 'product-not-found');
denied('update_product_pdf_description', $productKey + ['text' => '  '], 'invalid-config');
$fpBefore = BeplyToolProvider::reviewFingerprint('beplypdfstudio.update_product_pdf_description', $productChange, actor('pdfbridge-editor'));
check(data('update_product_pdf_description', $productChange, 'pdfbridge-editor')['description'] === $rich, 'Write rich product description');
check($product->reload() && $product->descripcion === $rich && $product->referencia === 'BRIDGE-SYNTHETIC', 'Native product row has only the description change');
check($fpBefore !== BeplyToolProvider::reviewFingerprint('beplypdfstudio.update_product_pdf_description', $productChange, actor('pdfbridge-editor')), 'Product fingerprint changes');

$customer = new Cliente();
$customer->nombre = 'Cliente Sintético Puentes';
$customer->cifnif = '';
save($customer);
$supplier = new Proveedor();
$supplier->nombre = 'Proveedor Sintético Puentes';
$supplier->cifnif = '';
save($supplier);

$documents = [];
foreach (BeplyToolProvider::DOCUMENT_TYPES as $type) {
    $class = 'FacturaScripts\\Dinamic\\Model\\' . $type;
    $model = new $class();
    check($model->setSubject(str_ends_with($type, 'Cliente') ? $customer : $supplier), "Use native subject $type");
    $model->nick = 'pdfbridge-editor';
    $model->observaciones = 'Initial';
    save($model);
    $key = ['document_type' => $type, 'document_id' => (int) $model->id()];
    check(data('get_document_pdf_observations', $key)['observations'] === 'Initial', "Read observations $type");
    check(data('update_document_pdf_observations', $key + ['text' => $rich])['observations'] === $rich, "Write observations $type");
    check($model->reload() && $model->observaciones === $rich, "Persist rich observations $type");
    $documents[$type] = [$model, $key];
}
[$invoice, $document] = $documents['FacturaCliente'];
$change = $document + ['text' => 'Observaciones de la revisión'];
denied('update_document_pdf_observations', $change, 'review-required', 'pdfbridge-editor', false);
denied('update_document_pdf_observations', $change, 'bridge-forbidden', 'pdfbridge-reader');
denied('get_document_pdf_observations', $document, 'bridge-forbidden', 'pdfbridge-nocore');
denied('get_document_pdf_observations', $document, 'bridge-forbidden', 'pdfbridge-nostudio');
denied('get_document_pdf_observations', ['document_type' => 'FacturaCliente', 'document_id' => 999999], 'document-not-found');
denied('get_document_pdf_observations', ['document_type' => 'Empresa', 'document_id' => 1], 'document-type');
check(data('get_document_pdf_observations', $document, 'pdfbridge-editor')['observations'] === $rich, 'Only-owner actor reads own invoice');
check(data('update_document_pdf_observations', $change, 'pdfbridge-editor')['observations'] === $change['text'], 'Only-owner actor edits own invoice');

$line = $invoice->getNewLine();
$line->descripcion = 'Original line';
$line->cantidad = 3;
$line->pvpunitario = 10;
$lines = [$line];
check(Calculator::calculate($invoice, $lines, true), 'Calculate synthetic invoice');
$lineID = (int) $invoice->getLines()[0]->id();
$lineChange = $document + ['line_id' => $lineID, 'text' => $rich];
check(data('list_sales_pdf_line_descriptions', $document)['lines'][0]['line_id'] === $lineID, 'List sales line ids');
check(data('list_sales_pdf_line_descriptions', $document + ['offset' => 1])['lines'] === [], 'Sales lines paginated');
denied('list_sales_pdf_line_descriptions', $documents['FacturaProveedor'][1], 'document-type');
denied('update_sales_pdf_line_description', $lineChange, 'review-required', 'pdfbridge-editor', false);
denied('update_sales_pdf_line_description', $lineChange, 'bridge-forbidden', 'pdfbridge-reader');
denied('update_sales_pdf_line_description', $document + ['line_id' => 999999, 'text' => $rich], 'line-not-found');
check(data('update_sales_pdf_line_description', $lineChange, 'pdfbridge-editor')['line']['description'] === $rich, 'Write sales line description');
check($invoice->getLines()[0]->descripcion === $rich && (float) $invoice->getLines()[0]->cantidad === 3.0, 'Persist description without changing line quantities');

$otherCompany = new Empresa();
$otherCompany->nombre = 'Empresa extranjera sintética';
$otherCompany->nombrecorto = 'Extranjera';
$otherCompany->cifnif = '';
save($otherCompany);
$otherWarehouse = new Almacen();
$otherWarehouse->codalmacen = 'BRID';
$otherWarehouse->nombre = 'Almacén sintético';
$otherWarehouse->idempresa = $otherCompany->idempresa;
save($otherWarehouse);
$foreign = addUser('pdfbridge-foreign', $base + ['EditFacturaCliente' => [true, false]], $otherWarehouse);
check((int) $foreign->idempresa !== (int) $invoice->idempresa, 'Second-company user');
denied('get_document_pdf_observations', $document, 'document-not-found', $foreign->nick);
denied('update_sales_pdf_line_description', $lineChange, 'document-not-found', $foreign->nick);

$other = new \FacturaScripts\Dinamic\Model\FacturaCliente();
check($other->setSubject($customer), 'Second invoice same company');
$other->nick = 'admin';
save($other);
$otherKey = ['document_type' => 'FacturaCliente', 'document_id' => (int) $other->id()];
denied('get_document_pdf_observations', $otherKey, 'document-not-found', 'pdfbridge-editor');
denied('update_sales_pdf_line_description', $otherKey + ['line_id' => $lineID, 'text' => $rich], 'line-not-found');

$pdf = new PDFExport();
$pdf->newDoc('PDF Studio synthetic attachment', 0, 'es_ES');
$pdf->addTablePage(['marker' => 'BRIDGEATTACHUNIQUE'], [['marker' => 'BRIDGEATTACHUNIQUE']]);
$bytes = (string) $pdf->getDoc();
check(str_starts_with($bytes, '%PDF'), 'Create actual attachment PDF');
$mergeService = new BeplyPdfMergeService();
check(BeplyPdfMergeService::isValidPdfBytes($mergeService->merge([$bytes, $bytes])), 'Merge complete PDFs with real Ghostscript');
$mergeError = '';
try {
    $mergeService->merge([$bytes, "%PDF-1.4\n%corrupt\n%%EOF\n"]);
} catch (BeplyPdfMergeException $e) {
    $mergeError = $e->getMessage();
}
check($mergeError === 'beplypdf-merge-unreadable-part:1', 'Reject a part that real Ghostscript drops with exit code 0');
$relation = attachFile('bridge-attachment.pdf', $bytes, $document);
$otherRelation = attachFile('bridge-other.pdf', $bytes, $otherKey);
$nonPdf = attachFile('bridge-non-pdf.txt', 'Synthetic text file', $document);
$attachment = $document + ['relation_id' => (int) $relation->id()];
check(data('list_document_print_attachments', $document + ['limit' => 1], 'pdfbridge-editor')['total'] === 2, 'List only this document and paginate attachments');
denied('list_document_print_attachments', $document, 'document-not-found', $foreign->nick);
denied('set_document_attachment_print', $attachment + ['print' => true], 'review-required', 'pdfbridge-editor', false);
denied('set_document_attachment_print', $attachment + ['print' => true], 'bridge-forbidden', 'pdfbridge-reader');
denied('set_document_attachment_print', $attachment + ['print' => true], 'document-not-found', $foreign->nick);
denied('set_document_attachment_print', $document + ['relation_id' => (int) $otherRelation->id(), 'print' => true], 'attachment-not-found');
denied('set_document_attachment_print', $document + ['relation_id' => (int) $nonPdf->id(), 'print' => true], 'attachment-not-printable');
denied('set_document_attachment_print', $attachment + ['print' => 'true'], 'invalid-config');

$controller = new EditFacturaCliente('EditFacturaCliente');
$coreRequest = new Request(['request' => ['beply_pdf_print' => '1']]);
check($controller->pipeFalse('addFileAction', $relation, $coreRequest) && (bool) $relation->beply_pdf_print, 'Native UI add hook sets the printable flag');
check($controller->pipeFalse('editFileAction', $relation, new Request()) && !(bool) $relation->beply_pdf_print, 'Native UI edit hook clears the flag');
check($controller->pipeFalse('editFileAction', $nonPdf, $coreRequest) && !(bool) $nonPdf->beply_pdf_print, 'Native UI uses same MIME rule');

$baseText = extractedPdfText($document);
check(!str_contains($baseText, 'BRIDGEATTACHUNIQUE'), 'Unchecked attachment absent from printed PDF');
$print = data('set_document_attachment_print', $attachment + ['print' => true], 'pdfbridge-editor')['attachment'];
check($print['print'] && $print['printable'] && $relation->reload() && (bool) $relation->beply_pdf_print, 'Native relation flag set in database');
check(str_contains(extractedPdfText($document), 'BRIDGEATTACHUNIQUE'), 'Checked attachment included in printed PDF');
check(data('set_document_attachment_print', $attachment + ['print' => false], 'pdfbridge-editor')['attachment']['print'] === false, 'Clear flag via tool');
check($relation->reload() && !(bool) $relation->beply_pdf_print, 'Cleared flag in database');
check(!str_contains(extractedPdfText($document), 'BRIDGEATTACHUNIQUE'), 'Clearing the flag removes the annex from printed PDF');

// Optional local pass through the same ChatAI gateway used by the published contract kit.
$chatRoot = getenv('BEPDF_TEST_CHATAI_ROOT');
if ($chatRoot) {
    foreach (['ToolActor', 'ToolReceiptStore', 'ToolSchemaValidator', 'ToolCatalog', 'ToolGateway'] as $class) {
        require_once $chatRoot . '/Lib/ToolCatalog/' . $class . '.php';
    }
    require_once $chatRoot . '/scripts/plugin-tool-contract/MemoryReceiptStore.php';
    $version = parse_ini_file(dirname(__DIR__) . '/facturascripts.ini')['version'];
    $catalog = new ToolCatalog(
        static fn(): array => ['BeplyPDFStudio' => $version],
        static fn(string $plugin, string $class): ?string => $plugin === 'BeplyPDFStudio'
            ? dirname(__DIR__) . '/Lib/' . $class . '.php' : null,
        static fn(): bool => false,
        static function (): void {}
    );
    $gateway = new ToolGateway($catalog, new MemoryReceiptStore(), str_repeat('t', 64));
    $admin = new User();
    check($admin->loadFromCode('admin'), 'Load the gateway admin');
    $gatewayActor = new ToolActor('admin', true, static fn(string $page): bool => $admin->can($page));
    staleReview($gateway, $gatewayActor, 'update_product_pdf_description', $productChange, static function () use ($product): void {
        $product->descripcion = 'Producto cambiado en la ficha';
        save($product);
    });
    staleReview($gateway, $gatewayActor, 'update_document_pdf_observations', $change, static function () use ($invoice): void {
        check($invoice->reload(), 'Reload invoice before resaving observations');
        $invoice->observaciones = 'Observaciones cambiadas en la ficha';
        save($invoice);
    });
    staleReview($gateway, $gatewayActor, 'update_sales_pdf_line_description', $lineChange, static function () use ($invoice): void {
        $line = $invoice->getLines()[0];
        $line->descripcion = 'Línea cambiada en la ficha';
        save($line);
    });
    staleReview($gateway, $gatewayActor, 'set_document_attachment_print', $attachment + ['print' => true], static function () use ($relation, $controller, $coreRequest): void {
        check($controller->pipeFalse('editFileAction', $relation, $coreRequest), 'Edit attachment using native UI hook');
        save($relation);
    });
}

$lock = new EstadoDocumento();
$lock->tipodoc = 'FacturaCliente';
$lock->nombre = 'Cerrada sin edición';
$lock->editable = false;
save($lock);
check($invoice->reload(), 'Reload invoice before changing status');
$invoice->idestado = $lock->idestado;
save($invoice);
check($invoice->reload() && !$invoice->editable, 'Facturas in closed state are non-editable');
denied('update_document_pdf_observations', $change, 'document-locked', 'pdfbridge-editor');
denied('update_sales_pdf_line_description', $lineChange, 'document-locked', 'pdfbridge-editor');

$global = BeplyPdfStyle::all([new DataBaseWhere('idformato', null, 'IS')], ['id' => 'ASC'], 0, 1)[0];
$format = new FormatoDocumento();
$format->tipodoc = 'FacturaCliente';
$format->idempresa = $invoice->idempresa;
$format->nombre = 'Formato sintético puente';
save($format);
$option = ['visible_data' => ['show_certification_settlement' => true]];
$styleArgs = ['template_id' => (int) $global->id] + $option;
$formatArgs = ['format_id' => (int) $format->id] + $option;
if (Plugins::isEnabled('BeplyObras')) {
    $template = data('update_template', $styleArgs)['template'];
    check($template['visible_data']['show_certification_settlement'] && $global->reload() && (bool) $global->show_certification_settlement, 'Certification selector persists on the company template');
    data('update_print_format_design', $formatArgs);
    $formatStyle = (new BeplyPdfFormatStyleService())->styleForFormat($format);
    check($formatStyle !== null && (bool) $formatStyle->show_certification_settlement, 'Certification selector persists on the print format');
} else {
    denied('update_template', $styleArgs, 'obras-required');
    denied('update_print_format_design', $formatArgs, 'obras-required');
    check((new BeplyPdfFormatStyleService())->styleForFormat($format) === null, 'Rejecting the disabled selector creates no format style');
}

echo "BRIDGE_RUNTIME checks=$checks failures=0\n";
