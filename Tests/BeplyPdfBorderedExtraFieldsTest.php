<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 */

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfConfig;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfConfigValidator;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfDocumentContext;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfDocumentExtensionRegistry;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfDocumentSlot;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfExtraFieldsExtension;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfExtraFieldsService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfLineColumn;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfLineColumnProviderInterface;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Html\BeplyHtmlRenderService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Templates\AbstractBeplyPdfLayout;
use PHPUnit\Framework\TestCase;

final class BeplyPdfBorderedExtraFieldsTest extends TestCase
{
    protected function tearDown(): void
    {
        BeplyPdfDocumentExtensionRegistry::clear();
        BeplyPdfExtraFieldsService::clearCache();
        BeplyPdfExtraFieldsService::resetSkipSeeds();
    }

    public function testBorderedDesignIsRegisteredAndValidates(): void
    {
        $this->assertTrue(in_array('bordered', BeplyPdfConfig::DISENOS, true));
        $this->assertTrue(BeplyHtmlRenderService::handles('bordered'));
        $layout = AbstractBeplyPdfLayout::find('bordered');
        $this->assertTrue($layout !== null);
        $this->assertSame('Recuadros', $layout->name());

        $cfg = $layout->defaultConfig();
        $validator = new BeplyPdfConfigValidator();
        $this->assertSame([], $validator->validate($cfg));
    }

    public function testConfigSupportsExternalColumnKeysCustomLabelsAndSignatureSettings(): void
    {
        $cfg = new BeplyPdfConfig();
        $cfg->diseno = 'bordered';
        $cfg->companyExtraText = 'Nº Intracomunitario ESB-98839616';
        $cfg->headerText = "ESPAÑA E-17 Comunidad Valenciana.\nNº Operador profesional ES17462165";
        $cfg->extraFieldsWidth = 40;
        $cfg->showSignatureBox = true;
        $cfg->signatureBoxText = 'RECIBÍ CONFORME: EL CLIENTE';
        $cfg->signatureBoxHeight = 20;
        $cfg->lineColumns = ['cantidad', 'descripcion', 'caracteristica_1', 'referencia', 'pvpunitario', 'pvptotal'];
        $cfg->lineColumnsAlign = ['left', 'left', 'left', 'left', 'right', 'right'];
        $cfg->lineColumnsType = ['number', 'text', 'text', 'text', 'money', 'money'];
        $cfg->lineColumnsWidth = [10, 34, 18, 12, 13, 13];
        $cfg->lineColumnsLabel = ['', 'Variedad/Clon', '', 'Lote', '', ''];

        $validator = new BeplyPdfConfigValidator();
        $this->assertSame([], $validator->validate($cfg));

        // Round-trip serialization
        $restored = BeplyPdfConfig::fromJson($cfg->toJson());
        $this->assertSame('bordered', $restored->diseno);
        $this->assertSame('Nº Intracomunitario ESB-98839616', $restored->companyExtraText);
        $this->assertTrue($restored->showSignatureBox);
        $this->assertSame('RECIBÍ CONFORME: EL CLIENTE', $restored->signatureBoxText);
        $this->assertSame(40, $restored->extraFieldsWidth);
        $this->assertSame(20, $restored->signatureBoxHeight);
        $this->assertSame($cfg->lineColumns, $restored->lineColumns);
        $this->assertSame($cfg->lineColumnsLabel, $restored->lineColumnsLabel);

        // Reject invalid signature dimensions and invalid external column keys
        $bad = BeplyPdfConfig::fromArray($cfg->toArray());
        $bad->extraFieldsWidth = 5;
        $this->assertContains('dimension-invalida', $validator->validate($bad));

        $badCol = new BeplyPdfConfig();
        $badCol->lineColumns = ['descripcion', 'caracteristica_0'];
        $badCol->lineColumnsAlign = ['left', 'left'];
        $badCol->lineColumnsType = ['text', 'text'];
        $badCol->lineColumnsWidth = [60, 40];
        $this->assertContains('columna-desconocida:caracteristica_0', $validator->validateColumns($badCol));
    }

    public function testBuildGridOrdersRowsColumnsAndSkipsEmptyValues(): void
    {
        $grid = BeplyPdfExtraFieldsService::buildGrid([
            ['titulo' => 'Provincia', 'valor' => '45', 'pos_fila' => 1, 'pos_col' => 1],
            ['titulo' => 'Municipio', 'valor' => '54', 'pos_fila' => 2, 'pos_col' => 1],
            ['titulo' => 'Vacío', 'valor' => '   ', 'pos_fila' => 3, 'pos_col' => 1],
            ['titulo' => 'Superficie', 'valor' => '5.956 M', 'pos_fila' => 4, 'pos_col' => 1],
        ]);

        $this->assertTrue($grid['has_data']);
        $this->assertSame(1, $grid['num_cols']);
        $this->assertCount(3, $grid['rows']);
        $this->assertSame('PROVINCIA', $grid['rows'][0][0]['label']);
        $this->assertSame('45', $grid['rows'][0][0]['value']);
        $this->assertSame('SUPERFICIE', $grid['rows'][2][0]['label']);
        $this->assertSame('5.956 M', $grid['rows'][2][0]['value']);

        $emptyGrid = BeplyPdfExtraFieldsService::buildGrid([
            ['titulo' => 'Provincia', 'valor' => '', 'pos_fila' => 1, 'pos_col' => 1],
        ]);
        $this->assertFalse($emptyGrid['has_data']);
        $this->assertSame([], $emptyGrid['rows']);
    }

