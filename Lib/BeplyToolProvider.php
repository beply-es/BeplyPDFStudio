<?php

declare(strict_types=1);

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentBranding;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentSpec;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentStore;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentStyle;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\ModelDocumentStore;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\PresentationPptxWriter;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\SpreadsheetCsvWriter;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\SpreadsheetSpec;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\SpreadsheetXlsxWriter;

/**
 * Tools del modo Documentos del chat (`beply.tools/v1`, docs/chat-documents.md).
 *
 * La puerta neutra /api/3/beply-tools de BeplyChatAI descubre esta clase,
 * resuelve el actor desde la clave espejo y exige la página `ChatAPI` (quien
 * puede usar el chat puede redactar sus propios documentos). Los documentos se
 * pintan con el estilo configurado en PDF Studio (diseño, logo, colores, fuente,
 * pie). Dominio `documents_canvas`: el catálogo genérico del ADK no las expone;
 * sólo las usa su toolset nativo (capacidad `documents_canvas_v1`, que el chat
 * anuncia únicamente con PDF Studio habilitado). Ninguna toca datos del ERP.
 *
 * Hojas de cálculo (`beplypdfstudio.spreadsheet_save`, dominio `office_canvas`,
 * capacidad `spreadsheet_canvas_v1`): el asistente las rellena con datos ya
 * consultados al ERP; se guardan versionadas como los documentos y, además, se
 * escribe el XLSX (o CSV) como archivo adjunto en esta misma petición de
 * /api/3/beply-tools: BeplyChatAI lo liga al usuario y lo archiva en «Documentos
 * del chat»; por WhatsApp sale como documento. Presentaciones
 * (`beplypdfstudio.presentation_save`, capacidad `presentation_canvas_v1`): igual,
 * con el PPTX como archivo (y PDF descargable desde el visor).
 */
class BeplyToolProvider
{
    public const VERSION = '1.0.0';
    public const PERMISSION = 'ChatAPI';
    public const DOMAIN = 'documents_canvas';
    /** Hojas de cálculo (y presentaciones) del chat: toolset nativo propio del ADK. */
    public const OFFICE_DOMAIN = 'office_canvas';
    /** Quien entra aquí crea estilos de documentos para toda la empresa. */
    public const STYLE_ADMIN_PAGE = 'AdminBeplyPdf';

    /**
     * @var array{store?: callable, company?: callable, branding?: callable, render_branding?: callable, files?: callable}
     *      Sustitutos para tests. `files(bytes, filename, mime)` devuelve el `generated_file`.
     */
    public static array $factories = [];

    /** Tools de plantillas y formatos de impresión (dominio propio, catálogo genérico del ADK). */
    public const TEMPLATE_VERSION = '1.0.0';
    public const BRIDGE_TEXT_LIMIT = 12000;
    public const TEMPLATE_DOMAIN = 'pdf_design';
    public const PAGE_ADMIN = 'AdminBeplyPdf';
    public const PAGE_STYLE = 'EditBeplyPdfStyle';
    public const PAGE_FORMAT = 'EditBeplyPdfFormat';
    /** Página de la puerta del chat: imprimir exige además Edit<Documento> con exportar, en ejecución. */
    public const PAGE_CHAT = 'ChatAPI';

    /**
     * Espejos (tools() no puede cargar otras clases: el kit de ChatAI lee este archivo sin autoload).
     * Un test comprueba que coinciden con el código que usa la UI.
     */
    public const DESIGNS = ['legacy_standard', 'legacy_summary', 'legacy_boxes', 'legacy_framed', 'legacy_banner', 'corporate', 'azure', 'prisma', 'bordered'];
    public const DOCUMENT_TYPES = [
        'PresupuestoCliente', 'PedidoCliente', 'AlbaranCliente', 'FacturaCliente',
        'PresupuestoProveedor', 'PedidoProveedor', 'AlbaranProveedor', 'FacturaProveedor',
    ];
    public const VISIBLE_FIELDS = [
        'show_customer_code', 'show_customer_phones', 'show_customer_email', 'apply_customer_language',
        'show_number2', 'show_supplier_number', 'show_payment_date', 'show_agent', 'show_draft_warning',
        'show_parent_docs', 'show_certification_settlement', 'show_total_units', 'show_signature_box', 'hide_company_data', 'hide_shipping_address', 'hide_invoice_number',
        'hide_series', 'hide_notes', 'hide_payment_methods', 'hide_receipts', 'hide_due_dates',
        'print_attachments', 'show_without_vat',
    ];
    public const PAPERS = ['A4', 'A5', 'Letter', 'Legal'];
    public const ORIENTATIONS = ['portrait', 'landscape'];
    public const POSITIONS = ['left', 'center', 'right'];
    public const TEXT_ALIGNS = ['left', 'center', 'right', 'justify'];
    public const LINE_COLUMNS = [
        'numlinea', 'imagen', 'referencia', 'descripcion', 'cantidad',
        'pvpunitario', 'pvpunitarioiva', 'dtopor', 'pvptotal', 'iva', 'recargo', 'irpf', 'totaliva',
    ];
    public const COLUMN_TYPES = ['text', 'number', 'money', 'percentage'];
    /** Espejos de DocumentService y DocumentStyle para las tools de documentos del chat. */
    public const DOCUMENT_KINDS = ['document', 'audit'];
    public const DOCUMENT_ALL_KINDS = ['document', 'audit', 'spreadsheet', 'presentation'];
    public const DOCUMENT_FONT_SIZE = [8, 14];
    public const DOCUMENT_TITLE_FONT_SIZE = [14, 32];

    /**
     * Tool → [método de BeplyPdfTemplateToolService, permiso en las páginas, huella, recibe User].
     * Permiso: access | update | delete (User::can del core, en TODAS las páginas de la tool).
     */
    private const TEMPLATE_DISPATCH = [
        'beplypdfstudio.list_designs' => ['listDesigns', 'access', null, false],
        'beplypdfstudio.list_templates' => ['listTemplates', 'access', null, false],
        'beplypdfstudio.get_template' => ['getTemplate', 'access', null, false],
        'beplypdfstudio.apply_design' => ['applyDesign', 'update', 'scope', false],
        'beplypdfstudio.duplicate_template' => ['duplicateTemplate', 'update', 'duplicate', false],
        'beplypdfstudio.update_template' => ['updateTemplate', 'update', 'template', false],
        'beplypdfstudio.set_template_columns' => ['setColumns', 'update', 'columns', false],
        'beplypdfstudio.delete_template' => ['deleteTemplate', 'delete', 'template', false],
        'beplypdfstudio.list_print_formats' => ['listFormats', 'access', null, false],
        'beplypdfstudio.get_print_format' => ['getFormat', 'access', null, false],
        'beplypdfstudio.create_print_format' => ['createFormat', 'update', 'new', false],
        'beplypdfstudio.update_print_format' => ['updateFormat', 'update', 'format', false],
        'beplypdfstudio.update_print_format_design' => ['updateFormatDesign', 'update', 'format', false],
        'beplypdfstudio.delete_print_format' => ['deleteFormat', 'delete', 'format', false],
        'beplypdfstudio.get_applicable_format' => ['applicableFormat', 'access', null, false],
        'beplypdfstudio.preview_template' => ['previewTemplate', 'access', null, false],
        'beplypdfstudio.generate_document_pdf' => ['generateDocumentPdf', 'access', null, true],
    ];

