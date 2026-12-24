<?php
declare(strict_types=1);

namespace Perfushopping\Web\Admin;

use Perfushopping\Web\Repo\BancoCuentaRepo;
use Perfushopping\Web\Repo\BancoRepo;
use Perfushopping\Web\Repo\ChequeRepo;
use Perfushopping\Web\Repo\ProveedorRepo;
use Perfushopping\Web\Service\AdminAuthService;
use Perfushopping\Web\Support\Csrf;
use Perfushopping\Web\Support\Response;
use Perfushopping\Web\Support\View;

final class ChequeController
{
    public function index(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('cheques');

        $tipo = trim((string)($_GET['tipo'] ?? ''));
        $estado = trim((string)($_GET['estado'] ?? 'emitido'));
        $q = trim((string)($_GET['q'] ?? ''));
        $sort = trim((string)($_GET['sort'] ?? 'vencimiento'));
        $order = strtolower(trim((string)($_GET['order'] ?? 'asc')));
        if (!in_array($sort, ['id', 'titular', 'emision', 'vencimiento'], true)) {
            $sort = 'vencimiento';
        }
        if (!in_array($order, ['asc', 'desc'], true)) {
            $order = 'asc';
        }
        $modo = (string)($_GET['vista'] ?? 'lista');
        if (!in_array($modo, ['lista', 'calendario'], true)) $modo = 'lista';
        $mes = trim((string)($_GET['mes'] ?? date('Y-m')));
        $mesDate = \DateTimeImmutable::createFromFormat('!Y-m', $mes);
        if (!$mesDate || $mesDate->format('Y-m') !== $mes) {
            $mesDate = new \DateTimeImmutable(date('Y-m-01'));
            $mes = $mesDate->format('Y-m');
        }
        $repo = new ChequeRepo();
        $list = $modo === 'lista' ? $repo->search($tipo, $estado, $q, 500, $sort, $order) : [];
        $chequesCalendario = [];
        $totalPendienteCalendario = 0;
        $totalCobradoCalendario = 0;
        $cantidadCalendario = 0;
        if ($modo === 'calendario') {
            $rowsCalendario = $repo->calendarioPorFechaVencimiento(
                $mesDate->format('Y-m-01'),
                $mesDate->modify('+1 month')->format('Y-m-01'),
                $tipo,
                $estado,
                $q
            );
            foreach ($rowsCalendario as $cheque) {
                $fecha = substr((string)($cheque['fecha_vencimiento'] ?? ''), 0, 10);
                if ($fecha === '' || $fecha === '0000-00-00') continue;
                $monto = max(0, (int)($cheque['monto_cents'] ?? 0));
                $cobrado = min($monto, max(0, (int)($cheque['monto_cobrado_cents'] ?? 0)));
                $estadoCheque = (string)($cheque['estado'] ?? '');
                if ($cobrado === 0 && in_array($estadoCheque, ['cobrado', 'acreditado', 'compensado'], true)) {
                    $cobrado = $monto;
                }
                $cheque['monto_cobrado_cents'] = $cobrado;
                $cheque['monto_pendiente_cents'] = $monto - $cobrado;
                $cheque['fecha_cobro'] = (string)($cheque['fecha_cobro'] ?? '');
                $chequesCalendario[$fecha][] = $cheque;
                $totalCobradoCalendario += $cobrado;
                $totalPendienteCalendario += $monto - $cobrado;
                $cantidadCalendario++;
            }
        }

        echo View::adminPage('admin/cheques/list.php', [
            'adminUser' => $adminUser,
            'list' => $list,
            'tipo' => $tipo,
            'estado' => $estado,
            'q' => $q,
            'sort' => $sort,
            'order' => $order,
            'modo' => $modo,
            'mes' => $mes,
            'chequesCalendario' => $chequesCalendario,
            'totalPendienteCalendario' => $totalPendienteCalendario,
            'totalCobradoCalendario' => $totalCobradoCalendario,
            'cantidadCalendario' => $cantidadCalendario,
            'csrf' => Csrf::token(),
            'pageTitle' => 'Cheques',
        ]);
    }

    public function show(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('cheques');

        $id = (int)($params['id'] ?? 0);
        $repo = new ChequeRepo();
        $cheque = $repo->findById($id);
        if (!$cheque) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Cheque no encontrado.'];
            Response::redirect('/admin/cheques');
        }
        $movimientos = $repo->movimientos($id);

