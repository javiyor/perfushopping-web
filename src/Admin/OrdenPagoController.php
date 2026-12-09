<?php
declare(strict_types=1);

namespace Perfushopping\Web\Admin;

use Perfushopping\Web\Infra\Db;
use Perfushopping\Web\Repo\OrdenPagoRepo;
use Perfushopping\Web\Repo\CtaCteProveedorRepo;
use Perfushopping\Web\Repo\ChequeRepo;
use Perfushopping\Web\Repo\BancoCuentaRepo;
use Perfushopping\Web\Service\AdminAuthService;
use Perfushopping\Web\Support\Csrf;
use Perfushopping\Web\Support\Response;
use Perfushopping\Web\Support\View;

final class OrdenPagoController
{
    public function index(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('pagos_proveedores');

        $q = trim((string)($_GET['q'] ?? ''));
        $estado = trim((string)($_GET['estado'] ?? ''));
        $list = (new OrdenPagoRepo())->search($q, $estado);

        echo View::adminPage('admin/ordenes-pago/list.php', [
            'adminUser' => $adminUser,
            'list' => $list,
            'q' => $q,
            'estado' => $estado,
            'csrf' => Csrf::token(),
            'pageTitle' => 'Órdenes de pago',
        ]);
    }

    public function create(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('pagos_proveedores');

        $bancos = (new BancoCuentaRepo())->findAll();
        $chequesTerceros = (new ChequeRepo())->disponiblesTerceros();

        // Prefill desde ctacte de proveedores: /admin/ordenes-pago/nueva?proveedor_id=..&proveedor_nombre=..&monto=..&compra_ids=..
        $proveedorId = (int)($_GET['proveedor_id'] ?? 0) ?: null;
        $proveedorNombre = trim((string)($_GET['proveedor_nombre'] ?? ''));
        $monto = (float)($_GET['monto'] ?? 0);

        $comprobantesLabel = '';
        $compraIds = array_values(array_filter(array_map('intval', explode(',', trim((string)($_GET['compra_ids'] ?? ''))))));
        if ($compraIds) {
            $in = implode(',', $compraIds);
            $rows = \Perfushopping\Web\Infra\Db::pdo()->prepare("SELECT tipo, punto_venta, numero_desde FROM factura_compra WHERE id IN ($in)");
            $rows->execute();
            $labels = [];
            foreach ($rows as $r) {
                $labels[] = (string)($r['tipo'] ?? '') . ' ' . (string)($r['punto_venta'] ?? '') . '-' . (string)($r['numero_desde'] ?? '');
            }
            $comprobantesLabel = implode(', ', $labels);
        }
        $ajusteIds = array_values(array_unique(array_filter(array_map('intval', explode(',', trim((string)($_GET['ajuste_ids'] ?? '')))))));
        if ($proveedorId && $ajusteIds) {
            $in = implode(',', $ajusteIds);
            $st = Db::pdo()->prepare("SELECT id, concepto FROM ctacte_proveedor_movimientos
                WHERE id IN ($in) AND proveedor_id=:p AND tipo='debito' AND origen='ajuste'");
            $st->execute([':p' => $proveedorId]);
            $labels = [];
            foreach ($st->fetchAll() ?: [] as $row) {
                $labels[] = 'Ajuste #' . (int)$row['id'] . ': ' . (string)($row['concepto'] ?? '');
            }
            if ($labels) $comprobantesLabel = trim($comprobantesLabel . ( $comprobantesLabel !== '' ? ' · ' : '') . implode(', ', $labels));
        }

        echo View::adminPage('admin/ordenes-pago/form.php', [
            'adminUser' => $adminUser,
            'orden' => null,
            'pagos' => [],
            'bancos' => $bancos,
            'chequesTerceros' => $chequesTerceros,
            'proveedorId' => $proveedorId,
            'proveedorNombre' => $proveedorNombre,
            'monto' => $monto,
            'comprobantesLabel' => $comprobantesLabel,
            'compraIds' => implode(',', $compraIds),
            'ajusteIds' => implode(',', $ajusteIds),
            'csrf' => Csrf::token(),
            'pageTitle' => 'Nueva orden de pago',
        ]);
    }

    public function store(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('pagos_proveedores');
        Csrf::check($_POST['_csrf'] ?? null);

        $proveedorNombre = trim((string)($_POST['proveedor_nombre'] ?? ''));
        if ($proveedorNombre === '') {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'El proveedor es obligatorio.'];
            Response::redirect('/admin/ordenes-pago/nueva');
        }

        $formasPago = $_POST['forma_pago'] ?? [];
        $montosPago = $_POST['pago_monto_cents'] ?? [];
        if (!is_array($formasPago) || count($formasPago) < 1) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Agregá al menos un medio de pago.'];
            Response::redirect('/admin/ordenes-pago/nueva');
        }

