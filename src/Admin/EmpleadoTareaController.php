<?php
declare(strict_types=1);

namespace Perfushopping\Web\Admin;

use Perfushopping\Web\Repo\EmpleadoRepo;
use Perfushopping\Web\Repo\EmpleadoTareaRepo;
use Perfushopping\Web\Service\AdminAuthService;
use Perfushopping\Web\Support\Csrf;
use Perfushopping\Web\Support\Response;

final class EmpleadoTareaController
{
    public function store(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requireSesion();
        Csrf::check($_POST['_csrf'] ?? null);
        if (!$this->puedeAsignar($auth, $adminUser)) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'No tenés permiso para asignar tareas.'];
            Response::redirect('/admin');
        }

        $descripcion = trim((string)($_POST['descripcion'] ?? ''));
        $fechaLimite = trim((string)($_POST['fecha_limite'] ?? ''));
        $empleadoId = (int)($_POST['admin_user_id'] ?? 0);
        $sucursalId = $auth->getSucursalId();
        $puntoVenta = $auth->getPuntoVenta();
        $turno = $auth->getTurno();
        $empleadosTurno = array_values(array_unique(array_map('intval', $auth->getVendedores())));

        if ($descripcion === '' || mb_strlen($descripcion, 'UTF-8') > 500 || !$this->fechaValida($fechaLimite)
            || $fechaLimite < date('Y-m-d') || $empleadoId <= 0 || !in_array($empleadoId, $empleadosTurno, true)
            || $sucursalId <= 0 || $puntoVenta <= 0 || !in_array($turno, ['manana', 'tarde'], true)) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Completá una tarea válida y asignala a un empleado activo del turno actual.'];
            Response::redirect('/admin');
        }

        try {
            $repoEmpleados = new EmpleadoRepo();
            if (!$repoEmpleados->findVendedor($empleadoId)) {
                throw new \RuntimeException('El empleado ya no está activo.');
            }
            (new EmpleadoTareaRepo())->crear(
                $descripcion,
                $fechaLimite,
                $empleadoId,
                $sucursalId,
                $puntoVenta,
                $turno,
                time(),
                (int)($adminUser['id'] ?? 0)
            );
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Tarea asignada.'];
        } catch (\Throwable $e) {
            error_log('EmpleadoTareaController::store: ' . $e->getMessage());
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'No se pudo guardar la tarea.'];
        }
        Response::redirect('/admin');
    }

    public function complete(array $params): void
    {
        $auth = new AdminAuthService();
        $adminUser = $auth->requireSesion();
        Csrf::check($_POST['_csrf'] ?? null);
        $empleadoId = (int)($adminUser['id'] ?? 0);
        $vendedoresTurno = array_values(array_unique(array_map('intval', $auth->getVendedores())));
        if ($empleadoId <= 0 || !in_array($empleadoId, $vendedoresTurno, true)) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Solo el empleado asignado que está en el turno puede completar esta tarea.'];
            Response::redirect('/admin');
        }

        $id = (int)($_POST['id'] ?? 0);
        $ok = $id > 0 && (new EmpleadoTareaRepo())->completar(
            $id,
            $empleadoId,
            $auth->getSucursalId(),
            $auth->getPuntoVenta(),
            $empleadoId
        );
        $_SESSION['admin_flash'] = ['type' => $ok ? 'ok' : 'warning', 'text' => $ok ? 'Tarea marcada como realizada.' : 'La tarea ya se completó o no pertenece a este punto de venta.'];
        Response::redirect('/admin');
    }

    private function puedeAsignar(AdminAuthService $auth, array $adminUser): bool
    {
        return ($adminUser['rol'] ?? '') === 'superadmin' || $auth->checkPermiso('usuarios_admin');
    }

    private function fechaValida(string $fecha): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        return $date !== false && $date->format('Y-m-d') === $fecha;
    }
}
