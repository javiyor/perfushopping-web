<?php
declare(strict_types=1);

namespace Perfushopping\Web\Admin;

use Perfushopping\Web\Repo\StockRepo;
use Perfushopping\Web\Service\AdminAuthService;
use Perfushopping\Web\Support\Csrf;
use Perfushopping\Web\Support\Response;
use Perfushopping\Web\Support\View;

final class StockController
{
    public function index(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');

        $repo = new StockRepo();
        $q = trim((string)($_GET['q'] ?? ''));
        $codepar = (int)($_GET['codepar'] ?? 0);
        $stockFilter = trim((string)($_GET['stock'] ?? ''));
        $codrub = (int)($_GET['codrub'] ?? 0);
        $codsub = (int)($_GET['codsub'] ?? 0);
        $codprove = trim((string)($_GET['codprove'] ?? ''));
        $desde = trim((string)($_GET['desde'] ?? ''));
        $hasta = trim((string)($_GET['hasta'] ?? ''));
        $iddepo = (int)($_GET['iddepo'] ?? 0);
        $enweb = trim((string)($_GET['enweb'] ?? ''));
        if (!in_array($enweb, ['', '1', '0'], true)) $enweb = '';
        $discontinuados = trim((string)($_GET['discontinuados'] ?? ''));
        if (!in_array($discontinuados, ['', '1', '0'], true)) $discontinuados = '';
        if ($desde === '') $desde = date('Y-m-01');
        if ($hasta === '') $hasta = date('Y-m-d');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPageOptions = [50, 80, 100, 200, 300, 500];
        $requestedPerPage = (int)($_GET['per_page'] ?? 500);
        $perPage = in_array($requestedPerPage, $perPageOptions, true) ? $requestedPerPage : 500;
        $total = $repo->contarStock($q, $codepar, $stockFilter, $codrub, $codsub, $codprove, $iddepo ?: null, $desde, $hasta, $enweb === '' ? null : $enweb, $discontinuados === '' ? null : $discontinuados);
        $lastPage = max(1, (int)ceil($total / $perPage));
        $page = min($page, $lastPage);
        $list = $repo->listarStock($q, $codepar, $stockFilter, $codrub, $codsub, $codprove, $perPage, $iddepo ?: null, $desde, $hasta, $page, $enweb === '' ? null : $enweb, $discontinuados === '' ? null : $discontinuados);
        $rubros = $repo->grillaRubros();
        $subrubros = $repo->grillaSubrubros();
        $proveedores = $repo->grillaProveedores();
        $depositos = $repo->grillaDepositos();

        echo View::adminPage('admin/stock/list.php', [
            'adminUser' => $adminUser,
            'list' => $list,
            'enweb' => $enweb,
            'discontinuados' => $discontinuados,
            'q' => $q,
            'codepar' => $codepar,
            'stockFilter' => $stockFilter,
            'codrub' => $codrub,
            'codsub' => $codsub,
            'codprove' => $codprove,
            'iddepo' => $iddepo,
            'desde' => $desde,
            'hasta' => $hasta,
            'page' => $page,
            'perPage' => $perPage,
            'perPageOptions' => $perPageOptions,
            'total' => $total,
            'lastPage' => $lastPage,
            'rubros' => $rubros,
            'subrubros' => $subrubros,
            'proveedores' => $proveedores,
            'depositos' => $depositos,
            'colsMap' => self::STOCK_COLS,
            'colsSel' => $this->stockColsSel(),
            'csrf' => Csrf::token(),
            'pageTitle' => 'Stock',
        ]);
    }

