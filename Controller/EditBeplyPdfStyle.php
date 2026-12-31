<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

namespace FacturaScripts\Plugins\BeplyPDFStudio\Controller;

use FacturaScripts\Core\Where;
use FacturaScripts\Core\Lib\ExtendedController\PanelController;
use FacturaScripts\Core\Plugins;
use FacturaScripts\Dinamic\Model\BeplyPdfStyle;
use FacturaScripts\Dinamic\Model\FormatoDocumento;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfBrandingLogoService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfPreviewService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyRichDescriptionAssets;

/**
 * Configurador de un estilo PDF de Beply: pestañas nativas a la izquierda (una EditView
 * por sección) y una pestaña de Vista previa. Todo con componentes nativos del core.
 */
class EditBeplyPdfStyle extends PanelController
{
    /** @var string|null diseño del estilo en edición (para la vista previa) */
    public $previewDesign = null;

    /** @var string URL (con token) del PDF de preview del estilo en edición */
    public $previewUrl = '';

    /** @var string URL (con token) de la miniatura WebP del estilo en edición */
    public $previewImageUrl = '';

    /** @var bool maqueta clásica (sin panel lateral del tema) */
    public $beplyClassicLayout = true;

    /** @var bool indica si este estilo pertenece a un FormatoDocumento concreto */
    public $formatScoped = false;

    /** @var string nombre visible del formato de impresión asociado */
    public $formatScopedName = '';

    /** @var bool true en instalaciones de marca blanca (nunca usar miniaturas estáticas con logo Beply) */
    public $isWhiteLabel = false;

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'admin';
        $data['title'] = 'beplypdf-style';
        $data['icon'] = 'fa-solid fa-sliders';
        $data['showonmenu'] = false;
        return $data;
    }

    public function privateCore(&$response, $user, $permissions)
    {
        $code = $this->request->query('code', '');
        if ($code !== '') {
            $style = new BeplyPdfStyle();
            if ($style->load($code) && !empty($style->idformato)) {
                $this->redirect('EditBeplyPdfFormat?code=' . (int) $style->idformato);
                return;
            }
        }

        parent::privateCore($response, $user, $permissions);
    }

    protected function createViews(): void
    {
        BeplyRichDescriptionAssets::add();
        BeplyRichDescriptionAssets::addPanel();
        $this->beplyClassicLayout = BeplyRichDescriptionAssets::classicLayout();

        $this->setTabsPosition('left');

        $m = 'BeplyPdfStyle';
        $this->addEditView('BpsLogo', $m, 'beplypdf-tab-logo', 'fa-solid fa-image');
        $this->addEditView('BpsColores', $m, 'beplypdf-tab-colors', 'fa-solid fa-palette');
        $this->addEditView('BpsPagina', $m, 'beplypdf-tab-page', 'fa-solid fa-file-lines');
        $this->addEditView('BpsDatos', $m, 'beplypdf-tab-visible-data', 'fa-solid fa-eye');
        // las columnas de líneas se editan como filas (editlist nativo) del modelo hijo
        $this->addEditListView('BpsLineas', 'BeplyPdfColumn', 'beplypdf-tab-lines', 'fa-solid fa-table-list');
        $this->views['BpsLineas']->setInLine(true);
        $this->addEditView('BpsTextos', $m, 'beplypdf-tab-texts', 'fa-solid fa-align-left');
        $this->addEditView('BpsAvanzado', $m, 'beplypdf-tab-advanced', 'fa-solid fa-gear');

        // ficha nativa; la vista previa va en el panel lateral del tema (clásica: columna propia)
        $this->setTemplate('BeplyPdfPanel');

        // botón volver al diseñador (en la primera vista)
        $this->tab('BpsLogo')->addButton([
            'type' => 'link',
            'label' => 'beplypdf-back',
            'icon' => 'fa-solid fa-table-cells-large',
            'color' => 'secondary',
            'action' => 'AdminBeplyPdf',
        ]);

        foreach (['BpsLogo', 'BpsColores', 'BpsPagina', 'BpsDatos', 'BpsLineas', 'BpsTextos', 'BpsAvanzado'] as $viewName) {
            $this->tab($viewName)->addButton([
                'type' => 'link',
                'label' => 'beplypdf-formats',
                'icon' => 'fa-solid fa-print',
                'color' => 'secondary',
                'action' => 'AdminBeplyPdf?activetab=ListBeplyPdfFormatoDocumento',
            ]);
        }
    }

    protected function loadData($viewName, $view): void
    {
        $code = $this->request->query('code', $this->request->input('code', ''));
        if ($code === '') {
            return;
        }

        // la pestaña de líneas es un EditListView del modelo hijo: filtramos por estilo
        if ($viewName === 'BpsLineas') {
            $this->appendExternalLineColumnOptions($view);
            $where = [Where::eq('idstyle', $code)];
            $view->loadData('', $where, ['orden' => 'ASC', 'id' => 'ASC']);
            return;
        }

        $view->loadData($code);
        // The hidden input keeps the stored value, so saving this tab does not change it.
        if (!Plugins::isEnabled('BeplyObras')) {
            $view->disableColumn('show-certification-settlement');
        }

        // En el configurador mostramos PDF: base estatico o personalizado dinamico.
        if ($this->previewDesign === null && $view->model && !empty($view->model->id)) {
            $this->isWhiteLabel = (new BeplyPdfBrandingLogoService())->isWhiteLabel();
            $preview = new BeplyPdfPreviewService();
            $this->previewDesign = $view->model->diseno;
            $this->previewUrl = $preview->pdfUrlForStyle($view->model);
            $this->previewImageUrl = $preview->urlFor($view->model);
            if ($this->isWhiteLabel && $this->previewImageUrl === '' && $this->previewUrl === '') {
                $this->previewImageUrl = $preview->svgDataUriFor($view->model);
            }
            $this->loadFormatScope($view->model);
        }
    }

    private function loadFormatScope(BeplyPdfStyle $style): void
    {
        if ($this->formatScoped || empty($style->idformato)) {
            return;
        }

        $this->formatScoped = true;
        $format = new FormatoDocumento();
        if ($format->load((int) $style->idformato)) {
            $this->formatScopedName = (string) ($format->nombre ?: $format->titulo);
        }
    }

    /**
     * Añade dinámicamente columnas externas disponibles (p. ej. Características de producto/variante)
     * al desplegable de columnas de línea sin ensuciar instalaciones que no tengan esos plugins.
     */
    private function appendExternalLineColumnOptions($view): void
    {
        if (!Plugins::isEnabled('Caracteristicas')) {
            return;
        }
        $resolverClass = '\\FacturaScripts\\Plugins\\Caracteristicas\\Lib\\Pdf\\CaracteristicasLineValueResolver';
        if (!class_exists($resolverClass) || !method_exists($resolverClass, 'availableColumnOptions')) {
            return;
        }
        $column = $view->columnForField('fieldname');
        if ($column === null || !isset($column->widget) || !method_exists($column->widget, 'setValuesFromArray')) {
            return;
        }
        $options = $resolverClass::availableColumnOptions();
        if (empty($options)) {
            return;
        }
        $values = $column->widget->values ?? [];
        foreach ($options as $key => $title) {
            $values[] = ['value' => $key, 'title' => $title];
        }
        $column->widget->setValuesFromArray($values, false, false);
    }
}