        echo View::adminPage('admin/cheques/detail.php', [
            'adminUser' => $adminUser,
            'cheque' => $cheque,
            'movimientos' => $movimientos,
            'puedeEditar' => $repo->puedeEditar($id),
            'puedeEliminar' => $repo->puedeEliminar($id),
            'csrf' => Csrf::token(),
            'pageTitle' => 'Cheque #' . $id,
        ]);
    }

    public function editForm(array $params): void
    {
        $adminUser = (new AdminAuthService())->requirePermiso('cheques');
        $id = (int)($params['id'] ?? 0);
        $repo = new ChequeRepo();
        try {
            $cheque = $repo->assertEditable($id);
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => $e->getMessage()];
            Response::redirect('/admin/cheques/' . $id);
        }

        echo View::adminPage('admin/cheques/edit.php', [
            'adminUser' => $adminUser,
            'cheque' => $cheque,
            'bancos' => (new BancoCuentaRepo())->findAll(),
            'csrf' => Csrf::token(),
            'pageTitle' => 'Editar cheque #' . $id,
        ]);
    }

    public function update(array $params): void
    {
        $adminUser = (new AdminAuthService())->requirePermiso('cheques');
        Csrf::check($_POST['_csrf'] ?? null);
        $id = (int)($_POST['id'] ?? 0);
        $repo = new ChequeRepo();
        try {
            $cheque = $repo->assertEditable($id);
            $rawMonto = trim((string)($_POST['monto'] ?? ''));
            if (str_contains($rawMonto, ',') && str_contains($rawMonto, '.')) {
                $rawMonto = strrpos($rawMonto, ',') > strrpos($rawMonto, '.')
                    ? str_replace(',', '.', str_replace('.', '', $rawMonto))
                    : str_replace(',', '', $rawMonto);
            } else {
                $rawMonto = str_replace(',', '.', $rawMonto);
            }
            $montoCents = is_numeric($rawMonto) ? (int)round((float)$rawMonto * 100) : 0;
            $fechaEmision = trim((string)($_POST['fecha_emision'] ?? ''));
            $fechaVencimiento = trim((string)($_POST['fecha_vencimiento'] ?? ''));
            if ($montoCents <= 0 || !$this->fechaValida($fechaEmision) || ($fechaVencimiento !== '' && !$this->fechaValida($fechaVencimiento))) {
                throw new \RuntimeException('Ingresá un monto positivo y fechas válidas.');
            }

            $bancoCuentaId = (int)($_POST['banco_cuenta_id'] ?? 0) ?: null;
            $cuentaBanco = null;
            if ($bancoCuentaId !== null) {
                $cuentaBanco = (new BancoCuentaRepo())->findById($bancoCuentaId);
                if (!$cuentaBanco) throw new \RuntimeException('La cuenta bancaria seleccionada no existe.');
            }
            if (($cheque['tipo'] ?? '') === 'propio' && $bancoCuentaId === null) {
                throw new \RuntimeException('Seleccioná la cuenta bancaria del cheque propio.');
            }

            $numero = trim((string)($_POST['numero_cheque'] ?? ''));
            if ($numero === '') throw new \RuntimeException('Ingresá el número de cheque.');
            $bancoEmisor = trim((string)($_POST['banco_emisor'] ?? ''));
            if ($bancoEmisor === '' && $cuentaBanco) $bancoEmisor = trim((string)($cuentaBanco['banco'] ?? ''));
            $repo->updateFicha($id, [
                'banco_emisor' => $bancoEmisor !== '' ? $bancoEmisor : null,
                'numero_cheque' => $numero,
                'titular' => trim((string)($_POST['titular'] ?? '')) ?: null,
                'cuit_titular' => trim((string)($_POST['cuit_titular'] ?? '')) ?: null,
                'quien_entrego' => trim((string)($_POST['quien_entrego'] ?? '')) ?: null,
                'monto_cents' => $montoCents,
                'fecha_emision' => $fechaEmision,
                'fecha_vencimiento' => $fechaVencimiento !== '' ? $fechaVencimiento : null,
                'banco_cuenta_id' => $bancoCuentaId,
                'concepto' => trim((string)($_POST['concepto'] ?? '')) ?: null,
            ]);
            $repo->agregarMovimiento($id, 'modificado', null, null, 'Datos del cheque actualizados', (int)$adminUser['id']);
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Datos del cheque actualizados.'];
            Response::redirect('/admin/cheques/' . $id);
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'No se pudo editar el cheque: ' . $e->getMessage()];
            Response::redirect('/admin/cheques/' . $id . '/editar');
        }
    }

    public function emitirForm(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('cheques');

        $bancos = (new BancoCuentaRepo())->findAll();
        $bancosLista = (new BancoRepo())->findAll();
        $tipo = trim((string)($_GET['tipo'] ?? 'propio'));
        if (!in_array($tipo, ['propio', 'tercero'], true)) {
            $tipo = 'propio';
        }

        echo View::adminPage('admin/cheques/emitir.php', [
            'adminUser' => $adminUser,
            'bancos' => $bancos,
            'bancosLista' => $bancosLista,
            'tipo' => $tipo,
            'csrf' => Csrf::token(),
            'pageTitle' => $tipo === 'tercero' ? 'Cargar cheque de tercero' : 'Emitir cheque propio',
        ]);
    }

    public function searchProveedores(array $params): void
    {
        $auth = new AdminAuthService();
        $auth->requirePermiso('cheques');

        $q = trim((string)($_GET['q'] ?? ''));
        Response::json((new ProveedorRepo())->findProveedores($q));
    }

    public function emitirStore(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('cheques');
        Csrf::check($_POST['_csrf'] ?? null);

        $tipo = trim((string)($_POST['tipo'] ?? 'propio'));
        if (!in_array($tipo, ['propio', 'tercero'], true)) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Tipo de cheque inválido.'];
            Response::redirect('/admin/cheques/emitir');
        }

        $montoCents = (int)($_POST['monto_cents'] ?? 0);
        if ($montoCents <= 0 && isset($_POST['monto']) && trim((string)$_POST['monto']) !== '') {
            $montoCents = (int)round(((float)str_replace(',', '.', (string)$_POST['monto'])) * 100);
        }
        if ($montoCents <= 0) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'El monto debe ser mayor a cero.'];
            Response::redirect('/admin/cheques/emitir?tipo=' . $tipo);
        }

        $repo = new ChequeRepo();
        if ($tipo === 'propio') {
            $bancoCuentaId = (int)($_POST['banco_cuenta_id'] ?? 0);
            if ($bancoCuentaId <= 0) {
                $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Seleccioná una cuenta bancaria.'];
                Response::redirect('/admin/cheques/emitir?tipo=propio');
            }
            // Banco emisor derivado de la cuenta elegida (idem orden de pago)
            $bancoEmisor = trim((string)($_POST['banco_emisor'] ?? ''));
            if ($bancoEmisor === '') {
                $cuentaBanco = (new BancoCuentaRepo())->findById($bancoCuentaId);
                $bancoEmisor = trim((string)($cuentaBanco['banco'] ?? ''));
            }
            $chequeId = $repo->create([
                'tipo' => 'propio',
                'estado' => 'emitido',
                'banco_emisor' => $bancoEmisor !== '' ? $bancoEmisor : null,
                'numero_cheque' => trim((string)($_POST['numero_cheque'] ?? '')),
                'titular' => trim((string)($_POST['titular'] ?? '')),
                'cuit_titular' => trim((string)($_POST['cuit_titular'] ?? '')),
                'monto_cents' => $montoCents,
                'fecha_emision' => (string)($_POST['fecha_emision'] ?? date('Y-m-d')),
                'fecha_vencimiento' => trim((string)($_POST['fecha_vencimiento'] ?? '')) ?: null,
                'banco_cuenta_id' => $bancoCuentaId,
                'concepto' => trim((string)($_POST['concepto'] ?? '')),
            ], (int)$adminUser['id']);
            $repo->agregarMovimiento($chequeId, 'emitido', null, null, 'Emisión directa', (int)$adminUser['id']);
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Cheque propio emitido correctamente.'];
        } else {
            $bancoId = (int)($_POST['banco_id'] ?? 0);
            $bancoEmisor = '';
            if ($bancoId > 0) {
                $bancoRow = (new BancoRepo())->findById($bancoId);
                $bancoEmisor = trim((string)($bancoRow['nombanc'] ?? ''));
            }
            $chequeId = $repo->create([
                'tipo' => 'tercero',
                'estado' => 'en_cartera',
                'numero_cheque' => trim((string)($_POST['numero_cheque'] ?? '')),
                'banco_emisor' => $bancoEmisor !== '' ? $bancoEmisor : null,
                'banco_cuenta_id' => (int)($_POST['banco_cuenta_id'] ?? 0) ?: null,
                'monto_cents' => $montoCents,
                'fecha_vencimiento' => trim((string)($_POST['fecha_vencimiento'] ?? '')) ?: null,
                'quien_entrego' => trim((string)($_POST['quien_entrego'] ?? '')),
                'fecha_emision' => (string)($_POST['fecha_emision'] ?? date('Y-m-d')),
                'concepto' => trim((string)($_POST['concepto'] ?? '')),
            ], (int)$adminUser['id']);
            $repo->agregarMovimiento($chequeId, 'en_cartera', null, null, 'Ingreso a cartera de cheques', (int)$adminUser['id']);
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Cheque de tercero agregado a cartera.'];
        }
        Response::redirect('/admin/cheques/' . $chequeId);
    }

    public function estado(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('cheques');
        Csrf::check($_POST['_csrf'] ?? null);

        $id = (int)($_POST['id'] ?? 0);
        $estado = trim((string)($_POST['estado'] ?? ''));
        $repo = new ChequeRepo();
        $cheque = $repo->findById($id);
        if (!$cheque) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Cheque no encontrado.'];
            Response::redirect('/admin/cheques');
        }

        $prevEstado = $cheque['estado'] ?? '';
        $repo->updateEstado($id, $estado);

        // Generar movimiento bancario automático para acreditación/débito
        try {
            $bancoCuentaId = (int)($cheque['banco_cuenta_id'] ?? 0);
            $monto = (int)($cheque['monto_cents'] ?? 0);
            $bm = new \Perfushopping\Web\Repo\BancoMovimientoRepo();
            if ($bancoCuentaId && $monto > 0) {
                if ($cheque['tipo'] === 'tercero' && in_array($estado, ['acreditado','cobrado','depositado'], true) && $prevEstado !== $estado) {
                    $bm->create($bancoCuentaId, 'credito', 'cheque', $id, 'Acreditación cheque #' . ($cheque['numero_cheque'] ?? $id), $monto, date('Y-m-d'), (int)$adminUser['id']);
                }
                if ($cheque['tipo'] === 'propio' && in_array($estado, ['debitado','cobrado','compensado'], true) && $prevEstado !== $estado) {
                    $bm->create($bancoCuentaId, 'debito', 'cheque', $id, 'Débito cheque #' . ($cheque['numero_cheque'] ?? $id), $monto, date('Y-m-d'), (int)$adminUser['id']);
                }
            }
        } catch (\Throwable $e) { error_log('BancoMov cheque: '.$e->getMessage()); }

        $observaciones = trim((string)($_POST['observaciones'] ?? ''));
        if ($observaciones === '') {
            $map = ['depositado' => 'Depositado', 'cobrado' => 'Cobrado', 'rechazado' => 'Rechazado', 'entregado' => 'Entregado', 'anulado' => 'Anulado'];
            $observaciones = $map[$estado] ?? $estado;
        }
        $repo->agregarMovimiento($id, $estado, null, null, $observaciones, (int)$adminUser['id']);

        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Estado del cheque actualizado a: ' . $estado];
        Response::redirect('/admin/cheques/' . $id);
    }

    public function eliminar(array $params): void
    {
        $auth = new AdminAuthService();
        $auth->requirePermiso('cheques');
        Csrf::check($_POST['_csrf'] ?? null);

        $id = (int)($_POST['id'] ?? 0);
        $repo = new ChequeRepo();
        try {
            $repo->delete($id);
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Cheque #' . $id . ' eliminado.'];
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => $e->getMessage()];
            Response::redirect('/admin/cheques/' . $id);
        }
        Response::redirect('/admin/cheques');
    }

    private function fechaValida(string $fecha): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        return $date !== false && $date->format('Y-m-d') === $fecha;
    }
}