    public function reposicion(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');
        $repo = new StockRepo();
        $depositos = $repo->grillaDepositos();
        $depoARaw = trim((string)($_GET['depo_a'] ?? ''));
        $depoBRaw = trim((string)($_GET['depo_b'] ?? ''));
        $depoA = $depoARaw !== '' && ctype_digit($depoARaw) ? (int)$depoARaw : null;
        $depoB = $depoBRaw !== '' && ctype_digit($depoBRaw) ? (int)$depoBRaw : null;
        $recomendacion = null;
        $error = '';

        if ($depoA !== null && $depoB !== null) {
            try {
                $recomendacion = $repo->recomendacionReposicionPareja($depoA, $depoB);
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }

        echo View::adminPage('admin/stock/reposicion.php', [
            'adminUser' => $adminUser,
            'depositos' => $depositos,
            'depoA' => $depoA,
            'depoB' => $depoB,
            'recomendacion' => $recomendacion,
            'error' => $error,
            'pageTitle' => 'Reposición entre depósitos',
        ]);
    }

    private const STOCK_COLS = [
        'produ' => 'Producto',
        'nomgusto' => 'Variedad',
        'nomdepo' => 'Sucursal',
        'codigo' => 'Código',
        'codscan' => 'Cód. barra',
        'codprodup' => 'Cód. proveedor',
        'nomprovee' => 'Proveedor',
        'nomsub' => 'Marca',
        'nomrub' => 'Categoría',
        'precio' => 'Precio',
        'precomp' => 'Costo',
        'stock_deposito' => 'Stock',
        'total_vendido' => 'Ventas',
    ];

    private const STOCK_COLS_DEFAULT = ['produ', 'nomgusto', 'codigo', 'stock_deposito'];

    /** Columnas pedidas por GET (cols[]) validadas; por defecto producto, variedad, código y stock. */
    private function stockColsSel(): array
    {
        $cols = $_GET['cols'] ?? null;
        if (!is_array($cols)) {
            $cols = ($cols === null || $cols === '') ? [] : [(string)$cols];
        }
        $cols = array_values(array_intersect(array_map('strval', $cols), array_keys(self::STOCK_COLS)));
        return $cols !== [] ? $cols : self::STOCK_COLS_DEFAULT;
    }

    private function stockColValor(array $p, string $key): string
    {
        switch ($key) {
            case 'codigo':
                return (string)(($p['codscan'] ?? '') !== '' ? $p['codscan'] : ($p['codprodu'] ?? ''));
            case 'precio':
            case 'precomp':
                return number_format((float)($p[$key] ?? 0), 2, ',', '.');
            case 'stock_deposito':
            case 'total_vendido':
                return (string)(int)($p[$key] ?? 0);
            default:
                return (string)($p[$key] ?? '');
        }
    }

    /** [headers, rows] listos para Excel e impresión según las columnas elegidas. */
    private function stockExportData(array $list, array $cols): array
    {
        $headers = [];
        foreach ($cols as $c) {
            $headers[] = self::STOCK_COLS[$c];
        }
        $rows = [];
        foreach ($list as $p) {
            $row = [];
            foreach ($cols as $c) {
                $row[] = $this->stockColValor($p, $c);
            }
            $rows[] = $row;
        }
        return [$headers, $rows];
    }

    /** Trae TODAS las filas del listado con los filtros actuales (paginando de a 200). */
    private function stockFiltradoCompleto(StockRepo $repo, string $q, int $codepar, string $stockFilter, int $codrub, int $codsub, string $codprove, ?int $iddepo, string $desde, string $hasta, ?string $enweb, ?string $discontinuados): array
    {
        $todo = [];
        $page = 1;
        do {
            $rows = $repo->listarStock($q, $codepar, $stockFilter, $codrub, $codsub, $codprove, 200, $iddepo, $desde, $hasta, $page, $enweb, $discontinuados);
            foreach ($rows as $r) {
                $todo[] = $r;
            }
            $page++;
        } while (count($rows) === 200);
        return $todo;
    }

    public function imprimir(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');

        $repo = new StockRepo();
        $q = trim((string)($_GET['q'] ?? ''));
        $codepar = (int)($_GET['codepar'] ?? 0);
        $stockFilter = trim((string)($_GET['stock'] ?? ''));
        $codrub = (int)($_GET['codrub'] ?? 0);
        $codsub = (int)($_GET['codsub'] ?? 0);
        $codprove = trim((string)($_GET['codprove'] ?? ''));
        $desde = trim((string)($_GET['desde'] ?? ''));
        $hasta = trim((string)($_GET['hasta'] ?? ''));
        $iddepo = (int)($_GET['iddepo'] ?? 0);
        $enweb = trim((string)($_GET['enweb'] ?? ''));
        if (!in_array($enweb, ['', '1', '0'], true)) $enweb = '';
        $discontinuados = trim((string)($_GET['discontinuados'] ?? ''));
        if (!in_array($discontinuados, ['', '1', '0'], true)) $discontinuados = '';
        if ($desde === '') $desde = date('Y-m-01');
        if ($hasta === '') $hasta = date('Y-m-d');

        $list = $this->stockFiltradoCompleto($repo, $q, $codepar, $stockFilter, $codrub, $codsub, $codprove, $iddepo ?: null, $desde, $hasta, $enweb === '' ? null : $enweb, $discontinuados === '' ? null : $discontinuados);
        [$expHeaders, $expRows] = $this->stockExportData($list, $this->stockColsSel());

        echo View::adminPage('admin/stock/list_print.php', [
            'adminUser' => $adminUser,
            'list' => $list,
            'expHeaders' => $expHeaders,
            'expRows' => $expRows,
            'q' => $q,
            'codepar' => $codepar,
            'stockFilter' => $stockFilter,
            'codrub' => $codrub,
            'codsub' => $codsub,
            'codprove' => $codprove,
            'iddepo' => $iddepo,
            'desde' => $desde,
            'hasta' => $hasta,
            'discontinuados' => $discontinuados,
            'csrf' => Csrf::token(),
            'pageTitle' => 'Listado de Stock - Imprimir',
        ]);
    }

    public function exportarExcel(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');

        $repo = new StockRepo();
        $q = trim((string)($_GET['q'] ?? ''));
        $codepar = (int)($_GET['codepar'] ?? 0);
        $stockFilter = trim((string)($_GET['stock'] ?? ''));
        $codrub = (int)($_GET['codrub'] ?? 0);
        $codsub = (int)($_GET['codsub'] ?? 0);
        $codprove = trim((string)($_GET['codprove'] ?? ''));
        $desde = trim((string)($_GET['desde'] ?? ''));
        $hasta = trim((string)($_GET['hasta'] ?? ''));
        $iddepo = (int)($_GET['iddepo'] ?? 0);
        $enweb = trim((string)($_GET['enweb'] ?? ''));
        if (!in_array($enweb, ['', '1', '0'], true)) $enweb = '';
        $discontinuados = trim((string)($_GET['discontinuados'] ?? ''));
        if (!in_array($discontinuados, ['', '1', '0'], true)) $discontinuados = '';
        if ($desde === '') $desde = date('Y-m-01');
        if ($hasta === '') $hasta = date('Y-m-d');
        $list = $this->stockFiltradoCompleto($repo, $q, $codepar, $stockFilter, $codrub, $codsub, $codprove, $iddepo ?: null, $desde, $hasta, $enweb === '' ? null : $enweb, $discontinuados === '' ? null : $discontinuados);
        [$expHeaders, $expRows] = $this->stockExportData($list, $this->stockColsSel());

        // Archivo Excel real (SpreadsheetML) con todo lo listado
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="stock.xls"');

        $xml = static function (string $v): string {
            return htmlspecialchars($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
        };
        $cell = static function (string $v) use ($xml): string {
            return '<Cell><Data ss:Type="String">' . $xml($v) . '</Data></Cell>';
        };

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";
        echo '<Worksheet ss:Name="Stock"><Table>' . "\n";
        echo '<Row>';
        foreach ($expHeaders as $h) {
            echo $cell($h);
        }
        echo '</Row>' . "\n";

        foreach ($expRows as $row) {
            echo '<Row>';
            foreach ($row as $v) {
                echo $cell($v);
            }
            echo '</Row>' . "\n";
        }

        echo '</Table></Worksheet></Workbook>';
        exit;
    }

    public function show(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');

        $id = (int)($params['id'] ?? 0);
        $repo = new StockRepo();
        $producto = $repo->productoDetalle($id);
        if (!$producto) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Producto no encontrado.'];
            Response::redirect('/admin/stock');
        }
        $variantes = $repo->variantesConStock($id);
        $stockDepositos = $repo->stockPorDeposito($id);
        $movimientos = $repo->movimientos($id);
        $comprasVentas = $repo->comprasVentasPorDeposito($id);
        $movCompras = $repo->movimientosPorTipo($id, null, 'compra');
        $movVentas = $repo->movimientosPorTipo($id, null, 'venta');

        echo View::adminPage('admin/stock/show.php', [
            'adminUser' => $adminUser,
            'producto' => $producto,
            'variantes' => $variantes,
            'stockDepositos' => $stockDepositos,
            'movimientos' => $movimientos,
            'comprasVentas' => $comprasVentas,
            'movCompras' => $movCompras,
            'movVentas' => $movVentas,
            'csrf' => Csrf::token(),
            'pageTitle' => $producto['produ'] ?? 'Producto',
        ]);
    }

    public function ajuste(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');

        $repo = new StockRepo();
        $depositos = $repo->depositos();
        $esSuperadmin = (string)($adminUser['rol'] ?? '') === 'superadmin';
        $solicitudesPendientes = $esSuperadmin ? $repo->solicitudesAjustePendientes(200) : [];
        $misSolicitudes = $repo->solicitudesAjustePorSolicitante((int)$adminUser['id'], 20);

        $productoId = (int)($params['id'] ?? 0);
        $producto = null;
        $variantes = [];
        $initialAjusteItems = [];
        $grupoEditarId = 0;
        $grupoEditarDesde = 0;
        $grupoEditarHasta = 0;
        $grupoEditarMotivo = '';
        if ($productoId > 0) {
            $producto = $repo->productoDetalle($productoId);
            if ($producto) {
                $variantes = $repo->variantesPorProducto($productoId, true);
                $initialAjusteItems[] = [
                    'idprodu' => (int)$producto['idprodu'],
                    'produ' => (string)($producto['produ'] ?? ''),
                    'codprodu' => (string)($producto['codprodu'] ?? ''),
                    'precio' => (float)($producto['precio'] ?? 0),
                    'stocact' => (int)($producto['stocact'] ?? 0),
                    'variants' => $variantes,
                ];
            }
        }

        $grupoEditarId = (int)($_GET['editar_grupo'] ?? 0);
        if ($grupoEditarId > 0) {
            if (!$esSuperadmin) {
                $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Solo un superadmin puede modificar grupos de ajustes existentes.'];
                Response::redirect('/admin/stock/ajuste');
            }
            $grupoEditar = $repo->ajusteGrupoDetalle($grupoEditarId);
            if (!$grupoEditar || (string)($grupoEditar['tipo'] ?? '') !== 'ajuste') {
                $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Solo se pueden modificar grupos de ajustes manuales.'];
                Response::redirect('/admin/stock/ajuste');
            }
            $initialAjusteItems = [];
            foreach (($grupoEditar['items'] ?? []) as $item) {
                $idprodu = (int)($item['idprodu'] ?? 0);
                $detalle = $repo->productoDetalle($idprodu);
                if ($idprodu <= 0 || !$detalle) continue;
                $idcodgusto = (int)($item['idcodgusto'] ?? 0);
                $variantesItem = $repo->variantesPorProducto($idprodu, true);
                if ($idcodgusto > 0 && !array_filter($variantesItem, static fn(array $v): bool => (int)($v['idcodgusto'] ?? 0) === $idcodgusto)) {
                    if (!empty($item['nomgusto'])) {
                        $variantesItem[] = ['idcodgusto' => $idcodgusto, 'nomgusto' => (string)$item['nomgusto'], 'codscan' => (string)($item['codscan'] ?? '')];
                    }
                }
                $initialAjusteItems[] = [
                    'idprodu' => $idprodu,
                    'idcodgusto' => $idcodgusto,
                    'selected_variant_id' => $idcodgusto,
                    'produ' => (string)($detalle['produ'] ?? $item['produ'] ?? ''),
                    'codprodu' => (string)($detalle['codprodu'] ?? $item['codprodu'] ?? ''),
                    'precio' => (float)($detalle['precio'] ?? 0),
                    'stocact' => (int)($detalle['stocact'] ?? 0),
                    'cantidad' => (int)($item['canti'] ?? 1),
                    'variants' => $variantesItem,
                ];
            }
            $grupoEditarDesde = (int)($grupoEditar['iddepod'] ?? 0);
            $grupoEditarHasta = (int)($grupoEditar['iddepoh'] ?? 0);
            $grupoEditarMotivo = (string)($grupoEditar['motivo'] ?? '');
            $productoId = 0;
            $producto = null;
            $variantes = [];
        }

        // Historial: filtros de fecha y depósito + paginación.
        $fmtFecha = static function ($v): string {
            $v = trim((string)$v);
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        };
        $histDesde = $fmtFecha($_GET['desde'] ?? '');
        $histHasta = $fmtFecha($_GET['hasta'] ?? '');
        if ($histDesde === '' && $histHasta === '') {
            $histDesde = date('Y-m-d', strtotime('-30 days'));
            $histHasta = date('Y-m-d');
        }
        $histDepDesde = (int)($_GET['dep_desde'] ?? 0);
        $histDepHasta = (int)($_GET['dep_hasta'] ?? 0);
        $histPerPage = 30;
        $histTotal = $repo->ajustesGruposCount($histDesde, $histHasta, $histDepDesde, $histDepHasta);
        $histPages = max(1, (int)ceil($histTotal / $histPerPage));
        $histPage = max(1, min($histPages, (int)($_GET['page'] ?? 1)));
        $historialAjustes = $repo->ajustesRecientes(
            $histPerPage,
            $histDesde,
            $histHasta,
            ($histPage - 1) * $histPerPage,
            $histDepDesde,
            $histDepHasta
        );

        echo View::adminPage('admin/stock/ajuste.php', [
            'adminUser' => $adminUser,
            'depositos' => $depositos,
            'producto' => $producto,
            'variantes' => $variantes,
            'initialAjusteItems' => $initialAjusteItems,
            'grupoEditarId' => $grupoEditarId,
            'grupoEditarDesde' => $grupoEditarDesde,
            'grupoEditarHasta' => $grupoEditarHasta,
            'grupoEditarMotivo' => $grupoEditarMotivo,
            'solicitudesPendientes' => $solicitudesPendientes,
            'misSolicitudes' => $misSolicitudes,
            'historialAjustes' => $historialAjustes,
            'histDesde' => $histDesde,
            'histHasta' => $histHasta,
            'histResetUrl' => '/admin/stock/ajuste' . ((int)($params['id'] ?? 0) > 0 ? '/' . (int)$params['id'] : '') . '?' . http_build_query([
                'desde' => date('Y-m-d', strtotime('-30 days')),
                'hasta' => date('Y-m-d'),
            ]),
            'histDepDesde' => $histDepDesde,
            'histDepHasta' => $histDepHasta,
            'histPage' => $histPage,
            'histPages' => $histPages,
            'histTotal' => $histTotal,
            'esSuperadmin' => $esSuperadmin,
            'csrf' => Csrf::token(),
            'pageTitle' => 'Ajuste de stock',
        ]);
    }

    public function storeAjuste(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $iddepodesde = (int)($_POST['iddepodesde'] ?? 0);
        $iddepohasta = (int)($_POST['iddepohasta'] ?? 0);
        $motivo = trim((string)($_POST['motivo'] ?? ''));
        $grupoEditarId = (int)($_POST['grupo_editar_id'] ?? 0);

        $idproduRaw = $_POST['idprodu'] ?? [];
        $idcodgustoRaw = $_POST['idcodgusto'] ?? [];
        $cantidadRaw = $_POST['cantidad'] ?? [];

        $idproduList = is_array($idproduRaw) ? $idproduRaw : [$idproduRaw];
        $idcodgustoList = is_array($idcodgustoRaw) ? $idcodgustoRaw : [$idcodgustoRaw];
        $cantidadList = is_array($cantidadRaw) ? $cantidadRaw : [$cantidadRaw];

        $items = [];
        $max = max(count($idproduList), count($cantidadList), count($idcodgustoList));
        for ($i = 0; $i < $max; $i++) {
            $idprodu = (int)($idproduList[$i] ?? 0);
            $cantidad = (int)($cantidadList[$i] ?? 0);
            $idcodgusto = (int)($idcodgustoList[$i] ?? 0);
            if ($idprodu <= 0 || $cantidad <= 0) {
                continue;
            }
            $items[] = [
                'idprodu' => $idprodu,
                'idcodgusto' => $idcodgusto > 0 ? $idcodgusto : null,
                'cantidad' => $cantidad,
            ];
        }

        if (!$items || $motivo === '' || ($iddepodesde <= 0 && $iddepohasta <= 0)) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Completá todos los campos requeridos.'];
            Response::redirect('/admin/stock/ajuste');
        }

        try {
            $repo = new StockRepo();
            if ($grupoEditarId > 0) {
                if ((string)($adminUser['rol'] ?? '') !== 'superadmin') {
                    $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Solo un superadmin puede modificar grupos de ajustes existentes.'];
                    Response::redirect('/admin/stock/ajuste');
                }
                $repo->editarAjusteGrupo($grupoEditarId, $items, $iddepodesde, $iddepohasta, $motivo, (int)$adminUser['id']);
                $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Se modificó el grupo de ajuste #' . $grupoEditarId . ' y se actualizaron los saldos de stock.'];
                Response::redirect('/admin/stock/ajuste#historialStock');
            }
            $requiereAuth = $repo->requiereAutorizacionAjuste($iddepodesde, $iddepohasta, (string)($adminUser['rol'] ?? ''));

            if ($requiereAuth) {
                $solicitudes = 0;
                foreach ($items as $it) {
                    $repo->crearSolicitudAjuste(
                        (int)$it['idprodu'],
                        $it['idcodgusto'] !== null ? (int)$it['idcodgusto'] : null,
                        $iddepodesde,
                        $iddepohasta,
                        (int)$it['cantidad'],
                        $motivo,
                        (int)$adminUser['id'],
                        (string)($adminUser['nombre'] ?? '')
                    );
                    $solicitudes++;
                }
                $_SESSION['admin_flash'] = ['type' => 'info', 'text' => 'Se enviaron ' . $solicitudes . ' solicitud(es) de autorización.'];
                Response::redirect('/admin/stock/ajuste');
            }

            $lote = [];
            foreach ($items as $it) {
                $lote[] = [
                    'idprodu' => (int)$it['idprodu'],
                    'idcodgusto' => $it['idcodgusto'] !== null ? (int)$it['idcodgusto'] : null,
                    'cantidad' => (int)$it['cantidad'],
                ];
            }
            $cabIds = $repo->registrarAjusteLote($lote, $iddepodesde, $iddepohasta, $motivo, (int)$adminUser['id']);
            $cabIds = array_values(array_filter(array_map('intval', $cabIds)));
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Ajuste de stock registrado. Productos procesados: ' . count($cabIds) . '.'];
            Response::redirect('/admin/stock/ajuste/imprimir?ids=' . implode(',', $cabIds));
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Error al registrar ajuste: ' . $e->getMessage()];
        }

        Response::redirect('/admin/stock/ajuste');
    }

