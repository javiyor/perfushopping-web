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

    public function edit(array $params): void
    {
        $adminUser = (new AdminAuthService())->requirePermiso('pagos_proveedores');
        $id = (int)($params['id'] ?? 0);
        $repo = new OrdenPagoRepo();
        $orden = $id > 0 ? $repo->findById($id) : null;
        if (!$orden || ($orden['estado'] ?? '') === 'anulada') {
            $_SESSION['admin_flash'] = ['type' => 'warning', 'text' => 'No se encontró una orden editable.'];
            Response::redirect('/admin/ordenes-pago');
        }

        $pagos = $repo->pagos($id);
        $chequesRepo = new ChequeRepo();
        $chequesTerceros = $chequesRepo->disponiblesTerceros();
        $tercerosIncluidos = array_fill_keys(array_map('intval', array_column($chequesTerceros, 'id')), true);
        $pagosFormulario = [];
        foreach ($pagos as $pago) {
            $chequeId = (int)($pago['cheque_id'] ?? 0);
            if (($pago['forma_pago'] ?? '') === 'cheque_tercero' && $chequeId > 0 && !isset($tercerosIncluidos[$chequeId])) {
                $cheque = $chequesRepo->findById($chequeId);
                if ($cheque && ($cheque['tipo'] ?? '') === 'tercero') {
                    $chequesTerceros[] = $cheque;
                    $tercerosIncluidos[$chequeId] = true;
                }
            }
            $pagosFormulario[] = [
                'forma_pago' => (string)($pago['forma_pago'] ?? 'efectivo'),
                'monto' => number_format((int)($pago['monto_cents'] ?? 0) / 100, 2, '.', ''),
                'banco_cuenta_id' => (int)($pago['banco_cuenta_id'] ?? 0),
                'cheque_id' => $chequeId,
                'cheque_banco_cuenta_id' => (int)($pago['cheque_banco_cuenta_id'] ?? 0),
                'numero_cheque' => (string)($pago['numero_cheque'] ?? ''),
                'cheque_fecha_vencimiento' => substr((string)($pago['cheque_fecha_vencimiento'] ?? ''), 0, 10),
            ];
        }
        $comprasAsignadas = $repo->asignacionesCompras($id);
        $ajustesAsignados = $repo->asignacionesAjustes($id);

        echo View::adminPage('admin/ordenes-pago/form.php', [
            'adminUser' => $adminUser,
            'orden' => $orden,
            'pagos' => $pagos,
            'pagosFormulario' => $pagosFormulario,
            'bancos' => (new BancoCuentaRepo())->findAll(false),
            'chequesTerceros' => $chequesTerceros,
            'proveedorId' => (int)($orden['proveedor_id'] ?? 0),
            'proveedorNombre' => (string)($orden['proveedor_nombre'] ?? ''),
            'monto' => (int)($orden['monto_cents'] ?? 0) / 100,
            'comprobantesLabel' => '',
            'compraIds' => implode(',', array_map(static fn(array $a): int => (int)$a['factura_compra_id'], $comprasAsignadas)),
            'ajusteIds' => implode(',', array_map(static fn(array $a): int => (int)$a['movimiento_id'], $ajustesAsignados)),
            'csrf' => Csrf::token(),
            'pageTitle' => 'Editar OP ' . ($orden['codigo'] ?? ''),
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
            $ctaCteProveedorRepo = new CtaCteProveedorRepo();
            foreach ($compraIds as $cid) {
                if ($restante <= 0 || !isset($facturas[$cid])) {
                    continue;
                }
                $pendiente = max(0, $facturas[$cid]
                    - $repo->totalAsignadoCompra($cid)
                    - $ctaCteProveedorRepo->creditosAplicadosCompra($cid, $proveedorId));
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

    public function update(array $params): void
    {
        $adminUser = (new AdminAuthService())->requirePermiso('pagos_proveedores');
        Csrf::check($_POST['_csrf'] ?? null);
        $id = (int)($_POST['id'] ?? 0);
        $repo = new OrdenPagoRepo();
        $orden = $id > 0 ? $repo->findById($id) : null;
        if (!$orden || ($orden['estado'] ?? '') === 'anulada') {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'No se encontró una orden editable.'];
            Response::redirect('/admin/ordenes-pago');
            return;
        }
        $back = '/admin/ordenes-pago/' . $id . '/editar';
        $fallar = static function (string $text) use ($back): void {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => $text];
            Response::redirect($back);
        };

        $proveedorNombre = trim((string)($_POST['proveedor_nombre'] ?? ''));
        $proveedorId = (int)($_POST['proveedor_id'] ?? 0) ?: null;
        $fecha = trim((string)($_POST['fecha'] ?? ''));
        $concepto = trim((string)($_POST['concepto'] ?? ''));
        if ($proveedorNombre === '' || !$this->fechaValida($fecha)) {
            $fallar('Completá un proveedor y una fecha válida.');
            return;
        }
        if ($proveedorId !== null) {
            $stProv = Db::pdo()->prepare('SELECT razon FROM proveedo WHERE idprovee=:id LIMIT 1');
            $stProv->execute([':id' => $proveedorId]);
            if ($stProv->fetchColumn() === false) {
                $fallar('El proveedor seleccionado no existe.');
                return;
            }
        }

        $formas = $_POST['forma_pago'] ?? [];
        $montos = $_POST['pago_monto_cents'] ?? [];
        if (!is_array($formas) || !is_array($montos) || !$formas) {
            $fallar('Agregá al menos un medio de pago.');
            return;
        }

        $oldPagos = $repo->pagos($id);
        $oldOwnCheques = [];
        $oldThirdCheques = [];
        foreach ($oldPagos as $oldPago) {
            $oldChequeId = (int)($oldPago['cheque_id'] ?? 0);
            if ($oldChequeId <= 0) continue;
            if (($oldPago['forma_pago'] ?? '') === 'cheque_propio') $oldOwnCheques[$oldChequeId] = $oldPago;
            if (($oldPago['forma_pago'] ?? '') === 'cheque_tercero') $oldThirdCheques[$oldChequeId] = $oldPago;
        }

        $chequeRepo = new ChequeRepo();
        $bancoRepo = new BancoCuentaRepo();
        $pagos = [];
        $totalCents = 0;
        $ownChequeIds = [];
        $thirdChequeIds = [];
        $validForms = ['efectivo', 'transferencia', 'cheque_propio', 'cheque_tercero'];
        foreach ($formas as $idx => $forma) {
            $forma = trim((string)$forma);
            $rawMonto = str_replace(',', '.', trim((string)($montos[$idx] ?? '')));
            if (!in_array($forma, $validForms, true) || $rawMonto === '' || !is_numeric($rawMonto)) {
                $fallar('Revisá las formas de pago y sus importes.');
                return;
            }
            $montoCents = (int)round((float)$rawMonto * 100);
            if ($montoCents <= 0) {
                $fallar('Cada medio de pago debe tener un importe mayor a cero.');
                return;
            }

            $pago = ['forma_pago' => $forma, 'monto_cents' => $montoCents, 'cheque_id' => null, 'banco_cuenta_id' => null];
            if ($forma === 'transferencia') {
                $bankId = (int)($_POST['pago_banco_transfer_id'][$idx] ?? 0);
                if ($bankId <= 0 || !$bancoRepo->findById($bankId)) {
                    $fallar('Seleccioná una cuenta bancaria válida para cada transferencia.');
                    return;
                }
                $pago['banco_cuenta_id'] = $bankId;
            } elseif ($forma === 'cheque_propio') {
                $bankId = (int)($_POST['pago_banco_cuenta_id'][$idx] ?? 0);
                if ($bankId > 0 && !$bancoRepo->findById($bankId)) {
                    $fallar('La cuenta bancaria del cheque propio no existe.');
                    return;
                }
                $oldChequeId = (int)($_POST['pago_cheque_propio_id'][$idx] ?? 0);
                $chequeLocked = false;
                if ($oldChequeId > 0) {
                    if (!isset($oldOwnCheques[$oldChequeId]) || isset($ownChequeIds[$oldChequeId])) {
                        $fallar('La selección de cheques propios no es válida.');
                        return;
                    }
                    $ownChequeIds[$oldChequeId] = true;
                    $cheque = $chequeRepo->findById($oldChequeId);
                    if (!$cheque || ($cheque['tipo'] ?? '') !== 'propio') {
                        $fallar('No se encontró el cheque propio asociado a la orden.');
                        return;
                    }
                    $chequeLocked = ($cheque['estado'] ?? '') !== 'emitido';
                }
                $vencimiento = trim((string)($_POST['pago_fecha_vencimiento'][$idx] ?? ''));
                if ($vencimiento !== '' && !$this->fechaValida($vencimiento)) {
                    $fallar('La fecha de vencimiento del cheque no es válida.');
                    return;
                }
                $pago['cheque_id'] = $oldChequeId ?: null;
                $pago['cheque_data'] = [
                    'banco_cuenta_id' => $bankId ?: null,
                    'numero_cheque' => trim((string)($_POST['pago_numero_cheque'][$idx] ?? '')),
                    'fecha_vencimiento' => $vencimiento !== '' ? $vencimiento : null,
                    'locked' => $chequeLocked,
                ];
                if ($chequeLocked) {
                    $actual = $chequeRepo->findById($oldChequeId);
                    if ((int)($actual['monto_cents'] ?? 0) !== $montoCents
                        || (int)($actual['banco_cuenta_id'] ?? 0) !== $bankId
                        || (string)($actual['numero_cheque'] ?? '') !== $pago['cheque_data']['numero_cheque']
                        || substr((string)($actual['fecha_vencimiento'] ?? ''), 0, 10) !== (string)($pago['cheque_data']['fecha_vencimiento'] ?? '')
                        || substr((string)($actual['fecha_emision'] ?? ''), 0, 10) !== $fecha
                        || (string)($actual['titular'] ?? '') !== $proveedorNombre) {
                        $fallar('El cheque propio ya fue procesado; no se pueden cambiar sus datos o los del titular.');
                        return;
                    }
                }
            } elseif ($forma === 'cheque_tercero') {
                $chequeId = (int)($_POST['pago_cheque_tercero_id'][$idx] ?? 0);
                if ($chequeId <= 0 || isset($thirdChequeIds[$chequeId])) {
                    $fallar('Seleccioná cheques de terceros distintos y válidos.');
                    return;
                }
                $cheque = $chequeRepo->findById($chequeId);
                $eraDeEstaOrden = isset($oldThirdCheques[$chequeId]);
                $estadoCheque = (string)($cheque['estado'] ?? '');
                $chequeReentregar = $eraDeEstaOrden && $estadoCheque === 'en_cartera';
                $chequeLocked = $eraDeEstaOrden && !in_array($estadoCheque, ['entregado', 'en_cartera'], true);
                $estadoValido = $eraDeEstaOrden
                    ? in_array($estadoCheque, ['entregado', 'en_cartera', 'depositado', 'cobrado', 'acreditado', 'compensado'], true)
                    : $estadoCheque === 'en_cartera';
                if (!$cheque || ($cheque['tipo'] ?? '') !== 'tercero' || !$estadoValido
                    || ($chequeLocked && (int)($oldThirdCheques[$chequeId]['monto_cents'] ?? 0) !== $montoCents)) {
                    $fallar('Alguno de los cheques de terceros ya no está disponible para esta orden.');
                    return;
                }
                $thirdChequeIds[$chequeId] = true;
                $pago['cheque_id'] = $chequeId;
                $pago['cheque_locked'] = $chequeLocked;
                $pago['cheque_reentregar'] = $chequeReentregar;
            }
            $pagos[] = $pago;
            $totalCents += $montoCents;
        }
        if (!$pagos) {
            $fallar('Agregá al menos un medio de pago válido.');
            return;
        }

        $comprasAsignadas = $repo->asignacionesCompras($id);
        $ajustesAsignados = $repo->asignacionesAjustes($id);
        $totalAsignado = array_sum(array_map(static fn(array $a): int => (int)$a['monto_cents'], $comprasAsignadas))
            + array_sum(array_map(static fn(array $a): int => (int)$a['monto_cents'], $ajustesAsignados));
        if ($totalCents < $totalAsignado) {
            $fallar('El total no puede ser menor a los importes ya asignados a comprobantes y ajustes.');
            return;
        }
        $providerChanged = (int)($orden['proveedor_id'] ?? 0) !== (int)($proveedorId ?? 0);
        if ($providerChanged && ($comprasAsignadas || $ajustesAsignados)) {
            $newProvider = (int)($proveedorId ?? 0);
            if ($newProvider <= 0) {
                $fallar('No se puede quitar el proveedor porque la orden tiene comprobantes o ajustes asignados.');
                return;
            }
            foreach ($comprasAsignadas as $asignacion) {
                $st = Db::pdo()->prepare('SELECT idprovee FROM factura_compra WHERE id=:id LIMIT 1');
                $st->execute([':id' => (int)$asignacion['factura_compra_id']]);
                if ((int)$st->fetchColumn() !== $newProvider) {
                    $fallar('El proveedor no puede cambiar porque hay comprobantes asignados de otro proveedor.');
                    return;
                }
            }
            foreach ($ajustesAsignados as $asignacion) {
                $st = Db::pdo()->prepare('SELECT proveedor_id FROM ctacte_proveedor_movimientos WHERE id=:id LIMIT 1');
                $st->execute([':id' => (int)$asignacion['movimiento_id']]);
                if ((int)$st->fetchColumn() !== $newProvider) {
                    $fallar('El proveedor no puede cambiar porque hay ajustes asignados de otro proveedor.');
                    return;
                }
            }
        }

        $ctacteRepo = new CtaCteProveedorRepo();
        $creditoAplicado = $ctacteRepo->creditoAplicadoOrdenPago($id);
        if ($totalCents < $creditoAplicado) {
            $fallar('El total no puede ser menor a los créditos de esta orden que ya fueron imputados.');
            return;
        }
        if ($providerChanged && $creditoAplicado > 0) {
            $fallar('No se puede cambiar el proveedor porque ya se imputó un crédito de esta orden.');
            return;
        }

        $thirdToRelease = array_diff_key($oldThirdCheques, $thirdChequeIds);
        foreach ($thirdToRelease as $chequeId => $_) {
            $cheque = $chequeRepo->findById((int)$chequeId);
            if (!$cheque || !in_array(($cheque['estado'] ?? ''), ['entregado', 'en_cartera'], true)) {
                $fallar('No se puede quitar un cheque de terceros que ya fue procesado.');
                return;
            }
        }
        foreach (array_diff_key($oldOwnCheques, $ownChequeIds) as $chequeId => $_) {
            $cheque = $chequeRepo->findById((int)$chequeId);
            if (!$cheque || ($cheque['estado'] ?? '') !== 'emitido') {
                $fallar('No se puede quitar un cheque propio que ya fue procesado.');
                return;
            }
            $st = Db::pdo()->prepare('SELECT COUNT(*) FROM orden_pago_pagos WHERE cheque_id=:id AND orden_pago_id<>:op');
            $st->execute([':id' => (int)$chequeId, ':op' => $id]);
            if ((int)$st->fetchColumn() > 0) {
                $fallar('El cheque propio está asociado a otra orden de pago.');
                return;
            }
        }

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $pagosGuardados = [];
            foreach ($pagos as $pago) {
                $chequeId = (int)($pago['cheque_id'] ?? 0);
                if ($pago['forma_pago'] === 'cheque_propio') {
                    $chequeData = [
                        'tipo' => 'propio',
                        'estado' => 'emitido',
                        'banco_emisor' => null,
                        'numero_cheque' => $pago['cheque_data']['numero_cheque'],
                        'titular' => $proveedorNombre,
                        'monto_cents' => $pago['monto_cents'],
                        'fecha_emision' => $fecha,
                        'fecha_vencimiento' => $pago['cheque_data']['fecha_vencimiento'],
                        'banco_cuenta_id' => $pago['cheque_data']['banco_cuenta_id'],
                        'concepto' => 'OP a ' . $proveedorNombre,
                    ];
                    if ($chequeId > 0 && empty($pago['cheque_data']['locked'])) {
                        $cuentaBanco = (int)($pago['cheque_data']['banco_cuenta_id'] ?? 0) > 0
                            ? $bancoRepo->findById((int)$pago['cheque_data']['banco_cuenta_id']) : null;
                        $chequeData['banco_emisor'] = trim((string)($cuentaBanco['banco'] ?? '')) ?: null;
                        $chequeRepo->updateDatos($chequeId, $chequeData);
                    } else {
                        $cuentaBanco = (int)($pago['cheque_data']['banco_cuenta_id'] ?? 0) > 0
                            ? $bancoRepo->findById((int)$pago['cheque_data']['banco_cuenta_id']) : null;
                        $chequeData['banco_emisor'] = trim((string)($cuentaBanco['banco'] ?? '')) ?: null;
                        $chequeId = $chequeRepo->create($chequeData, (int)$adminUser['id']);
                        $chequeRepo->agregarMovimiento($chequeId, 'emitido', null, null, 'Emitido para OP', (int)$adminUser['id']);
                    }
                } elseif ($pago['forma_pago'] === 'cheque_tercero'
                    && (!isset($oldThirdCheques[$chequeId]) || !empty($pago['cheque_reentregar']))) {
                    $chequeRepo->updateEstado($chequeId, 'entregado');
                    $chequeRepo->agregarMovimiento($chequeId, 'entregado', 'op', $id, 'Entregado en OP ' . ($orden['codigo'] ?? ''), (int)$adminUser['id']);
                }
                $pagosGuardados[] = [
                    'forma_pago' => $pago['forma_pago'],
                    'cheque_id' => $chequeId > 0 ? $chequeId : null,
                    'banco_cuenta_id' => $pago['banco_cuenta_id'],
                    'monto_cents' => $pago['monto_cents'],
                ];
            }

            foreach ($thirdToRelease as $chequeId => $_) {
                $cheque = $chequeRepo->findById((int)$chequeId);
                if (($cheque['estado'] ?? '') === 'entregado') {
                    $chequeRepo->updateEstado((int)$chequeId, 'en_cartera');
                    $chequeRepo->agregarMovimiento((int)$chequeId, 'en_cartera', 'op', $id, 'Devuelto a cartera por edición de OP ' . ($orden['codigo'] ?? ''), (int)$adminUser['id']);
                }
            }

            $repo->updateDatos($id, [
                'proveedor_id' => $proveedorId,
                'proveedor_nombre' => $proveedorNombre,
                'fecha' => $fecha,
                'monto_cents' => $totalCents,
                'concepto' => $concepto,
            ], $pagosGuardados);
            foreach (array_diff_key($oldOwnCheques, $ownChequeIds) as $chequeId => $_) {
                $chequeRepo->delete((int)$chequeId);
            }

            $bancoMovRepo = new \Perfushopping\Web\Repo\BancoMovimientoRepo();
            $bancoMovRepo->deleteByOrigen('orden_pago', $id);
            foreach ($pagosGuardados as $pagoGuardado) {
                if (($pagoGuardado['forma_pago'] ?? '') !== 'transferencia' || (int)($pagoGuardado['banco_cuenta_id'] ?? 0) <= 0) continue;
                $bancoMovRepo->create(
                    (int)$pagoGuardado['banco_cuenta_id'],
                    'debito',
                    'orden_pago',
                    $id,
                    'Transferencia OP ' . ($orden['codigo'] ?? '') . ' a ' . $proveedorNombre,
                    (int)$pagoGuardado['monto_cents'],
                    $fecha,
                    (int)$adminUser['id']
                );
            }
            $ctacteRepo->actualizarCreditoOrdenPago($id, $proveedorId, $proveedorNombre, $totalCents, 'Pago OP ' . ($orden['codigo'] ?? ''), (int)$adminUser['id']);
            $pdo->commit();
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Orden de pago actualizada.'];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('OrdenPagoController::update: ' . $e->getMessage());
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'No se pudo actualizar la orden de pago: ' . $e->getMessage()];
        }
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

    private function fechaValida(string $fecha): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) return false;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        return $date !== false && $date->format('Y-m-d') === $fecha;
    }
}
