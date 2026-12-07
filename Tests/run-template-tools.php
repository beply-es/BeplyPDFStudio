<?php
/**
 * Tools IA de plantillas y formatos con FacturaScripts y PostgreSQL reales.
 *
 * Ejecuta cada tool como la puerta de BeplyChatAI tras la confirmación humana (o sin ella, para
 * comprobar el rechazo): permisos por página y nivel, usuario restringido, usuario sin roles,
 * registros inexistentes, varias empresas, formatos internos bloqueados, huella de revisión, regla
 * de exportación del documento («solo sus datos» incluida) y PDF real guardado como archivo.
 * Deja la base como estaba (plantilla global restaurada, datos sintéticos borrados).
 *
 *   BEPDF_SYNTHETIC_TOOLS_TEST=1 php Plugins/BeplyPDFStudio/Tests/run-template-tools.php
 */
if (getenv('BEPDF_SYNTHETIC_TOOLS_TEST') !== '1') {
    fwrite(STDERR, "Explicit isolated synthetic runtime required (BEPDF_SYNTHETIC_TOOLS_TEST=1)\n");
    exit(2);
}
error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);
define('FS_FOLDER', dirname(__DIR__, 3));
chdir(FS_FOLDER);
require FS_FOLDER . '/vendor/autoload.php';
require FS_FOLDER . '/config.php';
\FacturaScripts\Core\Kernel::init();
\FacturaScripts\Core\Plugins::init();

use FacturaScripts\Core\Base\DataBase\DataBaseWhere;
use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\BeplyPdfChatDocument;
use FacturaScripts\Dinamic\Model\BeplyPdfChatDocumentVersion;
use FacturaScripts\Dinamic\Model\BeplyPdfInternalFormat;
use FacturaScripts\Dinamic\Model\BeplyPdfStyle;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\FormatoDocumento;
use FacturaScripts\Dinamic\Model\Role;
use FacturaScripts\Dinamic\Model\RoleAccess;
use FacturaScripts\Dinamic\Model\RoleUser;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfTemplateToolService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyToolProvider;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\ModelDocumentStore;

$checks = 0;
function check($condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) {
        throw new RuntimeException('FAIL ' . $message);
    }
    echo 'PASS ' . $message . "\n";
}

function actor(string $nick): object
{
    return new class($nick) {
        public function __construct(private string $nick)
        {
        }

        public function nick(): string
        {
            return $this->nick;
        }
    };
}

/** Ejecuta la tool con el contexto que da la puerta de ChatAI a su modo. */
function tool(string $name, array $args, string $nick = 'admin', ?array $context = null): array
{
    $mode = null;
    foreach (BeplyToolProvider::tools() as $definition) {
        if ($definition['name'] === $name) {
            $mode = $definition['policy']['executionMode'];
        }
    }
    check($mode !== null, 'tool publicada ' . $name);
    $context ??= match ($mode) {
        'read_only' => ['allow_mutations' => false, 'reviewed' => false],
        'autonomous' => ['allow_mutations' => true, 'reviewed' => false, 'idempotency_key' => bin2hex(random_bytes(6))],
        default => ['allow_mutations' => true, 'reviewed' => true],
    };
    $result = BeplyToolProvider::execute($name, $args, actor($nick), $context);
    $encoded = json_encode($result);
    check(is_array($result) && $encoded !== false, $name . ' devuelve JSON');
    if ($mode === 'read_only') {
        check(($result['mutations_committed'] ?? null) === false, $name . ' no declara mutaciones');
        check(strlen($encoded) <= 8000 || $name === 'beplypdfstudio.get_print_format', $name . ' cabe en 8000 caracteres (' . strlen($encoded) . ')');
    }
    return $result;
}

function okData(array $result, string $message): array
{
    check(($result['success'] ?? false) === true, $message . (isset($result['error']) ? ' [' . $result['error'] . ']' : ''));
    return $result['data'];
}

function error(array $result, string $error, string $message): void
{
    check(($result['success'] ?? null) === false && ($result['error'] ?? '') === $error
        && ($result['mutations_committed'] ?? null) === false, $message . ' → ' . ($result['error'] ?? 'success'));
}

function makeRole(string $code, array $pages): Role
{
    $role = new Role();
    $role->codrole = $code;
    $role->descripcion = $code;
    check($role->save(), 'rol ' . $code);
    foreach ($pages as $page => $perms) {
        $access = new RoleAccess();
        $access->codrole = $code;
        $access->pagename = $page;
        $access->allowupdate = in_array('update', $perms, true);
        $access->allowdelete = in_array('delete', $perms, true);
        $access->allowexport = in_array('export', $perms, true);
        $access->onlyownerdata = in_array('owner', $perms, true);
        check($access->save(), 'acceso ' . $code . ' ' . $page);
    }
    return $role;
}

function makeUser(string $nick, ?string $role): User
{
    $user = new User();
    $user->nick = $nick;
    $user->email = $nick . '@example.com';
    $user->setPassword('Bepdf-' . bin2hex(random_bytes(6)));
    $user->admin = false;
    check($user->save(), 'usuario ' . $nick);
    if ($role !== null) {
        $link = new RoleUser();
        $link->codrole = $role;
        $link->nick = $nick;
        check($link->save(), 'rol de ' . $nick);
    }
    return $user;
}