        $repo = new OrdenPagoRepo();
        $chequeRepo = new ChequeRepo();

        $pagos = [];
        $total = 0;
        foreach ($formasPago as $idx => $fp) {
            $fp = trim((string)$fp);
            if ($fp === '') continue;
            $monto = max(0, (int)round(((float)($montosPago[$idx] ?? 0)) * 100));
            if ($monto <= 0) continue;

            $chequeId = null;
            $bancoTransferId = null;
            if ($fp === 'transferencia') {
                $bancoTransferId = (int)($_POST['pago_banco_transfer_id'][$idx] ?? 0);
                if ($bancoTransferId <= 0) {
                    $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Seleccioná el banco propio para debitar la transferencia.'];
                    Response::redirect('/admin/ordenes-pago/nueva');
                }
            }
            if ($fp === 'cheque_propio') {
                $bancoCuentaId = (int)($_POST['pago_banco_cuenta_id'][$idx] ?? 0);
                $fechaVenc = trim((string)($_POST['pago_fecha_vencimiento'][$idx] ?? ''));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaVenc)) {
                    $fechaVenc = null;
                }
                $bancoEmisor = null;
                if ($bancoCuentaId > 0) {
                    $cuentaBanco = (new BancoCuentaRepo())->findById($bancoCuentaId);
                    $bn = trim((string)($cuentaBanco['banco'] ?? ''));
                    if ($bn !== '') $bancoEmisor = $bn;
                }
                $chequeData = [
                    'tipo' => 'propio',
                    'estado' => 'emitido',
                    'banco_emisor' => $bancoEmisor,
                    'numero_cheque' => trim((string)($_POST['pago_numero_cheque'][$idx] ?? '')),
                    'titular' => $proveedorNombre,
                    'monto_cents' => $monto,
                    'fecha_emision' => (string)($_POST['fecha'] ?? date('Y-m-d')),
                    'fecha_vencimiento' => $fechaVenc,
                    'banco_cuenta_id' => $bancoCuentaId ?: null,
                    'concepto' => 'OP a ' . $proveedorNombre,
                ];
                $chequeId = $chequeRepo->create($chequeData, (int)$adminUser['id']);
                $chequeRepo->agregarMovimiento($chequeId, 'emitido', null, null, 'Emitido para OP', (int)$adminUser['id']);
            } elseif ($fp === 'cheque_tercero') {
                $chequeId = (int)($_POST['pago_cheque_tercero_id'][$idx] ?? 0);
                if ($chequeId > 0) {
                    $cheque = $chequeRepo->findById($chequeId);
                    if (!$cheque || $cheque['tipo'] !== 'tercero' || $cheque['estado'] !== 'en_cartera') {
                        $chequeId = null;
                    }
                }
            }

            $pagos[] = [
                'forma_pago' => $fp,
                'cheque_id' => $chequeId,
                'banco_cuenta_id' => $bancoTransferId,
                'monto_cents' => $monto,
            ];
            $total += $monto;
        }

        if (!$pagos) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Agregá al menos un medio de pago con monto válido.'];
            Response::redirect('/admin/ordenes-pago/nueva');
        }

        $codigo = $repo->nextCodigo();
        $id = $repo->create([
            'codigo' => $codigo,
            'proveedor_id' => (int)($_POST['proveedor_id'] ?? 0) ?: null,
            'proveedor_nombre' => $proveedorNombre,
            'fecha' => (string)($_POST['fecha'] ?? date('Y-m-d')),
            'monto_cents' => $total,
            'estado' => 'pagada',
            'concepto' => trim((string)($_POST['concepto'] ?? '')),
        ], $pagos, (int)$adminUser['id']);
        $codigo = (string)($repo->findById($id)['codigo'] ?? $codigo);

        // Marcar como entregados los cheques de terceros usados
        foreach ($formasPago as $idx => $fp) {
            if (trim((string)$fp) !== 'cheque_tercero') {
                continue;
            }
            $chequeId = (int)($_POST['pago_cheque_tercero_id'][$idx] ?? 0);
            if ($chequeId <= 0) {
                continue;
            }
            $cheque = $chequeRepo->findById($chequeId);
            if (!$cheque || $cheque['tipo'] !== 'tercero' || $cheque['estado'] !== 'en_cartera') {
                continue;
            }
            $chequeRepo->updateEstado($chequeId, 'entregado');
            $chequeRepo->agregarMovimiento($chequeId, 'entregado', 'op', $id, 'Entregado en OP ' . $codigo, (int)$adminUser['id']);
        }

        // Debitar las transferencias de sus bancos propios
        $fechaOp = (string)($_POST['fecha'] ?? date('Y-m-d'));
        $bm = new \Perfushopping\Web\Repo\BancoMovimientoRepo();
        foreach ($pagos as $pg) {
            if (($pg['forma_pago'] ?? '') !== 'transferencia' || (int)($pg['banco_cuenta_id'] ?? 0) <= 0) {
                continue;
            }
            try {
                $bm->create(
                    (int)$pg['banco_cuenta_id'],
                    'debito',
                    'orden_pago',
                    $id,
                    'Transferencia OP ' . $codigo . ' a ' . $proveedorNombre,
                    (int)($pg['monto_cents'] ?? 0),
                    $fechaOp,
                    (int)$adminUser['id']
                );
            } catch (\Throwable $e) {
                error_log('BancoMov OP: ' . $e->getMessage());
            }
        }

        // Asignar el pago a las facturas seleccionadas (solo esas se marcan como pagadas)
        $compraIds = array_values(array_filter(array_map('intval', explode(',', trim((string)($_POST['compra_ids'] ?? ''))))));
        $proveedorId = (int)($_POST['proveedor_id'] ?? 0);
        $restante = $total;
        if ($compraIds) {
            $in = implode(',', $compraIds);
            $rows = Db::pdo()->prepare("SELECT id, imp_total, tipo FROM factura_compra
                WHERE id IN ($in) AND idprovee=:p AND COALESCE(estado, '') <> 'anulada'");
            $rows->execute([':p' => $proveedorId]);
            $facturas = [];
            foreach ($rows as $r) {
                if (\Perfushopping\Web\Repo\CompraRepo::esNotaCredito((string)($r['tipo'] ?? ''))) continue;
                $facturas[(int)$r['id']] = (int)round(((float)($r['imp_total'] ?? 0)) * 100);
            }
            $asignaciones = [];
            foreach ($compraIds as $cid) {
                if ($restante <= 0 || !isset($facturas[$cid])) {
                    continue;
                }
                $pendiente = $facturas[$cid] - $repo->totalAsignadoCompra($cid);
                $asignado = min($pendiente, $restante);
                if ($asignado > 0) {
                    $asignaciones[] = ['factura_compra_id' => $cid, 'monto_cents' => $asignado];
                    $restante -= $asignado;
                }
            }
            if ($asignaciones) {
                $repo->asignarCompras($id, $asignaciones);
            }
        }

        $ajusteIds = array_values(array_unique(array_filter(array_map('intval', explode(',', trim((string)($_POST['ajuste_ids'] ?? '')))))));
        if ($proveedorId > 0 && $ajusteIds && $restante > 0) {
            $in = implode(',', $ajusteIds);
            $st = Db::pdo()->prepare("SELECT id, monto_cents FROM ctacte_proveedor_movimientos
                WHERE id IN ($in) AND proveedor_id=:p AND tipo='debito' AND origen='ajuste'");
            $st->execute([':p' => $proveedorId]);
            $ajustes = [];
            foreach ($st->fetchAll() ?: [] as $row) {
                $movementId = (int)$row['id'];
                $pending = max(0, (int)$row['monto_cents'] - $repo->totalAsignadoAjuste($movementId));
                if ($pending <= 0) continue;
                $assigned = min($pending, $restante);
                if ($assigned > 0) {
                    $ajustes[] = ['movimiento_id' => $movementId, 'monto_cents' => $assigned];
                    $restante -= $assigned;
                }
                if ($restante <= 0) break;
            }
            $repo->asignarAjustes($id, $ajustes);
        }

        // Register credit in supplier CTACTE
        try {
            $ctacteRepo = new CtaCteProveedorRepo();
            $ctacteRepo->agregarMovimiento(
                'credito',
                'op',
                $id,
                (int)($_POST['proveedor_id'] ?? 0) ?: null,
                $proveedorNombre,
                $total,
                'Pago OP ' . $codigo,
                (int)$adminUser['id']
            );
        } catch (\Throwable $e) {
            // Log but don't fail
        }

        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => "Orden de pago {$codigo} registrada."];
        Response::redirect('/admin/ordenes-pago/' . $id);
    }

    public function show(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('pagos_proveedores');

        $id = (int)($params['id'] ?? 0);
        $repo = new OrdenPagoRepo();
        $orden = $repo->findById($id);
        if (!$orden) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Orden no encontrada.'];
            Response::redirect('/admin/ordenes-pago');
        }
        $pagos = $repo->pagos($id);

        echo View::adminPage('admin/ordenes-pago/detail.php', [
            'adminUser' => $adminUser,
            'orden' => $orden,
            'pagos' => $pagos,
            'csrf' => Csrf::token(),
            'pageTitle' => 'OP ' . ($orden['codigo'] ?? ''),
        ]);
    }

    public function estado(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('pagos_proveedores');
        Csrf::check($_POST['_csrf'] ?? null);

        $id = (int)($_POST['id'] ?? 0);
        $estado = (string)($_POST['estado'] ?? '');
        if (!in_array($estado, ['pendiente', 'pagada', 'anulada'], true)) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Estado inválido.'];
            Response::redirect('/admin/ordenes-pago');
        }

        $repo = new OrdenPagoRepo();
        $o = $repo->findById($id);
        if (!$o) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Orden no encontrada.'];
            Response::redirect('/admin/ordenes-pago');
        }

        $repo->updateEstado($id, $estado);
        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Estado actualizado a: ' . $estado];
        Response::redirect('/admin/ordenes-pago/' . $id);
    }

    public function delete(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('pagos_proveedores');
        Csrf::check($_POST['_csrf'] ?? null);

        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) Response::redirect('/admin/ordenes-pago');
        try {
            (new CtaCteProveedorRepo())->anularMovimientosPorOrigen('op', $id);
        } catch (\Throwable $e) {
            error_log('ctacte op anular: ' . $e->getMessage());
        }
        (new OrdenPagoRepo())->delete($id);
        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Orden eliminada.'];
        Response::redirect('/admin/ordenes-pago');
    }

    public function searchProveedores(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('pagos_proveedores');

        $q = trim((string)($_GET['q'] ?? ''));
        $results = (new OrdenPagoRepo())->findProveedores($q);
        Response::json($results);
    }

    public function deudaProveedor(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('pagos_proveedores');

        $proveedorId = (int)($_GET['proveedor_id'] ?? 0);
        $proveedorNombre = trim((string)($_GET['proveedor_nombre'] ?? ''));

        $ctacteRepo = new CtaCteProveedorRepo();
        $saldo = $ctacteRepo->saldoActual($proveedorId ?: null);
        $movs = $ctacteRepo->movimientos($proveedorId ?: null, '', 20);

        Response::json(['saldo_cents' => $saldo, 'movimientos' => $movs]);
    }
}