    // Tool => [operation, core permission]. The document page depends on document_type.
    private const BRIDGE_DISPATCH = [
        'beplypdfstudio.get_product_pdf_description' => ['product', 'access'],
        'beplypdfstudio.update_product_pdf_description' => ['product', 'update'],
        'beplypdfstudio.get_document_pdf_observations' => ['observations', 'access'],
        'beplypdfstudio.update_document_pdf_observations' => ['observations', 'update'],
        'beplypdfstudio.list_sales_pdf_line_descriptions' => ['lines', 'access'],
        'beplypdfstudio.update_sales_pdf_line_description' => ['line', 'update'],
        'beplypdfstudio.list_document_print_attachments' => ['attachments', 'access'],
        'beplypdfstudio.set_document_attachment_print' => ['attachment', 'update'],
    ];

    /** @var array<string, string>|null textos de es_ES.json cuando el core no está cargado */
    private static ?array $fallback = null;

    public static function beplyToolContract(): string
    {
        return 'beply.tools/v1';
    }

    public static function tools(): array
    {
        $readOnly = ['readOnly' => true, 'destructive' => false, 'idempotent' => true];
        $policy = static fn(string $mode): array => [
            'executionMode' => $mode,
            'permissions' => [self::PERMISSION],
            'humanReviewRequired' => false,
        ];
        $documentId = ['type' => 'integer', 'minimum' => 1];

        $documents = [
            [
                'name' => 'beplypdfstudio.document_catalog',
                'version' => self::VERSION,
                'description' => 'Formato beply.document/v1 (bloques, metadatos, marcado en línea y límites), un ejemplo y la marca que se aplicará (logo, color, fuente, papel). Úsala antes de redactar el primer documento.',
                'domain' => self::DOMAIN,
                'inputSchema' => ['type' => 'object', 'additionalProperties' => false],
                'annotations' => $readOnly,
                'policy' => $policy('read_only'),
            ],
            [
                'name' => 'beplypdfstudio.document_list',
                'version' => self::VERSION,
                'description' => 'Documentos del usuario redactados en el chat (id, título, tipo document|audit, estado, revisión), más recientes primero.',
                'domain' => self::DOMAIN,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['kind' => ['type' => 'string', 'enum' => self::DOCUMENT_ALL_KINDS]],
                    'additionalProperties' => false,
                ],
                'annotations' => $readOnly,
                'policy' => $policy('read_only'),
            ],
            [
                'name' => 'beplypdfstudio.document_get',
                'version' => self::VERSION,
                'description' => 'Especificación completa de un documento del usuario, para editarlo.',
                'domain' => self::DOMAIN,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['document_id' => $documentId],
                    'required' => ['document_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => $readOnly,
                'policy' => $policy('read_only'),
            ],
            [
                'name' => 'beplypdfstudio.document_save',
                'version' => self::VERSION,
                'description' => 'Crea un documento (sin document_id) o reemplaza la especificación completa de uno existente, que pasa a ser su versión siguiente (la anterior se conserva y el usuario puede volver a ella). Valida beply.document/v1 y devuelve errores por ruta para corregir; no toca datos del ERP.',
                'domain' => self::DOMAIN,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'spec' => ['type' => 'object', 'description' => 'Especificación beply.document/v1 completa'],
                        'document_id' => $documentId,
                        'kind' => ['type' => 'string', 'enum' => self::DOCUMENT_KINDS],
                        'doc_type' => ['type' => 'string', 'maxLength' => 60, 'description' => 'Tipo de documento (contrato, propuesta, carta, acta…): aplica su estilo si existe'],
                        'conversation_id' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{1,64}$'],
                    ],
                    'required' => ['spec'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => false],
                'policy' => $policy('autonomous'),
            ],
            [
                'name' => 'beplypdfstudio.document_append',
                'version' => self::VERSION,
                'description' => 'Añade bloques al FINAL de un documento existente (documentos largos: redacta sección a sección sin reenviar lo ya escrito), dentro de su versión actual. Valida el documento completo y devuelve errores por ruta de los bloques nuevos.',
                'domain' => self::DOMAIN,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'document_id' => $documentId,
                        'blocks' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'object'], 'description' => 'Bloques beply.document/v1 a añadir al final'],
                        'conversation_id' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{1,64}$'],
                    ],
                    'required' => ['document_id', 'blocks'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => false],
                'policy' => $policy('autonomous'),
            ],
            [
                'name' => 'beplypdfstudio.document_style_list',
                'version' => self::VERSION,
                'description' => 'Estilos por tipo de documento (colores, fuente, tamaños, logo sobre el estilo de PDF Studio de la empresa) y las fuentes instaladas.',
                'domain' => self::DOMAIN,
                'inputSchema' => ['type' => 'object', 'additionalProperties' => false],
                'annotations' => $readOnly,
                'policy' => $policy('read_only'),
            ],
            [
                'name' => 'beplypdfstudio.document_style_save',
                'version' => self::VERSION,
                'description' => 'Crea o cambia el estilo de un TIPO de documento (p. ej. «contrato») cuando el usuario pide otros colores, otra fuente u otro tamaño: se guarda en PDF Studio y se aplica a todos los documentos de ese tipo. Con document_id lo aplica también a ese documento. No cambia facturas ni otros formatos de impresión.',
                'domain' => self::DOMAIN,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'doc_type' => ['type' => 'string', 'maxLength' => 60, 'description' => 'Tipo de documento: contrato, propuesta, carta, acta, memoria…'],
                        'label' => ['type' => 'string', 'maxLength' => 80, 'description' => 'Nombre del estilo («Contratos azul corporativo»)'],
                        'color_primary' => ['type' => 'string', 'description' => '#RRGGBB títulos, líneas y cabeceras de tabla'],
                        'color_secondary' => ['type' => 'string', 'description' => '#RRGGBB acento (avisos, citas)'],
                        'color_tertiary' => ['type' => 'string', 'description' => '#RRGGBB fondo de filas alternas y notas'],
                        'color_text' => ['type' => 'string', 'description' => '#RRGGBB texto'],
                        'font_family' => ['type' => 'string', 'description' => 'Una de font_families de document_style_list'],
                        'font_size' => ['type' => 'integer', 'minimum' => self::DOCUMENT_FONT_SIZE[0], 'maximum' => self::DOCUMENT_FONT_SIZE[1]],
                        'title_font_size' => ['type' => 'integer', 'minimum' => self::DOCUMENT_TITLE_FONT_SIZE[0], 'maximum' => self::DOCUMENT_TITLE_FONT_SIZE[1]],
                        'logo_position' => ['type' => 'string', 'enum' => self::POSITIONS],
                        'document_id' => $documentId,
                    ],
                    'required' => ['doc_type'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => true],
                'policy' => $policy('autonomous'),
            ],
            [
                'name' => 'beplypdfstudio.spreadsheet_save',
                'version' => self::VERSION,
                'description' => 'Crea (sin document_id) o reemplaza (con document_id, versión siguiente) una hoja de cálculo beply.spreadsheet/v1 con datos YA consultados al ERP: hojas, columnas tipadas (text, number, integer, currency, percent, date) con totales y filas. Se ve en el chat con el estilo de PDF Studio y se descarga en XLSX o CSV; el archivo queda guardado para el usuario. Devuelve errores por celda para corregir.',
                'domain' => self::OFFICE_DOMAIN,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'spec' => ['type' => 'object', 'description' => 'Especificación beply.spreadsheet/v1 completa'],
                        'document_id' => $documentId,
                        'doc_type' => ['type' => 'string', 'maxLength' => 60, 'description' => 'Tipo (p. ej. «listado»): aplica su estilo de PDF Studio si existe'],
                        'file_format' => ['type' => 'string', 'enum' => ['xlsx', 'csv'], 'description' => 'Archivo que se guarda para el usuario (por defecto xlsx)'],
                        'conversation_id' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{1,64}$'],
                    ],
                    'required' => ['spec'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => false],
                'policy' => $policy('autonomous'),
            ],
            [
                'name' => 'beplypdfstudio.presentation_save',
                'version' => self::VERSION,
                'description' => 'Crea (sin document_id) o reemplaza (con document_id, versión siguiente) una presentación beply.presentation/v1 con datos YA consultados al ERP: diapositivas de portada, sección, viñetas, tabla, gráfico (barras, columnas, líneas o tarta) y cifras clave. Se ve en el chat con el estilo de PDF Studio y se descarga en PPTX o PDF; el PPTX queda guardado para el usuario.',
                'domain' => self::OFFICE_DOMAIN,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'spec' => ['type' => 'object', 'description' => 'Especificación beply.presentation/v1 completa'],
                        'document_id' => $documentId,
                        'doc_type' => ['type' => 'string', 'maxLength' => 60, 'description' => 'Tipo (p. ej. «presentación»): aplica su estilo de PDF Studio si existe'],
                        'conversation_id' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{1,64}$'],
                    ],
                    'required' => ['spec'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => false],
                'policy' => $policy('autonomous'),
            ],
        ];

        return array_merge($documents, self::templateTools(), self::bridgeTools());
    }

    public static function execute(string $tool, array $arguments, object $actor, array $context = []): array
    {
        if (isset(self::TEMPLATE_DISPATCH[$tool])) {
            return self::executeTemplateTool($tool, $arguments, $actor, $context);
        }

        if (isset(self::BRIDGE_DISPATCH[$tool])) {
            return self::executeBridgeTool($tool, $arguments, $actor, $context);
        }

        $nick = (string) $actor->nick();
        if ($nick === '') {
            return self::failure('actor', 'actor-required', 'No hay usuario.');
        }

        switch ($tool) {
            case 'beplypdfstudio.document_catalog':
                return self::catalog($nick);

            case 'beplypdfstudio.document_list':
                $kind = $arguments['kind'] ?? null;
                return [
                    'ok' => true,
                    'documents' => array_map([DocumentService::class, 'summary'], self::service()->list($nick, is_string($kind) ? $kind : null, 20)),
                    'mutations_committed' => false,
                ];

            case 'beplypdfstudio.document_get':
                $document = self::service()->find($nick, (int) ($arguments['document_id'] ?? 0));
                if ($document === null) {
                    return self::failure('document_id', 'document-not-found', 'Ese documento no existe o no es tuyo.');
                }
                return [
                    'ok' => true,
                    'document' => DocumentService::summary($document) + ['spec' => $document['spec']],
                    'artifact' => DocumentService::artifact($document),
                    'mutations_committed' => false,
                ];

            case 'beplypdfstudio.document_save':
                return self::save($arguments, $nick);

            case 'beplypdfstudio.spreadsheet_save':
                return self::saveOffice('spreadsheet', $arguments, $nick);

            case 'beplypdfstudio.presentation_save':
                return self::saveOffice('presentation', $arguments, $nick);

            case 'beplypdfstudio.document_style_list':
                return [
                    'ok' => true,
                    'styles' => self::service()->listStyles($nick, self::company($nick)),
                    'font_families' => DocumentStyle::families(),
                    'scope' => self::companyWide($actor) ? 'company' : 'personal',
                    'mutations_committed' => false,
                ];

            case 'beplypdfstudio.document_style_save':
                $documentId = isset($arguments['document_id']) ? (int) $arguments['document_id'] : null;
                [$style, $document, $errors] = self::service()->saveStyle(
                    $nick,
                    self::company($nick),
                    self::companyWide($actor),
                    $arguments['doc_type'] ?? null,
                    $arguments['label'] ?? null,
                    array_intersect_key($arguments, array_flip(['color_primary', 'color_secondary', 'color_tertiary', 'color_text', 'font_family', 'font_size', 'title_font_size', 'logo_position'])),
                    $documentId
                );
                if ($style === null) {
                    return ['ok' => false, 'errors' => $errors, 'mutations_committed' => false];
                }
                return [
                    'ok' => true,
                    'style' => $style,
                    'mutations_committed' => true,
                ] + ($document !== null ? ['document' => DocumentService::summary($document), 'artifact' => DocumentService::artifact($document)] : []);

            case 'beplypdfstudio.document_append':
                $conversationId = isset($arguments['conversation_id']) ? (string) $arguments['conversation_id'] : null;
                [$document, $errors, $warnings] = self::service()->append($nick, (int) ($arguments['document_id'] ?? 0), $arguments['blocks'] ?? null, $conversationId);
                if ($document === null) {
                    return ['ok' => false, 'errors' => $errors, 'mutations_committed' => false];
                }
                return [
                    'ok' => true,
                    'document' => DocumentService::summary($document),
                    'artifact' => DocumentService::artifact($document),
                    'warnings' => $warnings,
                    'mutations_committed' => true,
                ];
        }

        return self::failure('tool', 'unknown-tool', 'Tool desconocida.');
    }

    private static function save(array $arguments, string $nick): array
    {
        $kind = isset($arguments['kind']) && is_string($arguments['kind']) ? $arguments['kind'] : 'document';
        $documentId = isset($arguments['document_id']) ? (int) $arguments['document_id'] : null;
        $conversationId = isset($arguments['conversation_id']) ? (string) $arguments['conversation_id'] : null;

        $docType = isset($arguments['doc_type']) && is_string($arguments['doc_type']) ? $arguments['doc_type'] : null;
        [$document, $errors, $warnings] = self::service()->save($nick, self::company($nick), $arguments['spec'] ?? null, $kind, $documentId, $conversationId, true, $docType);
        if ($document === null) {
            return ['ok' => false, 'errors' => $errors, 'mutations_committed' => false];
        }

        return [
            'ok' => true,
            'document' => DocumentService::summary($document),
            'artifact' => DocumentService::artifact($document),
            'warnings' => $warnings,
            'mutations_committed' => true,
        ];
    }

    /** Hoja de cálculo o presentación: guarda la especificación (versionada) y escribe su archivo para el usuario. */
    private static function saveOffice(string $kind, array $arguments, string $nick): array
    {
        $documentId = isset($arguments['document_id']) ? (int) $arguments['document_id'] : null;
        $conversationId = isset($arguments['conversation_id']) ? (string) $arguments['conversation_id'] : null;
        $docType = isset($arguments['doc_type']) && is_string($arguments['doc_type']) ? $arguments['doc_type'] : null;
        $format = ($arguments['file_format'] ?? 'xlsx') === 'csv' ? 'csv' : 'xlsx';
        $service = self::service();
        [$document, $errors, $warnings] = $service->save($nick, self::company($nick), $arguments['spec'] ?? null, $kind, $documentId, $conversationId, true, $docType);
        if ($document === null) {
            return ['ok' => false, 'errors' => $errors, 'mutations_committed' => false];
        }

        $file = null;
        try {
            $title = (string) $document['title'];
            $branding = DocumentStyle::applyToBranding(self::renderBranding(self::company($nick)), $service->styleFor($document));
            if ($kind === 'presentation') {
                $format = 'pptx';
                $file = self::storeFile(PresentationPptxWriter::render($document['spec'], $branding), DocumentService::filename($title, 'pptx'), PresentationPptxWriter::MIME);
            } elseif ($format === 'csv') {
                $file = self::storeFile(SpreadsheetCsvWriter::render($document['spec'], 0), DocumentService::filename($title, 'csv'), SpreadsheetCsvWriter::MIME);
            } else {
                $file = self::storeFile(SpreadsheetXlsxWriter::render($document['spec'], $branding), DocumentService::filename($title, 'xlsx'), SpreadsheetXlsxWriter::MIME);
            }
        } catch (\Throwable $e) {
            $file = null;
        }
        if ($file === null) {
            $warnings[] = ($kind === 'presentation' ? 'La presentación' : 'La hoja') . ' se guardó, pero no se pudo crear el archivo ' . strtoupper($format) . '; se puede descargar desde el visor.';
        }

        return [
            'ok' => true,
            'document' => DocumentService::summary($document),
            'artifact' => DocumentService::artifact($document),
            'generated_file' => $file,
            'warnings' => $warnings,
            'mutations_committed' => true,
        ];
    }

    /** Marca completa (logo, colores, fuente) para escribir el archivo. */
    public static function renderBranding(?int $idempresa): array
    {
        return isset(self::$factories['render_branding'])
            ? (self::$factories['render_branding'])($idempresa)
            : DocumentBranding::resolve($idempresa);
    }

    /**
     * Guarda los bytes como archivo adjunto del ERP y devuelve su `generated_file`
     * ({idfile, filename, mimetype, path, size}) o null. Al crearse dentro de la
     * petición de /api/3/beply-tools con la clave espejo, BeplyChatAI lo liga al
     * usuario del chat y lo archiva en «Documentos del chat» de Biblioteca.
     */
    private static function storeFile(string $bytes, string $filename, string $mime): ?array
    {
        if (isset(self::$factories['files'])) {
            return (self::$factories['files'])($bytes, $filename, $mime);
        }
        $folder = \FacturaScripts\Core\Tools::folder('MyFiles');
        $temp = 'chat-office-' . bin2hex(random_bytes(6)) . '-' . $filename;
        if (false === file_put_contents($folder . '/' . $temp, $bytes)) {
            return null;
        }
        $class = class_exists('\\FacturaScripts\\Dinamic\\Model\\AttachedFile')
            ? '\\FacturaScripts\\Dinamic\\Model\\AttachedFile'
            : '\\FacturaScripts\\Core\\Model\\AttachedFile';
        $attached = new $class();
        $attached->path = $temp;
        if (false === $attached->save()) {
            @unlink($folder . '/' . $temp);
            return null;
        }
        // Nombre legible y tipo exacto (finfo puede ver un XLSX como application/zip).
        $attached->filename = $filename;
        $attached->mimetype = explode(';', $mime)[0];
        $attached->save();

        return [
            'idfile' => (int) $attached->idfile,
            'filename' => $filename,
            'mimetype' => explode(';', $mime)[0],
            'path' => (string) $attached->path,
            'size' => (int) $attached->size,
        ];
    }

    private static function catalog(string $nick): array
    {
        $branding = isset(self::$factories['branding'])
            ? (self::$factories['branding'])($nick)
            : DocumentBranding::describe(DocumentBranding::resolve(self::company($nick)));

        return [
            'ok' => true,
            'schema' => DocumentSpec::CONTRACT,
            'kinds' => ['document' => 'carta, contrato, propuesta, memoria, acta, informe... (se abre en el panel)', 'audit' => 'informe de auditoría (queda como tarjeta en el mensaje)'],
            'meta_fields' => [
                'subtitle' => 'texto bajo el título',
                'date' => 'AAAA-MM-DD (se escribe «16 de octubre de 2026») o texto libre',
                'place' => 'lugar de la fecha (Valencia)',
                'reference' => 'referencia (Ref.:)',
                'subject' => 'asunto (Asunto:)',
                'recipient' => '{name, lines[≤' . DocumentSpec::MAX_RECIPIENT_LINES . ']} destinatario de una carta',
                'show_company' => 'false oculta los datos de la empresa del membrete (el logo se mantiene)',
                'show_title' => 'false oculta el título grande (p. ej. en una carta con asunto)',
            ],
            'block_types' => [
                ['type' => 'heading', 'fields' => 'text, level 1|2|3'],
                ['type' => 'paragraph', 'fields' => 'text (≤' . DocumentSpec::MAX_TEXT . '), align left|center|right|justify'],
                ['type' => 'list', 'fields' => 'style bullet|number, items[≤' . DocumentSpec::MAX_LIST_ITEMS . ']'],
                ['type' => 'table', 'fields' => 'header[≤' . DocumentSpec::MAX_TABLE_COLUMNS . '], rows[[...]] (≤' . DocumentSpec::MAX_TABLE_ROWS . ' filas), caption'],
                ['type' => 'quote', 'fields' => 'text'],
                ['type' => 'note', 'fields' => 'text, tone info|warning|success, title'],
                ['type' => 'signature', 'fields' => 'name, role, place_date'],
                ['type' => 'spacer', 'fields' => 'size sm|md|lg'],
                ['type' => 'page_break', 'fields' => '(sin campos)'],
            ],
            'inline_markup' => '**negrita** y *cursiva* dentro de text, items y celdas; saltos de línea con \\n. Nada de HTML, enlaces ni estilos: el diseño lo pone el módulo.',
            'limits' => ['blocks' => DocumentSpec::MAX_BLOCKS, 'title' => DocumentSpec::MAX_TITLE, 'total_chars' => DocumentSpec::MAX_TOTAL_CHARS],
            'long_documents' => 'Máximo 10 páginas A4 (≈ ' . DocumentSpec::MAX_TOTAL_CHARS . ' caracteres de texto). Para documentos largos crea el documento con document_save (título, apertura y primeras secciones) y añade el resto página a página con document_append (una o dos páginas por llamada). Una página A4 son unas 450-550 palabras de texto corrido; secciones completas, no esquemas.',
            'design' => self::design($nick),
            'styles' => 'Indica doc_type en document_save (contrato, propuesta, carta…). Si el usuario pide otros colores, otra fuente u otro tamaño, guarda un estilo para ese tipo con document_style_save (con document_id para aplicarlo ya) en vez de cambiar el texto: el diseño siempre lo pone PDF Studio.',
            'branding' => $branding,
            'example' => [
                'schema' => DocumentSpec::CONTRACT,
                'title' => 'Propuesta de mantenimiento anual',
                'meta' => [
                    'date' => date('Y-m-d'),
                    'place' => 'Valencia',
                    'recipient' => ['name' => 'Ferretería Martínez S.L.', 'lines' => ['C/ Mayor 12', '46001 Valencia']],
                    'subject' => 'Propuesta de mantenimiento',
                ],
                'blocks' => [
                    ['type' => 'paragraph', 'text' => 'Estimado Sr. Martínez:'],
                    ['type' => 'paragraph', 'text' => 'Le presentamos nuestra propuesta de **mantenimiento anual**.', 'align' => 'justify'],
                    ['type' => 'heading', 'text' => 'Condiciones', 'level' => 1],
                    ['type' => 'list', 'style' => 'bullet', 'items' => ['Revisión trimestral', 'Atención en 24 h']],
                    ['type' => 'table', 'header' => ['Concepto', 'Importe'], 'rows' => [['Cuota anual', '1.200,00 €']]],
                    ['type' => 'signature', 'name' => 'Ana López', 'role' => 'Dirección comercial'],
                ],
            ],
            'mutations_committed' => false,
        ];
    }

    /** Diseño de PDF Studio que se aplicará (nombre del estilo y del diseño). */
    private static function design(string $nick): array
    {
        try {
            $service = new BeplyPdfRenderService();
            $style = $service->resolveStyle(null, self::company($nick));
            $config = $service->resolveConfig(null, self::company($nick));
        } catch (\Throwable) {
            return ['style' => null, 'layout' => null];
        }

        return [
            'style' => $style !== null ? (string) ($style->nombre ?? '') : null,
            'layout' => $config !== null ? (string) $config->diseno : null,
        ];
    }

    /** Estilos para toda la empresa: administradores y quien gestiona PDF Studio. */
    private static function companyWide(object $actor): bool
    {
        if (method_exists($actor, 'isAdmin') && $actor->isAdmin()) {
            return true;
        }

        return method_exists($actor, 'can') && $actor->can(self::STYLE_ADMIN_PAGE);
    }

    private static function failure(string $path, string $code, string $message): array
    {
        return ['ok' => false, 'errors' => [['path' => $path, 'code' => $code, 'message' => $message]], 'mutations_committed' => false];
    }

    public static function service(): DocumentService
    {
        $store = isset(self::$factories['store']) ? (self::$factories['store'])() : null;

        return new DocumentService($store instanceof DocumentStore ? $store : new ModelDocumentStore());
    }

    /** Empresa del usuario (o la predeterminada) para la marca del documento. */
    public static function company(string $nick): ?int
    {
        if (isset(self::$factories['company'])) {
            return (self::$factories['company'])($nick);
        }
        $user = new \FacturaScripts\Dinamic\Model\User();
        if ($user->load($nick) && false === empty($user->idempresa)) {
            return (int) $user->idempresa;
        }
        $default = \FacturaScripts\Core\Tools::settings('default', 'idempresa');

        return empty($default) ? null : (int) $default;
    }

    // ================================================================== plantillas y formatos

    /** Definiciones de las tools de plantillas: puras, sin base de datos ni otras clases del plugin. */
    private static function templateTools(): array
    {
        $int = static fn(string $key, int $min, ?int $max = null): array => self::prop('integer', $key, ['minimum' => $min] + ($max === null ? [] : ['maximum' => $max]));
        $str = static fn(string $key, int $max, array $extra = []): array => self::prop('string', $key, ['maxLength' => $max] + $extra);
        $enum = static fn(string $key, array $values): array => self::prop('string', $key, ['enum' => $values]);
        $hex = static fn(string $key): array => self::prop('string', $key, ['pattern' => '^#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})$']);
        $bool = static fn(string $key): array => self::prop('boolean', $key);
        $font = static fn(string $key): array => self::prop('integer', $key, ['minimum' => 5, 'maximum' => 40]);
        $margin = static fn(string $key): array => self::prop('integer', $key, ['minimum' => 0, 'maximum' => 80]);

        $templateId = $int('beplypdf-arg-template-id', 1);
        $formatId = $int('beplypdf-arg-format-id', 1);
        $companyId = $int('beplypdf-arg-company-id', 1);
        $limit = $int('beplypdf-arg-limit', 1, 50);
        $offset = $int('beplypdf-arg-offset', 0);
        $text = $str('beplypdf-arg-text', 100);
        $documentType = $enum('beplypdf-arg-document-type', self::DOCUMENT_TYPES);
        $series = $str('beplypdf-arg-series', 10);

        $visibleProps = [];
        foreach (self::VISIBLE_FIELDS as $field) {
            $visibleProps[$field] = $field === 'show_certification_settlement'
                ? self::prop('boolean', 'beplypdf-certification-settlement', [
                    'description' => self::t('beplypdf-arg-certification-settlement-desc'),
                ])
                : $bool(str_replace('_', '-', $field));
        }
        $visible = self::prop('object', 'beplypdf-arg-visible-data', [
            'properties' => $visibleProps,
            'additionalProperties' => false,
            'description' => self::t('beplypdf-arg-visible-data-desc'),
        ]);
        $footerImage = [
            'footer_image_file_id' => $int('footer-image', 1),
            'remove_footer_image' => $bool('beplypdf-arg-remove-footer-image'),
            'footer_image_align' => $enum('footer-image-align', self::POSITIONS),
            'footer_image_width' => $int('footer-image-width', 0, 2000),
        ];
        $thanks = [
            'thanks_title' => $str('thanks-title', 200),
            'thanks_text' => $str('thanks-text', 2000),
        ];
        $templateData = [
            'name' => $str('beplypdf-arg-name', 100, ['minLength' => 1]),
            'paper_size' => $enum('paper', self::PAPERS),
            'orientation' => $enum('orientation', self::ORIENTATIONS),
            'margin_top' => $margin('margin-top'),
            'margin_bottom' => $margin('margin-bottom'),
            'margin_left' => $margin('margin-left'),
            'margin_right' => $margin('margin-right'),
            'logo_file_id' => $int('beplypdf-arg-logo-file-id', 1),
            'remove_logo' => $bool('beplypdf-arg-remove-logo'),
            'logo_size' => $int('logo-size', 1, 1000),
            'logo_position' => $enum('logo-position', self::POSITIONS),
            'color_primary' => $hex('color-primary'),
            'color_secondary' => $hex('color-secondary'),
            'color_tertiary' => $hex('color-tertiary'),
            'color_text' => $hex('color-text'),
            'font_family' => $str('font', 40, ['minLength' => 1]),
            'font_size' => $font('font-size'),
            'title_font_size' => $font('title-font-size'),
            'visible_data' => $visible,
            'footer_text' => $str('footer-text', 2000),
            'footer_align' => $enum('footer-align', self::TEXT_ALIGNS),
            'footer_font_size' => $font('footer-font-size'),
        ] + $footerImage + $thanks + [
            'page_footer_text' => $str('page-footer-text', 200),
            'page_footer_align' => $enum('page-footer-align', self::TEXT_ALIGNS),
            'page_footer_font_size' => $font('page-footer-font-size'),
        ];
        $column = self::prop('object', 'beplypdf-arg-column', [
            'properties' => [
                'field' => $enum('beplypdf-arg-column-field', self::LINE_COLUMNS),
                'align' => $enum('beplypdf-arg-column-align', self::POSITIONS),
                'type' => $enum('beplypdf-arg-column-type', self::COLUMN_TYPES),
                'width' => $int('beplypdf-arg-column-width', 0, 100),
            ],
            'required' => ['field'],
            'additionalProperties' => false,
        ]);
        $formatData = [
            'name' => $str('beplypdf-arg-format-name', 100),
            'title' => $str('beplypdf-arg-format-title', 100),
            'text' => $str('beplypdf-arg-format-text', 5000),
            'document_type' => $enum('beplypdf-arg-document-type-all', array_merge([''], self::DOCUMENT_TYPES)),
            'series' => $str('beplypdf-arg-series', 10),
            'company_id' => $companyId,
            'auto_apply' => $bool('beplypdf-arg-auto-apply'),
            'logo_file_id' => $int('beplypdf-arg-logo-file-id', 1),
            'remove_logo' => $bool('beplypdf-arg-remove-logo'),
        ];

        $admin = [self::PAGE_ADMIN];
        $style = [self::PAGE_STYLE];
        $adminStyle = [self::PAGE_ADMIN, self::PAGE_STYLE];
        $format = [self::PAGE_FORMAT];

        return [
            self::templateRead('beplypdfstudio.list_designs', $admin, []),
            self::templateRead('beplypdfstudio.list_templates', $admin, [
                'company_id' => $companyId,
                'design' => $enum('beplypdf-arg-design', self::DESIGNS),
                'scope' => $enum('beplypdf-arg-scope', ['company', 'format', 'all']),
                'text' => $text, 'limit' => $limit, 'offset' => $offset,
            ]),
            self::templateRead('beplypdfstudio.get_template', $adminStyle, ['template_id' => $templateId], ['template_id']),
            self::templateWrite('beplypdfstudio.apply_design', $adminStyle, [
                'design' => $enum('beplypdf-arg-design', self::DESIGNS),
                'company_id' => $companyId,
            ], ['design']),
            self::templateWrite('beplypdfstudio.duplicate_template', $adminStyle, [
                'template_id' => $templateId,
                'target_company_id' => $int('beplypdf-arg-target-company-id', 1),
                'name' => $str('beplypdf-arg-name', 100, ['minLength' => 1]),
            ], ['template_id', 'target_company_id']),
            self::templateWrite('beplypdfstudio.update_template', $style, ['template_id' => $templateId] + $templateData, ['template_id']),
            self::templateWrite('beplypdfstudio.set_template_columns', $style, [
                'template_id' => $templateId,
                'format_id' => $formatId,
                'columns' => self::prop('array', 'beplypdf-arg-columns', [
                    'items' => $column, 'minItems' => 1, 'maxItems' => count(self::LINE_COLUMNS),
                    'description' => self::t('beplypdf-arg-columns-desc'),
                ]),
            ], ['columns']),
            self::templateWrite('beplypdfstudio.delete_template', $style, ['template_id' => $templateId], ['template_id'], true),
            self::templateRead('beplypdfstudio.list_print_formats', $admin, [
                'document_type' => $enum('beplypdf-arg-document-type-all', array_merge([''], self::DOCUMENT_TYPES)),
                'series' => $series, 'company_id' => $companyId,
                'auto_apply' => $bool('beplypdf-arg-auto-apply'),
                'text' => $text, 'limit' => $limit, 'offset' => $offset,
            ]),
            self::templateRead('beplypdfstudio.get_print_format', [self::PAGE_ADMIN, self::PAGE_FORMAT], ['format_id' => $formatId], ['format_id']),
            self::templateWrite('beplypdfstudio.create_print_format', $format, $formatData),
            self::templateWrite('beplypdfstudio.update_print_format', $format, ['format_id' => $formatId] + $formatData, ['format_id']),
            self::templateWrite('beplypdfstudio.update_print_format_design', $format, [
                'format_id' => $formatId, 'visible_data' => $visible,
            ] + $thanks + $footerImage, ['format_id']),
            self::templateWrite('beplypdfstudio.delete_print_format', $format, ['format_id' => $formatId], ['format_id'], true),
            self::templateRead('beplypdfstudio.get_applicable_format', $admin, [
                'document_type' => $documentType, 'company_id' => $companyId, 'series' => $series,
            ], ['document_type']),
            self::templateFile('beplypdfstudio.preview_template', $adminStyle, [
                'template_id' => $templateId, 'format_id' => $formatId, 'document_type' => $documentType,
            ]),
            self::templateFile('beplypdfstudio.generate_document_pdf', [self::PAGE_CHAT], [
                'document_type' => $documentType,
                'code' => $str('beplypdf-arg-document-code', 50, ['minLength' => 1]),
                'document_id' => $int('beplypdf-arg-document-id', 1),
                'format_id' => $formatId,
                'lang' => self::prop('string', 'beplypdf-arg-lang', ['pattern' => '^[a-z]{2}_[A-Z]{2}$']),
            ], ['document_type']),
        ];
    }

    private static function bridgeTools(): array
    {
        $id = static fn(string $key): array => self::prop('integer', $key, ['minimum' => 1]);
        $text = self::prop('string', 'beplypdf-arg-rich-text', [
            'maxLength' => self::BRIDGE_TEXT_LIMIT,
            'description' => self::t('beplypdf-arg-rich-text-desc'),
        ]);
        $product = ['product_id' => $id('beplypdf-arg-product-id')];
        $document = [
            'document_type' => self::prop('string', 'beplypdf-arg-document-type', ['enum' => self::DOCUMENT_TYPES]),
            'document_id' => $id('beplypdf-arg-document-id'),
        ];
        $sales = $document;
        $sales['document_type']['enum'] = array_values(array_filter(
            self::DOCUMENT_TYPES, static fn(string $type): bool => str_ends_with($type, 'Cliente')
        ));
        $pagination = [
            'limit' => self::prop('integer', 'beplypdf-arg-limit', ['minimum' => 1, 'maximum' => 20, 'default' => 5]),
            'offset' => self::prop('integer', 'beplypdf-arg-offset', ['minimum' => 0]),
        ];
        $schemas = [
            'get_product_pdf_description' => [$product, ['product_id']],
            'update_product_pdf_description' => [$product + ['text' => $text + ['minLength' => 1]], ['product_id', 'text']],
            'get_document_pdf_observations' => [$document, ['document_type', 'document_id']],
            'update_document_pdf_observations' => [$document + ['text' => $text], ['document_type', 'document_id', 'text']],
            'list_sales_pdf_line_descriptions' => [$sales + $pagination, ['document_type', 'document_id']],
            'update_sales_pdf_line_description' => [
                $sales + ['line_id' => $id('beplypdf-arg-line-id'), 'text' => $text],
                ['document_type', 'document_id', 'line_id', 'text'],
            ],
            'list_document_print_attachments' => [$document + $pagination, ['document_type', 'document_id']],
            'set_document_attachment_print' => [
                $document + ['relation_id' => $id('beplypdf-arg-relation-id'), 'print' => self::prop('boolean', 'beplypdf-print-in-document')],
                ['document_type', 'document_id', 'relation_id', 'print'],
            ],
        ];

        $tools = [];
        foreach ($schemas as $suffix => [$properties, $required]) {
            $name = 'beplypdfstudio.' . $suffix;
            [$operation, $permission] = self::BRIDGE_DISPATCH[$name];
            $pages = $operation === 'product' ? [self::PAGE_ADMIN, 'EditProducto'] : [self::PAGE_ADMIN];
            $tool = $permission === 'access'
                ? self::templateRead($name, $pages, $properties, $required)
                : self::templateWrite($name, $pages, $properties, $required);
            $tool['policy']['ownerScope'] = true;
            $tools[] = $tool;
        }
        return $tools;
    }

    private static function executeBridgeTool(string $tool, array $arguments, object $actor, array $context): array
    {
        [$operation, $permission] = self::BRIDGE_DISPATCH[$tool];
        if ($permission === 'update' && (true !== ($context['allow_mutations'] ?? false) || true !== ($context['reviewed'] ?? false))) {
            return self::templateError('beplypdf-tool-error-review-required');
        }

        $user = self::bridgeUser($operation, $permission, $actor);
        if ($user === null) {
            return self::templateError('beplypdf-tool-error-bridge-forbidden');
        }
        return BeplyPdfBridgeToolService::execute($operation, $permission, $user, $arguments);
    }

    private static function bridgeUser(string $operation, string $permission, object $actor): ?\FacturaScripts\Dinamic\Model\User
    {
        $user = self::user($actor);
        if ($user === null || !$user->can(self::PAGE_ADMIN, $permission)
            || ($operation === 'product' && !$user->can('EditProducto', $permission))) {
            return null;
        }
        return $user;
    }

    private static function executeTemplateTool(string $tool, array $arguments, object $actor, array $context): array
    {
        $definition = self::templateDefinition($tool);
        if ($definition === null) {
            return self::templateError('beplypdf-tool-error-unknown');
        }
        [$method, $permission, , $withUser] = self::TEMPLATE_DISPATCH[$tool];
        $mode = $definition['policy']['executionMode'];
        if ($mode === 'review_required' && (empty($context['allow_mutations']) || empty($context['reviewed']))) {
            return self::templateError('beplypdf-tool-error-review-required');
        }
        if ($mode === 'autonomous' && empty($context['allow_mutations'])) {
            return self::templateError('beplypdf-tool-error-review-required');
        }

        $user = self::user($actor);
        if ($user === null) {
            return self::templateError('beplypdf-tool-error-user');
        }
        $pages = $definition['policy']['permissions'];
        if ($tool === 'beplypdfstudio.set_template_columns' && isset($arguments['format_id'])) {
            $pages[] = self::PAGE_FORMAT;
        }
        foreach ($pages as $page) {
            // ChatAPI la exige la puerta de BeplyChatAI (página de otro plugin); el resto, aquí.
            if ($page !== self::PAGE_CHAT && false === $user->can($page, $permission)) {
                return self::templateError('beplypdf-tool-error-forbidden');
            }
        }
        if (isset($arguments['template_id'], $arguments['format_id']) && $tool !== 'beplypdfstudio.list_templates') {
            return self::templateError('beplypdf-tool-error-template-or-format');
        }

        $store = static fn(string $bytes, string $filename, string $mime): ?array => self::storeFile($bytes, $filename, $mime);
        $result = match ($method) {
            'previewTemplate' => BeplyPdfTemplateToolService::previewTemplate($arguments, $store),
            'generateDocumentPdf' => BeplyPdfTemplateToolService::generateDocumentPdf($user, $arguments, $store),
            default => BeplyPdfTemplateToolService::$method($arguments),
        };
        $mutates = $mode !== 'read_only';
        if (false === $result['ok']) {
            return self::templateError((string) $result['error'], $result['params'] ?? [], $result['details'] ?? []);
        }

        $response = ['success' => true, 'data' => $result['data'], 'mutations_committed' => $mutates];
        if (isset($result['file'])) {
            $response['generated_file'] = $result['file'];
            $response['generated_files'] = [$result['file']];
        }
        return $response;
    }

    /**
     * Huella del estado revisado (plantillas y formatos): si cambian entre la propuesta y la
     * confirmación, ChatAI responde 409. Cadena no vacía de ≤128 caracteres.
     */
    public static function reviewFingerprint(string $tool, array $arguments, object $actor): string
    {
        if (isset(self::BRIDGE_DISPATCH[$tool])) {
            [$operation, $permission] = self::BRIDGE_DISPATCH[$tool];
            $user = self::bridgeUser($operation, $permission, $actor);
            return $user === null ? 'unavailable' : BeplyPdfBridgeToolService::fingerprint($operation, $user, $arguments);
        }

        $kind = self::TEMPLATE_DISPATCH[$tool][2] ?? null;
        if ($kind === null || $kind === 'new') {
            return 'new';
        }
        try {
            return BeplyPdfTemplateToolService::fingerprint($kind, $arguments);
        } catch (\Throwable) {
            return 'unavailable';
        }
    }

    /** Filas legibles para la tarjeta de confirmación. */
    public static function reviewSummary(string $tool, array $arguments, object $actor): array
    {
        if (isset(self::BRIDGE_DISPATCH[$tool])) {
            [$operation, $permission] = self::BRIDGE_DISPATCH[$tool];
            $user = self::bridgeUser($operation, $permission, $actor);
            $rows = [];
            if ($user !== null) {
                foreach (BeplyPdfBridgeToolService::reviewTarget($operation, $user, $arguments) as $label => $value) {
                    $rows[] = ['label' => self::t($label), 'value' => $value];
                }
            }
            return $rows;
        }
        if (false === isset(self::TEMPLATE_DISPATCH[$tool])) {
            return [];
        }
        $rows = [];
        foreach (BeplyPdfTemplateToolService::summary($arguments) as [$label, $value]) {
            $rows[] = ['label' => self::t('beplypdf-tool-summary-' . $label), 'value' => $value];
        }
        return $rows;
    }

    private static function templateDefinition(string $tool): ?array
    {
        foreach (self::templateTools() as $definition) {
            if ($definition['name'] === $tool) {
                return $definition;
            }
        }
        return null;
    }

    private static function user(object $actor): ?\FacturaScripts\Dinamic\Model\User
    {
        $nick = method_exists($actor, 'nick') ? trim((string) $actor->nick()) : '';
        if ($nick === '') {
            return null;
        }
        if (method_exists($actor, 'user')) {
            $actorUser = $actor->user();
            if ($actorUser instanceof \FacturaScripts\Dinamic\Model\User) {
                return ($actorUser->enabled && trim((string) ($actorUser->nick ?? '')) === $nick) ? $actorUser : null;
            }
        }
        $user = new \FacturaScripts\Dinamic\Model\User();
        return $user->load($nick) && $user->enabled ? $user : null;
    }

    private static function templateError(string $key, array $params = [], array $details = []): array
    {
        $result = ['success' => false, 'error' => $key, 'message' => self::t($key, $params), 'mutations_committed' => false];
        if ($details !== []) {
            $result['details'] = $details;
        }
        return $result;
    }

    private static function prop(string $type, string $titleKey, array $extra = []): array
    {
        return ['type' => $type, 'title' => self::t($titleKey)] + $extra;
    }

    private static function templateRead(string $name, array $pages, array $props, array $required = []): array
    {
        return self::templateTool($name, $pages, $props, $required, 'read_only',
            ['readOnly' => true, 'destructive' => false, 'idempotent' => true]);
    }

    private static function templateWrite(string $name, array $pages, array $props, array $required = [], bool $destructive = false): array
    {
        return self::templateTool($name, $pages, $props, $required, 'review_required',
            ['readOnly' => false, 'destructive' => $destructive, 'idempotent' => false]);
    }

    /** Genera un PDF y lo guarda para el usuario: no toca datos del ERP (autónoma, no destructiva). */
    private static function templateFile(string $name, array $pages, array $props, array $required = []): array
    {
        return self::templateTool($name, $pages, $props, $required, 'autonomous',
            ['readOnly' => false, 'destructive' => false, 'idempotent' => false]);
    }

    private static function templateTool(string $name, array $pages, array $props, array $required, string $mode, array $annotations): array
    {
        $schema = ['type' => 'object', 'properties' => $props, 'additionalProperties' => false];
        if ($required !== []) {
            $schema['required'] = $required;
        }
        return [
            'name' => $name,
            'version' => in_array($name, ['beplypdfstudio.update_template', 'beplypdfstudio.update_print_format_design'], true)
                ? '1.1.0' : self::TEMPLATE_VERSION,
            'description' => self::t('beplypdf-tool-' . str_replace('_', '-', substr($name, strlen('beplypdfstudio.')))),
            'domain' => self::TEMPLATE_DOMAIN,
            'inputSchema' => $schema,
            'annotations' => $annotations,
            'policy' => [
                'executionMode' => $mode,
                'permissions' => $pages,
                'humanReviewRequired' => $mode === 'review_required',
            ],
        ];
    }

    /** Traducción con el core si está cargado; si no, el texto de Translation/es_ES.json. */
    public static function t(string $key, array $params = []): string
    {
        if (class_exists(\FacturaScripts\Core\Tools::class) && method_exists(\FacturaScripts\Core\Tools::class, 'lang')
            && defined('FS_FOLDER') && is_dir(FS_FOLDER . '/Dinamic')) {
            try {
                $text = \FacturaScripts\Core\Tools::lang()->trans($key, $params);
                if ($text !== $key) {
                    return $text;
                }
            } catch (\Throwable) {
                // sin idioma cargado: es_ES.json
            }
        }
        if (self::$fallback === null) {
            $json = @file_get_contents(dirname(__DIR__) . '/Translation/es_ES.json');
            self::$fallback = is_string($json) ? (array) json_decode($json, true) : [];
        }
        return strtr((string) (self::$fallback[$key] ?? $key), $params);
    }
}