    public function aprobarSolicitudAjuste(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        if ((string)($adminUser['rol'] ?? '') !== 'superadmin') {
            $_SESSION['admin_flash'] = ['type' => 'info', 'text' => 'La solicitud quedó pendiente. Solo un superadmin puede autorizarla.'];
            Response::redirect('/admin/stock/ajuste');
        }

        $solicitudId = (int)($_POST['solicitud_id'] ?? 0);
        if ($solicitudId <= 0) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Solicitud inválida.'];
            Response::redirect('/admin/stock/ajuste');
        }

        try {
            (new StockRepo())->aprobarSolicitudAjuste($solicitudId, (int)$adminUser['id'], (string)($adminUser['nombre'] ?? ''));
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Solicitud aprobada y ajuste aplicado.'];
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'No se pudo aprobar: ' . $e->getMessage()];
        }
        Response::redirect('/admin/stock/ajuste');
    }

    public function aprobarSolicitudesAjuste(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);
        if ((string)($adminUser['rol'] ?? '') !== 'superadmin') {
            $_SESSION['admin_flash'] = ['type' => 'info', 'text' => 'Solo un superadmin puede autorizar las solicitudes.'];
            Response::redirect('/admin/stock/ajuste');
        }

        $rawIds = $_POST['solicitud_ids'] ?? [];
        $ids = is_array($rawIds) ? array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn(int $id): bool => $id > 0))) : [];
        if (!$ids) {
            $_SESSION['admin_flash'] = ['type' => 'warning', 'text' => 'Tildá al menos un artículo para aprobar.'];
            Response::redirect('/admin/stock/ajuste');
        }
        if (count($ids) > 200) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Podés aprobar como máximo 200 solicitudes por vez.'];
            Response::redirect('/admin/stock/ajuste');
        }

        $repo = new StockRepo();
        $aprobadas = 0;
        $fallidas = [];
        foreach ($ids as $id) {
            try {
                $repo->aprobarSolicitudAjuste($id, (int)$adminUser['id'], (string)($adminUser['nombre'] ?? ''));
                $aprobadas++;
            } catch (\Throwable $e) {
                $fallidas[] = '#' . $id . ': ' . $e->getMessage();
            }
        }
        if (!$fallidas) {
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Se aprobaron y aplicaron ' . $aprobadas . ' solicitudes de ajuste.'];
        } else {
            $_SESSION['admin_flash'] = [
                'type' => $aprobadas > 0 ? 'warning' : 'danger',
                'text' => 'Aprobadas: ' . $aprobadas . '. Con error: ' . implode(' · ', $fallidas),
            ];
        }
        Response::redirect('/admin/stock/ajuste');
    }

    public function rechazarSolicitudAjuste(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        if ((string)($adminUser['rol'] ?? '') !== 'superadmin') {
            $_SESSION['admin_flash'] = ['type' => 'info', 'text' => 'La solicitud quedó pendiente. Solo un superadmin puede rechazarla.'];
            Response::redirect('/admin/stock/ajuste');
        }

        $solicitudId = (int)($_POST['solicitud_id'] ?? 0);
        $nota = trim((string)($_POST['nota_rechazo'] ?? ''));
        if ($solicitudId <= 0) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Solicitud inválida.'];
            Response::redirect('/admin/stock/ajuste');
        }
        if ($nota === '') {
            $nota = 'Rechazado por administración.';
        }

        try {
            (new StockRepo())->rechazarSolicitudAjuste($solicitudId, (int)$adminUser['id'], (string)($adminUser['nombre'] ?? ''), $nota);
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Solicitud rechazada.'];
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'No se pudo rechazar: ' . $e->getMessage()];
        }
        Response::redirect('/admin/stock/ajuste');
    }

    public function recalcular(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requireRol('superadmin');
        Csrf::check($_POST['_csrf'] ?? null);

        try {
            $info = (new StockRepo())->recalcular();
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => "Stock recalculado: {$info}"];
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Error: ' . $e->getMessage()];
        }
        Response::redirect('/admin/stock');
    }