function isPdfFile(array $result): bool
{
    $file = $result['generated_file'] ?? null;
    if (!is_array($file) || ($result['generated_files'][0] ?? null) !== $file) {
        return false;
    }
    $attached = new AttachedFile();
    return $attached->loadFromCode($file['idfile']) && $attached->isPdf()
        && str_starts_with((string) file_get_contents($attached->getFullPath()), '%PDF')
        && $file['mimetype'] === 'application/pdf' && str_ends_with($file['filename'], '.pdf');
}

$global = null;
foreach (BeplyPdfStyle::all([new DataBaseWhere('idformato', null, 'IS')], ['id' => 'ASC'], 0, 0) as $style) {
    if ($style->idempresa === null) {
        $global = $style;
        break;
    }
}
if ($global === null) {
    fwrite(STDERR, "The runtime has no global template\n");
    exit(2);
}
$preimage = $global->toArray();
$preColumns = $global->buildConfig();
$suffix = substr(bin2hex(random_bytes(3)), 0, 5);
$cleanup = ['files' => [], 'formats' => [], 'users' => [], 'roles' => [], 'companies' => [], 'invoices' => [], 'customers' => [], 'rules' => [], 'chat_docs' => []];
$exit = 0;

try {
    check(Empresa::count() === 1, 'una sola empresa al empezar');
    $company = Empresa::all([], ['idempresa' => 'ASC'], 0, 1)[0];

    // ------------------------------------------------------------------ usuarios y roles
    $pages = ['AdminBeplyPdf' => [], 'EditBeplyPdfStyle' => [], 'EditBeplyPdfFormat' => [], 'EditFacturaCliente' => []];
    $cleanup['roles'][] = makeRole('bepdfro' . $suffix, $pages)->codrole;
    $cleanup['users'][] = makeUser('bepdf-ro-' . $suffix, 'bepdfro' . $suffix)->nick;
    $cleanup['roles'][] = makeRole('bepdfow' . $suffix, ['EditFacturaCliente' => ['export', 'owner']])->codrole;
    $cleanup['users'][] = makeUser('bepdf-own-' . $suffix, 'bepdfow' . $suffix)->nick;
    $cleanup['users'][] = makeUser('bepdf-none-' . $suffix, null)->nick;
    $ro = 'bepdf-ro-' . $suffix;
    $owner = 'bepdf-own-' . $suffix;
    $none = 'bepdf-none-' . $suffix;

    // ------------------------------------------------------------------ lecturas
    $designs = okData(tool('beplypdfstudio.list_designs', []), 'list_designs');
    check(array_column($designs['designs'], 'design') === BeplyToolProvider::DESIGNS, 'los diseños de la galería');
    check($designs['multi_company'] === false, 'una empresa');

    $list = okData(tool('beplypdfstudio.list_templates', []), 'list_templates');
    check(in_array((int) $global->id, array_column($list['templates'], 'template_id'), true), 'la plantilla global aparece');
    $globalRow = array_values(array_filter($list['templates'], static fn($t) => $t['template_id'] === (int) $global->id))[0];
    check($globalRow['scope'] === 'global' && $globalRow['company_id'] === null, 'ámbito global');
    $filtered = okData(tool('beplypdfstudio.list_templates', ['text' => 'zzzz-nada-' . $suffix]), 'list_templates con texto');
    check($filtered['total'] === 0 && $filtered['templates'] === [], 'búsqueda sin resultados');
    okData(tool('beplypdfstudio.list_templates', [], $ro), 'usuario restringido lista plantillas');
    error(tool('beplypdfstudio.list_templates', [], $none), 'beplypdf-tool-error-forbidden', 'usuario sin roles');

    $detail = okData(tool('beplypdfstudio.get_template', ['template_id' => (int) $global->id]), 'get_template')['template'];
    check(isset($detail['visible_data']['show_agent'], $detail['columns'][0]['field'], $detail['color_primary']), 'detalle completo');
    check(!array_key_exists('pdf_password', $detail) && is_bool($detail['has_pdf_password']), 'la contraseña del PDF no sale');
    error(tool('beplypdfstudio.get_template', ['template_id' => 999999]), 'beplypdf-tool-error-template-not-found', 'plantilla inexistente');

    // ------------------------------------------------------------------ revisión y permisos de escritura
    $update = ['template_id' => (int) $global->id, 'color_primary' => '#123456', 'margin_top' => 25,
        'footer_text' => 'Texto legal de prueba', 'visible_data' => ['show_agent' => true, 'hide_notes' => true]];
    error(tool('beplypdfstudio.update_template', $update, 'admin', ['allow_mutations' => true, 'reviewed' => false]),
        'beplypdf-tool-error-review-required', 'sin revisión no se escribe');
    error(tool('beplypdfstudio.update_template', $update, $ro), 'beplypdf-tool-error-forbidden', 'solo lectura no edita');
    $stored = new BeplyPdfStyle();
    $stored->loadFromCode($global->id);
    check($stored->color_primary === $preimage['color_primary'], 'nada cambió sin permiso ni revisión');

    $before = BeplyToolProvider::reviewFingerprint('beplypdfstudio.update_template', $update, actor('admin'));
    check(strlen($before) > 0 && strlen($before) <= 128, 'huella válida');
    $summary = BeplyToolProvider::reviewSummary('beplypdfstudio.update_template', $update, actor('admin'));
    check(($summary[0]['label'] ?? '') !== '' && str_contains($summary[0]['value'], (string) $global->nombre), 'resumen de revisión con el nombre');

    $updated = okData(tool('beplypdfstudio.update_template', $update), 'update_template')['template'];
    check($updated['color_primary'] === '#123456' && $updated['margin_top'] === 25 && $updated['visible_data']['show_agent'] === true
        && $updated['visible_data']['hide_notes'] === true && $updated['footer_text'] === 'Texto legal de prueba', 'cambios guardados');
    check($updated['color_secondary'] === $preimage['color_secondary'], 'lo no indicado se mantiene');
    check(BeplyToolProvider::reviewFingerprint('beplypdfstudio.update_template', $update, actor('admin')) !== $before, 'la huella cambia si la plantilla cambia (409)');

    error(tool('beplypdfstudio.update_template', ['template_id' => (int) $global->id, 'margin_top' => 500]),
        'beplypdf-tool-error-invalid-config', 'margen fuera de rango');
    error(tool('beplypdfstudio.update_template', ['template_id' => (int) $global->id, 'logo_file_id' => 999999]),
        'beplypdf-tool-error-image-not-found', 'logo inexistente');
    $png = 'bepdf-tool-logo-' . $suffix . '.png';
    $image = imagecreatetruecolor(20, 10);
    imagepng($image, FS_FOLDER . '/MyFiles/' . $png);
    $logo = new AttachedFile();
    $logo->path = $png;
    check($logo->save(), 'imagen sintética en la biblioteca');
    $cleanup['files'][] = (int) $logo->idfile;
    $withLogo = okData(tool('beplypdfstudio.update_template', ['template_id' => (int) $global->id, 'logo_file_id' => (int) $logo->idfile, 'logo_position' => 'right']), 'logo desde la biblioteca')['template'];
    check($withLogo['logo_file_id'] === (int) $logo->idfile && $withLogo['logo_position'] === 'right', 'logo y posición');
    $noLogo = okData(tool('beplypdfstudio.update_template', ['template_id' => (int) $global->id, 'remove_logo' => true]), 'quitar logo')['template'];
    check($noLogo['logo_file_id'] === null, 'logo quitado');

    // columnas
    $columns = okData(tool('beplypdfstudio.set_template_columns', ['template_id' => (int) $global->id, 'columns' => [
        ['field' => 'referencia'], ['field' => 'descripcion', 'width' => 50], ['field' => 'cantidad', 'type' => 'number'], ['field' => 'pvptotal', 'type' => 'money'],
    ]]), 'set_template_columns')['template']['columns'];
    check(array_column($columns, 'field') === ['referencia', 'descripcion', 'cantidad', 'pvptotal'] && $columns[1]['width'] === 50, 'columnas guardadas en orden');
    $reloaded = new BeplyPdfStyle();
    $reloaded->loadFromCode($global->id);
    check($reloaded->columnsConfig()['columns'] === ['referencia', 'descripcion', 'cantidad', 'pvptotal'], 'filas hijas de la pestaña Líneas');
    error(tool('beplypdfstudio.set_template_columns', ['template_id' => (int) $global->id, 'columns' => [['field' => 'cantidad']]]),
        'beplypdf-tool-error-invalid-config', 'sin descripción no vale');

    // apply_design con una sola empresa: la plantilla global
    $applied = okData(tool('beplypdfstudio.apply_design', ['design' => 'corporate']), 'apply_design');
    check($applied['created'] === false && $applied['template']['template_id'] === (int) $global->id
        && $applied['template']['design'] === 'corporate', 'cambia el diseño de la global');
    error(tool('beplypdfstudio.apply_design', ['design' => 'studio_quote']), 'beplypdf-tool-error-design-unknown', 'diseño retirado');
    error(tool('beplypdfstudio.delete_template', ['template_id' => (int) $global->id]), 'beplypdf-tool-error-global-template', 'la global no se borra');
    error(tool('beplypdfstudio.duplicate_template', ['template_id' => (int) $global->id, 'target_company_id' => (int) $company->idempresa]),
        'beplypdf-tool-error-single-company', 'duplicar exige varias empresas');

    // ------------------------------------------------------------------ formatos
    $created = okData(tool('beplypdfstudio.create_print_format', ['name' => 'Factura IA ' . $suffix, 'title' => 'FACTURA',
        'document_type' => 'FacturaCliente', 'series' => 'A', 'auto_apply' => true]), 'create_print_format')['format'];
    $cleanup['formats'][] = $created['format_id'];
    check($created['document_type'] === 'FacturaCliente' && $created['series'] === 'A' && $created['company_id'] === (int) $company->idempresa
        && $created['auto_apply'] === true && $created['has_own_design'] === false, 'formato creado con la empresa predeterminada');
    error(tool('beplypdfstudio.create_print_format', ['name' => 'X', 'series' => 'ZZ9']), 'beplypdf-tool-error-series-not-found', 'serie inexistente');
    error(tool('beplypdfstudio.create_print_format', ['title' => '']), 'beplypdf-tool-error-format-name', 'formato sin nombre');
    error(tool('beplypdfstudio.create_print_format', ['name' => 'X'], $ro), 'beplypdf-tool-error-forbidden', 'solo lectura no crea formatos');

    $formats = okData(tool('beplypdfstudio.list_print_formats', ['document_type' => 'FacturaCliente', 'series' => 'A']), 'list_print_formats');
    check(in_array($created['format_id'], array_column($formats['formats'], 'format_id'), true), 'formato en el listado filtrado');

    $applicable = okData(tool('beplypdfstudio.get_applicable_format', ['document_type' => 'FacturaCliente', 'series' => 'A']), 'get_applicable_format');
    check(($applicable['format']['format_id'] ?? null) === $created['format_id'] && $applicable['design'] === 'corporate', 'el formato de tipo y serie gana');

    $formatFp = BeplyToolProvider::reviewFingerprint('beplypdfstudio.update_print_format', ['format_id' => $created['format_id']], actor('admin'));
    $renamed = okData(tool('beplypdfstudio.update_print_format', ['format_id' => $created['format_id'], 'title' => 'FACTURA IA', 'auto_apply' => false]), 'update_print_format')['format'];
    check($renamed['title'] === 'FACTURA IA' && $renamed['auto_apply'] === false, 'formato editado y desactivado');
    check(BeplyToolProvider::reviewFingerprint('beplypdfstudio.update_print_format', ['format_id' => $created['format_id']], actor('admin')) !== $formatFp, 'huella del formato cambia');
    $afterOff = okData(tool('beplypdfstudio.get_applicable_format', ['document_type' => 'FacturaCliente', 'series' => 'A']), 'formato desactivado');
    check(($afterOff['format']['format_id'] ?? null) !== $created['format_id'], 'desactivado ya no se aplica');
    okData(tool('beplypdfstudio.update_print_format', ['format_id' => $created['format_id'], 'auto_apply' => true]), 'formato reactivado');

    $design = okData(tool('beplypdfstudio.update_print_format_design', ['format_id' => $created['format_id'],
        'visible_data' => ['show_customer_email' => true], 'thanks_title' => 'Gracias']), 'update_print_format_design')['format'];
    check($design['has_own_design'] === true && $design['design']['visible_data']['show_customer_email'] === true
        && $design['design']['thanks_title'] === 'Gracias', 'diseño propio del formato');
    $formatColumns = okData(tool('beplypdfstudio.set_template_columns', ['format_id' => $created['format_id'], 'columns' => [
        ['field' => 'descripcion'], ['field' => 'pvptotal', 'type' => 'money'],
    ]]), 'columnas del formato')['template'];
    check($formatColumns['scope'] === 'format' && array_column($formatColumns['columns'], 'field') === ['descripcion', 'pvptotal'], 'columnas del diseño del formato');
    error(tool('beplypdfstudio.set_template_columns', ['format_id' => $created['format_id'], 'columns' => [['field' => 'descripcion']]], $ro),
        'beplypdf-tool-error-forbidden', 'columnas del formato sin permiso');
    error(tool('beplypdfstudio.update_template', ['template_id' => $formatColumns['template_id'], 'color_text' => '#000000']),
        'beplypdf-tool-error-template-not-found', 'el diseño de un formato se edita por su formato');
    $fullFormat = okData(tool('beplypdfstudio.get_print_format', ['format_id' => $created['format_id']]), 'get_print_format')['format'];
    check(array_column($fullFormat['design']['columns'], 'field') === ['descripcion', 'pvptotal'], 'detalle del formato con su diseño');
    error(tool('beplypdfstudio.get_print_format', ['format_id' => 999999]), 'beplypdf-tool-error-format-not-found', 'formato inexistente');

    // formato interno bloqueado
    $locked = new FormatoDocumento();
    $locked->nombre = 'Interno ' . $suffix;
    $locked->tipodoc = 'AlbaranCliente';
    check($locked->save(), 'formato interno sintético');
    $cleanup['formats'][] = (int) $locked->id;
    $rule = new BeplyPdfInternalFormat();
    $rule->idformato = (int) $locked->id;
    $rule->owner_plugin = 'BepdfToolTest';
    $rule->internal_key = 'k' . $suffix;
    $rule->locked = true;
    $rule->lock_reason = 'test';
    check($rule->save(), 'regla de bloqueo');
    $cleanup['rules'][] = (int) $rule->id;
    error(tool('beplypdfstudio.update_print_format', ['format_id' => (int) $locked->id, 'title' => 'x']), 'beplypdf-tool-error-format-locked', 'bloqueado no se edita');
    error(tool('beplypdfstudio.update_print_format_design', ['format_id' => (int) $locked->id, 'thanks_title' => 'x']), 'beplypdf-tool-error-format-locked', 'bloqueado sin diseño');
    error(tool('beplypdfstudio.delete_print_format', ['format_id' => (int) $locked->id]), 'beplypdf-tool-error-format-locked', 'bloqueado no se borra');

    // ------------------------------------------------------------------ PDF
    $preview = tool('beplypdfstudio.preview_template', ['template_id' => (int) $global->id]);
    okData($preview, 'preview_template de la plantilla');
    check(isPdfFile($preview), 'vista previa guardada como PDF');
    $cleanup['files'][] = (int) $preview['generated_file']['idfile'];
    $formatPreview = tool('beplypdfstudio.preview_template', ['format_id' => $created['format_id']]);
    check(okData($formatPreview, 'preview del formato')['document_type'] === 'FacturaCliente' && isPdfFile($formatPreview), 'vista previa del formato');
    $cleanup['files'][] = (int) $formatPreview['generated_file']['idfile'];
    error(tool('beplypdfstudio.preview_template', ['template_id' => (int) $global->id, 'format_id' => $created['format_id']]),
        'beplypdf-tool-error-template-or-format', 'plantilla o formato, no los dos');
    error(tool('beplypdfstudio.preview_template', ['template_id' => 1], $none), 'beplypdf-tool-error-forbidden', 'preview sin permiso');

    $customer = new Cliente();
    $customer->nombre = 'Cliente tools ' . $suffix;
    $customer->cifnif = '';
    check($customer->save(), 'cliente sintético');
    $cleanup['customers'][] = $customer->codcliente;
    $invoice = new FacturaCliente();
    $invoice->setSubject($customer);
    $invoice->codserie = 'A';
    $invoice->nick = 'admin';
    check($invoice->save(), 'factura sintética');
    $cleanup['invoices'][] = (int) $invoice->idfactura;
    $line = $invoice->getNewLine();
    $line->descripcion = 'Servicio de prueba';
    $line->cantidad = 2;
    $line->pvpunitario = 50;
    $lines = [$line];
    check(Calculator::calculate($invoice, $lines, true), 'factura con una línea');

    $pdf = tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'code' => $invoice->codigo]);
    $pdfData = okData($pdf, 'generate_document_pdf por código');
    check(isPdfFile($pdf) && $pdfData['code'] === $invoice->codigo && $pdfData['pages'] >= 1, 'PDF real del documento');
    $cleanup['files'][] = (int) $pdf['generated_file']['idfile'];
    $byId = tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'document_id' => (int) $invoice->idfactura, 'format_id' => $created['format_id']]);
    check(okData($byId, 'generate_document_pdf por id y formato')['format_id'] === $created['format_id'] && isPdfFile($byId), 'PDF con el formato indicado');
    $cleanup['files'][] = (int) $byId['generated_file']['idfile'];
    error(tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'code' => $invoice->codigo, 'format_id' => (int) $locked->id]),
        'beplypdf-tool-error-format-not-found', 'formato de otro tipo de documento');
    error(tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'code' => 'NO-' . $suffix]),
        'beplypdf-tool-error-document-not-found', 'documento inexistente');
    error(tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'code' => $invoice->codigo], $ro),
        'beplypdf-tool-error-document-forbidden', 'sin permiso de exportar');
    error(tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'code' => $invoice->codigo], $owner),
        'beplypdf-tool-error-document-not-found', '«solo sus datos» no ve documentos ajenos');
    // PDF-01: con only-owner-data, un documento sin asignar (nick=null, codagente=null) también se deniega (Core 2026.8 OwnerDataTrait)
    $invoice->nick = null;
    $invoice->codagente = null;
    check($invoice->save(), 'factura sin asignar para probar OwnerDataTrait');
    error(tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'code' => $invoice->codigo], $owner),
        'beplypdf-tool-error-document-not-found', '«solo sus datos» no ve documentos sin asignar (nick=null)');
    $invoice->nick = $owner;
    check($invoice->save(), 'la factura pasa a ser del usuario');
    $own = tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'code' => $invoice->codigo], $owner);
    check(okData($own, 'imprime su propio documento') !== [] && isPdfFile($own), 'PDF de su documento');
    $cleanup['files'][] = (int) $own['generated_file']['idfile'];

    // misma elección de formato que el exportador real
    $exporter = new class extends \FacturaScripts\Dinamic\Lib\Export\PDFExport {
        public function pick($model)
        {
            return $this->getDocumentFormat($model);
        }
    };
    $picked = $exporter->pick($invoice);
    $mine = BeplyPdfTemplateToolService::matchFormat('FacturaCliente', (int) $invoice->idempresa, (string) $invoice->codserie);
    check($picked !== null && $mine !== null && (int) $picked->id === (int) $mine->id && (int) $mine->id === $created['format_id'], 'misma regla que PDFExport::getDocumentFormat');

    // ------------------------------------------------------------------ varias empresas
    $second = new Empresa();
    $second->nombre = 'Segunda ' . $suffix;
    $second->nombrecorto = 'Seg' . $suffix;
    $second->cifnif = 'B' . random_int(10000000, 99999999);
    check($second->save(), 'segunda empresa');
    $cleanup['companies'][] = (int) $second->idempresa;
    $third = new Empresa();
    $third->nombre = 'Tercera ' . $suffix;
    $third->nombrecorto = 'Ter' . $suffix;
    $third->cifnif = 'B' . random_int(10000000, 99999999);
    check($third->save(), 'tercera empresa');
    $cleanup['companies'][] = (int) $third->idempresa;

    $scopeFp = BeplyToolProvider::reviewFingerprint('beplypdfstudio.apply_design', ['design' => 'azure', 'company_id' => (int) $second->idempresa], actor('admin'));
    $own2 = okData(tool('beplypdfstudio.apply_design', ['design' => 'azure', 'company_id' => (int) $second->idempresa]), 'apply_design en otra empresa');
    check($own2['created'] === true && $own2['template']['company_id'] === (int) $second->idempresa && $own2['template']['design'] === 'azure', 'plantilla propia de la segunda empresa');
    check(BeplyToolProvider::reviewFingerprint('beplypdfstudio.apply_design', ['design' => 'azure', 'company_id' => (int) $second->idempresa], actor('admin')) !== $scopeFp, 'huella de la empresa cambia al crear su plantilla');
    error(tool('beplypdfstudio.apply_design', ['design' => 'azure', 'company_id' => 999999]), 'beplypdf-tool-error-company-not-found', 'empresa inexistente');
    error(tool('beplypdfstudio.duplicate_template', ['template_id' => (int) $global->id, 'target_company_id' => (int) $second->idempresa]),
        'beplypdf-tool-error-company-has-template', 'no pisa la plantilla de otra empresa');
    $copy = okData(tool('beplypdfstudio.duplicate_template', ['template_id' => $own2['template']['template_id'], 'target_company_id' => (int) $third->idempresa, 'name' => 'Copia ' . $suffix]), 'duplicate_template')['template'];
    check($copy['company_id'] === (int) $third->idempresa && $copy['design'] === 'azure' && $copy['name'] === 'Copia ' . $suffix
        && $copy['columns'] === $own2['template']['columns'], 'copia con diseño y columnas');
    $byCompany = okData(tool('beplypdfstudio.list_templates', ['company_id' => (int) $third->idempresa]), 'listado por empresa');
    check($byCompany['total'] === 1 && $byCompany['templates'][0]['template_id'] === $copy['template_id'], 'filtro por empresa');
    error(tool('beplypdfstudio.delete_template', ['template_id' => $copy['template_id']], $ro), 'beplypdf-tool-error-forbidden', 'solo lectura no borra');
    $deleted = okData(tool('beplypdfstudio.delete_template', ['template_id' => $copy['template_id']]), 'delete_template');
    check($deleted['deleted']['template_id'] === $copy['template_id'] && (new BeplyPdfStyle())->loadFromCode($copy['template_id']) === false, 'plantilla borrada');
    okData(tool('beplypdfstudio.delete_template', ['template_id' => $own2['template']['template_id']]), 'borra la de la segunda empresa');

    // ------------------------------------------------------------------ BEP-2671 P1 hardening (PDF-01, PDF-02, PDF-03)
    $fmt2 = new FormatoDocumento();
    $fmt2->nombre = 'Formato empresa 2 ' . $suffix;
    $fmt2->titulo = 'Factura Empresa 2 ' . $suffix;
    $fmt2->tipodoc = 'FacturaCliente';
    $fmt2->idempresa = (int) $second->idempresa;
    $fmt2->codserie = 'A';
    $fmt2->autoaplicar = true;
    check($fmt2->save(), 'formato autoaplicado para la segunda empresa');
    $cleanup['formats'][] = (int) $fmt2->id;

    $almacen2 = null;
    foreach (Almacen::all([new DataBaseWhere('idempresa', (int) $second->idempresa)], ['codalmacen' => 'ASC'], 0, 1) as $row) {
        $almacen2 = $row;
    }
    if ($almacen2 === null) {
        $almacen2 = new Almacen();
        $almacen2->codalmacen = 'S' . substr($suffix, 0, 3);
        $almacen2->nombre = 'Almacén segunda ' . $suffix;
        $almacen2->idempresa = (int) $second->idempresa;
        check($almacen2->save(), 'almacén sintético de la segunda empresa');
    }

    $invoice2 = new FacturaCliente();
    $invoice2->idempresa = (int) $second->idempresa;
    $invoice2->codalmacen = $almacen2->codalmacen;
    $invoice2->setSubject($customer);
    $invoice2->setDate(date('d-m-Y'), date('H:i:s'));
    $invoice2->codserie = 'A';
    $invoice2->nick = $owner;
    check($invoice2->save(), 'factura sintética en segunda empresa');
    $cleanup['invoices'][] = (int) $invoice2->idfactura;
    $line2 = $invoice2->getNewLine();
    $line2->descripcion = 'Servicio segunda empresa';
    $line2->cantidad = 1;
    $line2->pvpunitario = 80;
    $lines2 = [$line2];
    check(Calculator::calculate($invoice2, $lines2, true), 'factura segunda empresa con línea');

    // PDF-01: usuario de empresa 1 no puede generar PDF de empresa 2 ni usar formato de empresa 2
    error(tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'document_id' => (int) $invoice2->idfactura], $owner),
        'beplypdf-tool-error-document-not-found', 'PDF-01: usuario no admin no ve factura de otra empresa por id');
    error(tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'code' => $invoice2->codigo], $owner),
        'beplypdf-tool-error-document-not-found', 'PDF-01: usuario no admin no ve factura de otra empresa por código');
    error(tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'document_id' => (int) $invoice->idfactura, 'format_id' => (int) $fmt2->id], $owner),
        'beplypdf-tool-error-format-not-found', 'PDF-01: formato explícito de otra empresa rechazado');
    error(tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'document_id' => (int) $invoice2->idfactura, 'format_id' => $created['format_id']]),
        'beplypdf-tool-error-format-not-found', 'PDF-01: incluso admin no puede aplicar formato de empresa 1 a factura de empresa 2');
    $adminDoc2 = tool('beplypdfstudio.generate_document_pdf', ['document_type' => 'FacturaCliente', 'document_id' => (int) $invoice2->idfactura, 'format_id' => (int) $fmt2->id]);
    check(okData($adminDoc2, 'PDF-01: admin sí imprime factura de segunda empresa con su formato')['format_id'] === (int) $fmt2->id && isPdfFile($adminDoc2), 'PDF-01: PDF multiempresa para admin');
    $cleanup['files'][] = (int) $adminDoc2['generated_file']['idfile'];

    // PDF-02: exportación por lotes resuelve el formato automático de forma independiente por documento
    $makeBatchProbe = static fn(): object => new class extends \FacturaScripts\Dinamic\Lib\Export\PDFExport {
        /** @var int[] */
        public array $pickedIds = [];

        protected function getDocumentFormat($model)
        {
            $resolved = parent::getDocumentFormat($model);
            $this->pickedIds[] = (int) ($resolved->id ?? 0);
            return $resolved;
        }
    };

    $batchAB = $makeBatchProbe();
    $batchAB->newDoc('BatchAB', 0, '');
    $batchAB->addBusinessDocPage($invoice);
    $batchAB->addBusinessDocPage($invoice2);
    check($batchAB->pickedIds === [$created['format_id'], (int) $fmt2->id], 'PDF-02: lote A->B resuelve cada formato por documento');

    $batchBA = $makeBatchProbe();
    $batchBA->newDoc('BatchBA', 0, '');
    $batchBA->addBusinessDocPage($invoice2);
    $batchBA->addBusinessDocPage($invoice);
    check($batchBA->pickedIds === [(int) $fmt2->id, $created['format_id']], 'PDF-02: lote B->A resuelve cada formato por documento');

    $batchExplicit = $makeBatchProbe();
    $batchExplicit->newDoc('BatchExplicit', $created['format_id'], '');
    $batchExplicit->addBusinessDocPage($invoice);
    $batchExplicit->addBusinessDocPage($invoice2);
    check($batchExplicit->pickedIds === [$created['format_id'], $created['format_id']], 'PDF-02: formato explícito se mantiene para todo el lote');

    // PDF-03: guardado atómico de versiones ChatDocument sobre PostgreSQL real
    $chatStore = new ModelDocumentStore();
    $chatService = new DocumentService($chatStore);
    $chatSpecV1 = ['schema' => 'beply.document/v1', 'title' => 'Hardening ' . $suffix . ' v1', 'blocks' => [['type' => 'paragraph', 'text' => 'Uno']]];
    [$chatDoc, $chatErr] = $chatService->save('admin', (int) $invoice->idempresa, $chatSpecV1, 'document');
    check($chatDoc !== null && $chatErr === [], 'PDF-03: alta de documento chat en PostgreSQL');
    $chatDocId = (int) $chatDoc['id'];
    $cleanup['chat_docs'][] = $chatDocId;

    $staleUpdate = $chatDoc;
    $staleUpdate['version'] = 2;
    $staleUpdate['revision'] = 2;
    check(false === $chatStore->updateWithVersion($staleUpdate, ['version' => 1, 'title' => $chatDoc['title'], 'spec' => $chatDoc['spec']], 999),
        'PDF-03: revisión obsoleta se rechaza sin archivar versión');
    check($chatStore->findVersion($chatDocId, 1) === null, 'PDF-03: no queda fila histórica huérfana tras conflicto');

    $chatSpecV2 = ['schema' => 'beply.document/v1', 'title' => 'Hardening ' . $suffix . ' v2', 'blocks' => [['type' => 'paragraph', 'text' => 'Dos']]];
    [$chatDocV2, $chatErr2] = $chatService->save('admin', (int) $invoice->idempresa, $chatSpecV2, 'document', $chatDocId);
    check($chatDocV2 !== null && $chatErr2 === [] && $chatDocV2['version'] === 2 && $chatDocV2['revision'] === 2, 'PDF-03: reemplazo atómico sube a versión 2');
    check($chatStore->findVersion($chatDocId, 1) !== null, 'PDF-03: versión 1 archivada en PostgreSQL');

    // Reconciliación segura de histórico preexistente coincidente y rechazo del discrepante
    check($chatStore->insertVersion($chatDocId, 2, $chatDocV2['title'], $chatDocV2['spec']), 'PDF-03: simula histórico huérfano coincidente');
    $chatSpecV3 = ['schema' => 'beply.document/v1', 'title' => 'Hardening ' . $suffix . ' v3', 'blocks' => [['type' => 'paragraph', 'text' => 'Tres']]];
    [$chatDocV3, $chatErr3] = $chatService->save('admin', (int) $invoice->idempresa, $chatSpecV3, 'document', $chatDocId);
    check($chatDocV3 !== null && $chatErr3 === [] && $chatDocV3['version'] === 3, 'PDF-03: histórico huérfano coincidente se reconcilia');

    check($chatStore->insertVersion($chatDocId, 3, 'Título distinto', $chatSpecV1), 'PDF-03: simula histórico huérfano discrepante');
    $chatSpecV4 = ['schema' => 'beply.document/v1', 'title' => 'Hardening ' . $suffix . ' v4', 'blocks' => [['type' => 'paragraph', 'text' => 'Cuatro']]];
    [$chatDocV4, $chatErr4] = $chatService->save('admin', (int) $invoice->idempresa, $chatSpecV4, 'document', $chatDocId);
    check($chatDocV4 === null && ($chatErr4[0]['code'] ?? null) === 'save-failed', 'PDF-03: histórico huérfano discrepante falla en cerrado');

    // ------------------------------------------------------------------ borrar formato
    $designId = $fullFormat['design']['template_id'];
    okData(tool('beplypdfstudio.delete_print_format', ['format_id' => $created['format_id']]), 'delete_print_format');
    check((new FormatoDocumento())->loadFromCode($created['format_id']) === false, 'formato borrado');
    check((new BeplyPdfStyle())->loadFromCode($designId) === false, 'su diseño se borra en cascada');
    $cleanup['formats'] = array_values(array_diff($cleanup['formats'], [$created['format_id']]));
} catch (Throwable $e) {
    echo $e->getMessage(), "\n", $e->getTraceAsString(), "\n";
    $exit = 1;
} finally {
    foreach ($cleanup['chat_docs'] as $chatDocId) {
        foreach (BeplyPdfChatDocumentVersion::all([new DataBaseWhere('document_id', $chatDocId)], [], 0, 0) as $ver) {
            $ver->delete();
        }
        $chatModel = new BeplyPdfChatDocument();
        if ($chatModel->loadFromCode($chatDocId)) {
            $chatModel->delete();
        }
    }
    foreach ($cleanup['files'] as $idfile) {
        $file = new AttachedFile();
        if ($file->loadFromCode($idfile)) {
            $file->delete();
        }
    }
    foreach ($cleanup['invoices'] as $id) {
        $invoice = new FacturaCliente();
        if ($invoice->loadFromCode($id)) {
            $invoice->delete();
        }
    }
    foreach ($cleanup['customers'] as $code) {
        $customer = new Cliente();
        if ($customer->loadFromCode($code)) {
            $customer->delete();
        }
    }
    foreach ($cleanup['rules'] as $id) {
        $rule = new BeplyPdfInternalFormat();
        if ($rule->loadFromCode($id)) {
            $rule->delete();
        }
    }
    foreach ($cleanup['formats'] as $id) {
        $format = new FormatoDocumento();
        if ($format->loadFromCode($id)) {
            $format->delete();
        }
    }
    foreach ($cleanup['companies'] as $id) {
        foreach (BeplyPdfStyle::all([new DataBaseWhere('idempresa', $id)], [], 0, 0) as $style) {
            $style->delete();
        }
        $company = new Empresa();
        if ($company->loadFromCode($id)) {
            $company->delete();
        }
    }
    foreach ($cleanup['users'] as $nick) {
        $user = new User();
        if ($user->loadFromCode($nick)) {
            $user->delete();
        }
    }
    foreach ($cleanup['roles'] as $code) {
        $role = new Role();
        if ($role->loadFromCode($code)) {
            $role->delete();
        }
    }
    $restore = new BeplyPdfStyle();
    $restore->loadFromCode($global->id);
    foreach ($preimage as $field => $value) {
        $restore->{$field} = $value;
    }
    $ok = $restore->save() && $restore->rebuildColumnsFromConfig($preColumns);
    echo ($ok ? 'PASS' : 'FAIL') . " plantilla global restaurada\n";
    if (!$ok) {
        $exit = 1;
    }
}

echo ($exit === 0 ? 'TOOLS OK' : 'TOOLS FAILED') . " checks={$checks}\n";
exit($exit);
