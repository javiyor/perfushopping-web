<?php
declare(strict_types=1);

namespace Perfushopping\Web\Admin;

use Perfushopping\Web\Repo\CajaRepo;
use Perfushopping\Web\Repo\FacturaRepo;
use Perfushopping\Web\Service\AdminAuthService;
use Perfushopping\Web\Support\Csrf;
use Perfushopping\Web\Support\Response;
use Perfushopping\Web\Support\View;

final class EnvioController
{
    public function index(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('facturacion');
        $repo = new FacturaRepo();
        $estado = trim((string)($_GET['estado'] ?? ''));
        if (!in_array($estado, ['pendiente','en_transito','entregado','cancelado'], true)) $estado = '';
        $list = $estado ? $repo->listarEnvios($estado) : $repo->listarEnvios();
        // filter pendientes default
        if (!$estado) {
            $list = array_values(array_filter($list, fn($r)=> in_array($r['envio_estado'] ?? '', ['pendiente','en_transito'], true)));
        }
        echo View::adminPage('admin/envios/index.php', [
            'adminUser' => $adminUser,
            'list' => $list,
            'estado' => $estado,
            'csrf' => Csrf::token(),
            'pageTitle' => 'Envíos',
        ]);
    }

    public function entregar(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('facturacion');
        Csrf::check($_POST['_csrf'] ?? null);
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) { Response::redirect('/admin/envios'); }
        $repo = new FacturaRepo();
        $factura = $repo->findById($id);
        if (!$factura || ($factura['entrega_tipo'] ?? '') !== 'envio') {
            $_SESSION['admin_flash'] = ['type'=>'danger','text'=>'Envío no encontrado.'];
            Response::redirect('/admin/envios');
        }
        $repo->marcarEnvioEntregado($id, (int)$adminUser['id']);
        $_SESSION['admin_flash'] = ['type'=>'ok','text'=>'Envío marcado como entregado.'];
        Response::redirect('/admin/envios');
    }

    public function cobrar(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('facturacion');
        Csrf::check($_POST['_csrf'] ?? null);
        $id = (int)($_POST['id'] ?? 0);
        $repo = new FacturaRepo();
        $factura = $id > 0 ? $repo->findById($id) : null;
        if (!$factura || ($factura['entrega_tipo'] ?? '') !== 'envio') {
            $_SESSION['admin_flash'] = ['type'=>'danger','text'=>'Envío no encontrado.'];
            Response::redirect('/admin/envios');
        }

        $efectivo = 0;
        foreach ($repo->pagos($id) as $pago) {
            if (($pago['forma_pago'] ?? '') === 'efectivo') $efectivo += (int)($pago['monto_cents'] ?? 0);
        }
        if ($efectivo <= 0) {
            $_SESSION['admin_flash'] = ['type'=>'warning','text'=>'Este envío no tiene efectivo contra entrega para cobrar.'];
            Response::redirect('/admin/envios');
        }
        if (!$repo->marcarEnvioCobrado($id)) {
            $_SESSION['admin_flash'] = ['type'=>'warning','text'=>'El envío ya fue cobrado, está cancelado o no se puede cobrar en su estado actual.'];
            Response::redirect('/admin/envios');
        }

        try {
            $cajaRepo = new CajaRepo();
            $apertura = $cajaRepo->aperturaActiva($auth->getSucursalId(), $auth->getTurno(), date('Y-m-d'));
            if ($apertura) {
                $movimientoId = $cajaRepo->agregarMovimiento((int)$apertura['id'], 'ingreso', 'Cobro envío #' . ($factura['codigo'] ?? $id), $efectivo, (int)$adminUser['id']);
            } else {
                $movimientoId = $cajaRepo->agregarMovimientoGeneral('ingreso', 'envio', $id, 'Cobro envío #' . ($factura['codigo'] ?? $id), $efectivo, (int)$adminUser['id']);
            }
            if ($movimientoId <= 0) throw new \RuntimeException('No se pudo registrar el ingreso en caja.');
            $_SESSION['admin_flash'] = ['type'=>'ok','text'=>'Cobro del envío registrado en caja.'];
        } catch (\Throwable $e) {
            $repo->revertirEnvioCobrado($id);
            error_log('EnvioController::cobrar: ' . $e->getMessage());
            $_SESSION['admin_flash'] = ['type'=>'danger','text'=>'No se pudo registrar el cobro del envío.'];
        }
        Response::redirect('/admin/envios');
    }

    public function cancelar(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('facturacion');
        Csrf::check($_POST['_csrf'] ?? null);
        $id = (int)($_POST['id'] ?? 0);
        $repo = new FacturaRepo();
        $factura = $id > 0 ? $repo->findById($id) : null;
        if (!$factura || ($factura['entrega_tipo'] ?? '') !== 'envio'
            || !in_array($factura['envio_estado'] ?? '', ['pendiente','en_transito'], true)
            || !empty($factura['envio_cobrado_at'])) {
            $_SESSION['admin_flash'] = ['type'=>'warning','text'=>'No se puede cancelar este envío en su estado actual.'];
            Response::redirect('/admin/envios');
        }
        $repo->marcarEnvioEstado($id, 'cancelado');
        $_SESSION['admin_flash'] = ['type'=>'ok','text'=>'Envío cancelado.'];
        Response::redirect('/admin/envios');
    }

    public function guardarNumero(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requirePermiso('facturacion');
        Csrf::check($_POST['_csrf'] ?? null);
        $id = (int)($_POST['id'] ?? 0);
        $numero = trim((string)($_POST['numero'] ?? ''));
        if ($id <= 0 || strlen($numero) > 60) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Datos inválidos.'];
            Response::redirect('/admin/envios');
            return;
        }
        $repo = new FacturaRepo();
        $repo->updateEnvioNumero($id, $numero);
        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Número de envío guardado.'];
        Response::redirect('/admin/envios');
    }
}