public function searchAjusteProductos(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');

        $q = trim((string)($_GET['q'] ?? ''));
        if ($q === '') {
            Response::json([]);
            return;
        }

        $repo = new StockRepo();

        // Priorizar el escaneo exacto: resolver la variedad directamente en gustos.codscan.
        try {
            $productoEscaneado = $repo->productoPorCodscan($q);
            if ($productoEscaneado) {
                Response::json([
                    'products' => [$productoEscaneado],
                    'auto_load' => true,
                    'auto_load_product' => $productoEscaneado,
                ]);
                return;
            }
        } catch (\Throwable $e) {
            error_log('StockController::searchAjusteProductos codscan exacto error: ' . $e->getMessage());
        }

        try {
            $products = $repo->searchProducts($q, 15);
            error_log('StockController::searchAjusteProductos q=' . $q . ' | found=' . count($products) . ' products');
        } catch (\Throwable $e) {
            error_log('StockController::searchAjusteProductos error: ' . $e->getMessage() . ' | Trace: ' . $e->getTraceAsString());
            Response::json(['error' => 'Error al buscar productos: ' . $e->getMessage()], 500);
            return;
        }

        foreach ($products as $i => $p) {
            $variants = $repo->variantesPorProducto((int)$p['idprodu'], true);
            $matchedId = (int)($p['matched_variant_id'] ?? 0);
            if ($matchedId > 0) {
                $hasMatchedVariant = false;
                foreach ($variants as $variant) {
                    if ((int)($variant['idcodgusto'] ?? 0) === $matchedId) {
                        $hasMatchedVariant = true;
                        break;
                    }
                }
                if (!$hasMatchedVariant) {
                    $variants[] = [
                        'idcodgusto' => $matchedId,
                        'nomgusto' => (string)($p['matched_nomgusto'] ?? ''),
                        'codscan' => (string)($p['matched_codscan'] ?? $q),
                        'stockact' => 0,
                    ];
                }
            }
            $products[$i]['variants'] = $variants;
        }

        // Para un código de barras exacto, devolver el producto completo con sus variantes
        // y la variante correspondiente ya marcada para que el formulario la seleccione.
        $autoLoad = false;
        $autoLoadProduct = null;
        if (ctype_digit($q)) {
            foreach ($products as $i => $p) {
                $matchedVariantId = (int)($p['matched_variant_id'] ?? $p['barcode_variant_id'] ?? 0);
                if ($matchedVariantId <= 0) {
                    foreach (($p['variants'] ?? []) as $variant) {
                        if ((string)($variant['codscan'] ?? '') === $q) {
                            $matchedVariantId = (int)($variant['idcodgusto'] ?? 0);
                            break;
                        }
                    }
                }
                $coincideCodbarra = (string)($p['codbarra'] ?? '') === $q;
                if ($matchedVariantId > 0 || $coincideCodbarra) {
                    if ($matchedVariantId > 0) {
                        $products[$i]['matched_variant_id'] = $matchedVariantId;
                    }
                    $autoLoad = true;
                    $autoLoadProduct = $products[$i];
                    break;
                }
            }
        }

        Response::json([
            'products' => $products,
            'auto_load' => $autoLoad,
            'auto_load_product' => $autoLoadProduct
        ]);
    }