    public function testExtraFieldsExtensionSkipsBorderedAndInjectsOnOtherDesigns(): void
    {
        $ext = new BeplyPdfExtraFieldsExtension();
        $model = new class {
            public array $beplyPdfExtraFields = [
                ['titulo' => 'Provincia', 'valor' => '45', 'pos_fila' => 1, 'pos_col' => 1],
            ];
            public function modelClassName(): string { return 'FacturaCliente'; }
        };

        $cfgBordered = new BeplyPdfConfig();
        $cfgBordered->diseno = 'bordered';
        $this->assertSame([], $ext->blocks(new BeplyPdfDocumentContext($cfgBordered, $model)));

        $cfgStandard = new BeplyPdfConfig();
        $cfgStandard->diseno = 'legacy_standard';
        $blocks = $ext->blocks(new BeplyPdfDocumentContext($cfgStandard, $model));
        $this->assertCount(1, $blocks);
        $this->assertSame(BeplyPdfDocumentSlot::TOTALS_BEFORE, $blocks[0]->slot);
        $this->assertStringContainsString('PROVINCIA', $blocks[0]->html);
        $this->assertStringContainsString('45', $blocks[0]->html);
    }

    public function testColumnsMetaPlacesExternalColumnInlineAndAppliesCustomLabels(): void
    {
        if (!method_exists(\FacturaScripts\Core\Tools::class, 'lang')) {
            // Standalone unit runner without full Core Tools::lang()
            $this->assertTrue(BeplyPdfConfig::isExternalLineColumnKey('caracteristica_1'));
            $this->assertTrue(BeplyPdfConfig::isSupportedLineColumn('caracteristica_1'));
            $this->assertFalse(BeplyPdfConfig::isExternalLineColumnKey('caracteristica_0'));
            $this->assertFalse(BeplyPdfConfig::isExternalLineColumnKey('descripcion'));
            return;
        }

        BeplyPdfDocumentExtensionRegistry::addLineColumnProvider(new class implements BeplyPdfLineColumnProviderInterface {
            public function lineColumns(BeplyPdfDocumentContext $context): array
            {
                return [
                    BeplyPdfLineColumn::make(
                        'caracteristica_1',
                        'PATRÓN/CLON',
                        static fn(object $line): string => '140-RU Clon E-30',
                        'left',
                        100,
                        0
                    ),
                ];
            }
        });

        $cfg = new BeplyPdfConfig();
        $cfg->diseno = 'bordered';
        $cfg->lineColumns = ['cantidad', 'descripcion', 'caracteristica_1', 'referencia', 'pvpunitario', 'pvptotal'];
        $cfg->lineColumnsAlign = ['left', 'left', 'left', 'left', 'right', 'right'];
        $cfg->lineColumnsType = ['number', 'text', 'text', 'text', 'money', 'money'];
        $cfg->lineColumnsWidth = [10, 34, 18, 12, 13, 13];
        $cfg->lineColumnsLabel = ['', 'Variedad/Clon', '', 'Lote', '', ''];

        $line = (object) [
            'cantidad' => 1000,
            'descripcion' => 'Injertos Certificados MACABEO Clon E-225',
            'referencia' => 'C25/09',
            'pvpunitario' => 0.70,
            'pvptotal' => 700.00,
        ];
        $model = new class($line) {
            public function __construct(private object $line) {}
            public function modelClassName(): string { return 'FacturaCliente'; }
            public function getLines(): array { return [$this->line]; }
        };

        $svc = new BeplyHtmlRenderService();
        $ref = new \ReflectionMethod($svc, 'columnsMeta');
        $cols = $ref->invoke($svc, $cfg, new BeplyPdfDocumentContext($cfg, $model), [$line], 'EUR');

        $keys = array_column($cols, 'key');
        $this->assertSame(['cantidad', 'descripcion', 'caracteristica_1', 'referencia', 'pvpunitario', 'pvptotal'], $keys);
        $this->assertSame('Variedad/Clon', $cols[1]['label']);
        $this->assertSame('PATRÓN/CLON', $cols[2]['label']);
        $this->assertTrue((bool) $cols[2]['external']);
        $this->assertSame('Lote', $cols[3]['label']);
    }

    public function testBorderedTemplateIncludesEveryRequiredSlotAndApiExcludesExtraFieldModels(): void
    {
        $root = dirname(__DIR__);
        $tpl = (string) file_get_contents($root . '/Templates/html/bordered.html.twig');
        foreach (BeplyPdfDocumentSlot::templateSlots() as $slot) {
            $constName = array_search($slot, (new \ReflectionClass(BeplyPdfDocumentSlot::class))->getConstants(), true);
            if ($constName === 'FISCAL_FOOTER') {
                $this->assertStringContainsString('_fiscal-landscape-columns-close.html.twig', $tpl);
            } else {
                $this->assertStringContainsString('slots.' . $constName, $tpl, 'Missing slot ' . $constName);
            }
        }

        $init = (string) file_get_contents($root . '/Init.php');
        foreach ([
            'BeplyPdfExtraFieldMaster',
            'BeplyPdfExtraFieldPresupuesto',
            'BeplyPdfExtraFieldPedido',
            'BeplyPdfExtraFieldAlbaran',
            'BeplyPdfExtraFieldFactura',
        ] as $modelName) {
            $this->assertStringContainsString("excludeModel('{$modelName}')", $init);
        }
    }
}