public function ajusteVariantes(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');

        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) { Response::json([]); return; }

        $repo = new StockRepo();
        Response::json($repo->variantesPorProducto($id, true));
    }

    public function stockEnDeposito(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');

        $idprodu = (int)($_GET['idprodu'] ?? 0);
        $iddepo = (int)($_GET['iddepo'] ?? 0);
        $idcodgusto = (int)($_GET['idcodgusto'] ?? 0);

        if ($idprodu <= 0 || $iddepo <= 0) {
            Response::json(['stock' => 0]);
            return;
        }

        $repo = new StockRepo();
        $stock = $repo->stockEnDeposito($idprodu, $iddepo, $idcodgusto);
        Response::json(['stock' => $stock]);
    }

    public function toggleDiscont(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $idcodgusto = (int)($_POST['idcodgusto'] ?? 0);
        $discont = isset($_POST['discont']) ? 1 : 0;
        if ($idcodgusto <= 0) {
            Response::json(['ok' => false, 'error' => 'ID inválido']);
            return;
        }

        try {
            (new StockRepo())->setDiscont($idcodgusto, $discont);
            Response::json(['ok' => true]);
        } catch (\Throwable $e) {
            Response::json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function eliminarDiscontinuadas(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requireRol('superadmin');
        Csrf::check($_POST['_csrf'] ?? null);

        $ids = $_POST['ids'] ?? [];
        if (!is_array($ids) || empty($ids)) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Seleccioná variedades discontinuadas para eliminar.'];
            Response::redirect('/admin/stock');
        }

        try {
            $count = (new StockRepo())->eliminarDiscontinuadas($ids);
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => "Variedades eliminadas: {$count}"];
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Error al eliminar: ' . $e->getMessage()];
        }
        Response::redirect('/admin/stock');
    }

    public function imprimirAjuste(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');

        $ids = array_values(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? '')))));
        if (!$ids) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Ajuste inválido.'];
            Response::redirect('/admin/stock/ajuste');
        }

        $repo = new StockRepo();
        $ajustes = [];
        $vistos = [];
        foreach ($ids as $id) {
            $grupo = $repo->grupoDe($id);
            if (isset($vistos[$grupo])) {
                continue;
            }
            $vistos[$grupo] = true;
            $aj = $repo->ajusteGrupoDetalle($grupo);
            if ($aj) {
                $ajustes[] = $aj;
            }
        }
        if (!$ajustes) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Ajuste no encontrado.'];
            Response::redirect('/admin/stock/ajuste');
        }

        $empresa = (new \Perfushopping\Web\Repo\EmpresaRepo())->getDefault();
        $sucursalRepo = new \Perfushopping\Web\Repo\SucursalRepo();
        $sucursal = null;
        if (!empty($auth->getSucursalId())) {
            $sucursal = $sucursalRepo->findById($auth->getSucursalId());
        }

        echo View::render('admin/stock/print_ajuste.php', [
            'empresa' => $empresa,
            'sucursal' => $sucursal,
            'ajustes' => $ajustes,
        ]);
    }

    public function anularAjuste(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $id = (int)($_POST['idcabstock'] ?? 0);
        if ($id <= 0) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Ajuste inválido.'];
            Response::redirect('/admin/stock/ajuste');
        }
        try {
            $nuevos = (new StockRepo())->anularAjuste($id, (int)$adminUser['id']);
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Ajuste #' . $id . ' anulado con movimiento inverso.'];
            Response::redirect('/admin/stock/ajuste/imprimir?ids=' . implode(',', $nuevos));
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'No se pudo anular: ' . $e->getMessage()];
            Response::redirect('/admin/stock/ajuste');
        }
    }
}
