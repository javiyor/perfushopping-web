<?php
declare(strict_types=1);

namespace Perfushopping\Web\Admin;

use Perfushopping\Web\Repo\EmpleadoRepo;
use Perfushopping\Web\Repo\EmpleadoVacacionesRepo;
use Perfushopping\Web\Repo\EmpresaRepo;
use Perfushopping\Web\Repo\SucursalRepo;
use Perfushopping\Web\Service\AdminAuthService;
use Perfushopping\Web\Service\EmpleadoVacacionesService;
use Perfushopping\Web\Service\EmpleadoVacacionesPdf;
use Perfushopping\Web\Support\Csrf;
use Perfushopping\Web\Support\Response;
use Perfushopping\Web\Support\View;

final class VacacionesController
{
    public function index(array $params): void
    {
        $auth = new AdminAuthService();
        $user = $auth->requireLogin();
        $canManage = $this->puedeAdministrar($auth, $user);
        $repo = new EmpleadoVacacionesRepo();
        $year = (int)($_GET['periodo'] ?? date('Y'));
        if ($year < 2000 || $year > 2100) $year = (int)date('Y');
        $view = (string)($_GET['vista'] ?? 'mes');
        if (!in_array($view, ['mes', 'anual'], true)) $view = 'mes';
        $month = (string)($_GET['mes'] ?? ($year . '-' . date('m')));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || (int)substr($month, 0, 4) !== $year) $month = $year . '-01';

        $empleadoRepo = new EmpleadoRepo();
        $employees = $empleadoRepo->empleadosParaVacaciones();
        if (!$canManage) {
            $ownId = (int)($user['id'] ?? 0);
            $employees = array_values(array_filter($employees, static fn(array $e): bool => (int)$e['admin_user_id'] === $ownId));
        }
        $holidaysYear = $repo->feriados($year);
        $holidayDates = array_map(static fn(array $h): string => (string)$h['fecha'], $holidaysYear);
        $vacationsPeriod = $repo->vacacionesDelPeriodo($year);
        if (!$canManage) {
            $ownId = (int)($user['id'] ?? 0);
            $vacationsPeriod = array_values(array_filter($vacationsPeriod, static fn(array $v): bool => (int)$v['admin_user_id'] === $ownId));
        }
        $rightsManual = $repo->derechosManuales($year);
        $vacationsByEmployee = [];
        foreach ($vacationsPeriod as $vacation) $vacationsByEmployee[(int)$vacation['admin_user_id']][] = $vacation;

        $vacationService = new EmpleadoVacacionesService();
        $summaries = [];
        foreach ($employees as $employee) {
            $employeeId = (int)$employee['admin_user_id'];
            $right = $vacationService->derechoAnual($employee, $year, $holidayDates);
            if (isset($rightsManual[$employeeId])) {
                $right['dias'] = (int)$rightsManual[$employeeId]['dias_corresponden'];
                $right['estado'] = 'corregido_manual';
                $right['motivo_manual'] = (string)$rightsManual[$employeeId]['motivo'];
            }
            $assignments = $vacationsByEmployee[$employeeId] ?? [];
            $planned = 0;
            $notified = 0;
            $taken = 0;
            foreach ($assignments as $assignment) {
                $status = (string)($assignment['estado'] ?? '');
                if (in_array($status, ['borrador', 'cancelado'], true)) continue;
                $days = (int)($assignment['dias_corridos'] ?? 0);
                $planned += $days;
                if (!empty($assignment['notificado_at'])) $notified += $days;
                if (in_array($status, ['en_curso', 'finalizado'], true)) $taken += $days;
            }
            $summaries[] = $employee + [
                'sector_label' => $vacationService->sector($employee),
                'right' => $right,
                'assignments' => $assignments,
                'dias_planificados' => $planned,
                'dias_notificados' => $notified,
                'dias_tomados' => $taken,
                'dias_disponibles' => $right['dias'] === null ? null : (int)$right['dias'] - $planned,
            ];
        }

        if ($view === 'anual') {
            $calendarStart = $year . '-01-01';
            $calendarEnd = $year . '-12-31';
        } else {
            $monthDate = new \DateTimeImmutable($month . '-01');
            $calendarStart = $monthDate->format('Y-m-01');
            $calendarEnd = $monthDate->modify('last day of this month')->format('Y-m-d');
        }
        $calendarVacations = $repo->vacacionesEnRango($calendarStart, $calendarEnd);
        if (!$canManage) {
            $ownId = (int)($user['id'] ?? 0);
            $calendarVacations = array_values(array_filter($calendarVacations, static fn(array $v): bool => (int)$v['admin_user_id'] === $ownId));
        }
        $calendarHolidays = $repo->feriadosPorRango($calendarStart, $calendarEnd);
        $sucursales = array_values(array_filter((new SucursalRepo())->findAll(), static fn(array $branch): bool => (int)($branch['activo'] ?? 0) === 1));

        echo View::adminPage('admin/empleados/vacaciones.php', [
            'adminUser' => $user,
            'canManage' => $canManage,
            'periodo' => $year,
            'vista' => $view,
            'mes' => $month,
            'employees' => $summaries,
            'vacations' => $vacationsPeriod,
            'calendarVacations' => $calendarVacations,
            'calendarHolidays' => $calendarHolidays,
            'holidaysYear' => $holidaysYear,
            'cupos' => $repo->cupos($year),
            'sucursales' => $sucursales,
            'csrf' => Csrf::token(),
            'pageTitle' => 'Vacaciones de empleados',
        ]);
    }

    public function resumen(array $params): void
    {
        $auth = new AdminAuthService();
        $user = $auth->requireLogin();
        $canManage = $this->puedeAdministrar($auth, $user);
        $periodo = (int)($_GET['periodo'] ?? date('Y'));
        if ($periodo < 2000 || $periodo > 2100) $periodo = (int)date('Y');
        $rows = (new EmpleadoVacacionesRepo())->vacacionesDelPeriodo($periodo);
        if (!$canManage) {
            $ownId = (int)($user['id'] ?? 0);
            $rows = array_values(array_filter($rows, static fn(array $row): bool => (int)$row['admin_user_id'] === $ownId));
        }
        $drafts = array_values(array_filter($rows, static fn(array $row): bool => (string)$row['estado'] === 'borrador'));
        $confirmed = array_values(array_filter($rows, static fn(array $row): bool => in_array((string)$row['estado'], ['planificado','notificado','en_curso','finalizado'], true)));
        $cancelled = array_values(array_filter($rows, static fn(array $row): bool => (string)$row['estado'] === 'cancelado'));
        echo View::render('admin/empleados/vacaciones-resumen-print.php', [
            'periodo' => $periodo,
            'drafts' => $drafts,
            'confirmed' => $confirmed,
            'cancelled' => $cancelled,
            'autoPrint' => ($_GET['auto'] ?? '') === '1',
            'pageTitle' => 'Resumen de vacaciones ' . $periodo,
        ]);
    }

    public function save(array $params): void
    {
        $auth = new AdminAuthService();
        $admin = $auth->requirePermiso('usuarios_admin');
        Csrf::check($_POST['_csrf'] ?? null);
        $repo = new EmpleadoVacacionesRepo();
        $employees = (new EmpleadoRepo())->empleadosParaVacaciones();
        $employeeId = (int)($_POST['admin_user_id'] ?? 0);
        $employee = $this->employeeById($employees, $employeeId);
        $period = (int)($_POST['periodo'] ?? 0);
        $start = trim((string)($_POST['fecha_inicio'] ?? ''));
        $days = (int)($_POST['dias_corridos'] ?? 0);
        $state = trim((string)($_POST['estado'] ?? 'planificado'));
        $id = (int)($_POST['id'] ?? 0);
        if (!$employee || $period < 2000 || $period > 2100 || !$this->fechaValida($start) || (int)substr($start, 0, 4) !== $period || $days <= 0 || $days > 60) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Revisá empleado, período, fecha de inicio y cantidad de días.'];
            Response::redirect('/admin/empleados/vacaciones?periodo=' . max(2000, $period));
        }
        if (!in_array($state, ['borrador', 'planificado'], true)) $state = 'planificado';
        $fechaInicio = new \DateTimeImmutable($start);
        $fechaFin = $fechaInicio->modify('+' . ($days - 1) . ' days')->format('Y-m-d');
        $feriados = array_map(static fn(array $h): string => (string)$h['fecha'], array_merge($repo->feriados($period), $repo->feriados($period + 1)));
        $service = new EmpleadoVacacionesService();
        $diasDescanso = trim((string)($employee['dias_descanso'] ?? ''));
        $inicioLegal = $service->inicioCompatibleConDescanso($start, $diasDescanso, $feriados);
        if ($inicioLegal === false && $state !== 'borrador') {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'La fecha de inicio no coincide con el primer día laboral posterior al descanso semanal configurado. Revisá el convenio o guardá un borrador para validar el caso.'];
            Response::redirect('/admin/empleados/vacaciones?periodo=' . $period);
        }
        $fechaReintegro = trim((string)($_POST['fecha_reintegro'] ?? ''));
        if (!$this->fechaValida($fechaReintegro) || $fechaReintegro <= $fechaFin || !$service->esDiaLaboral($fechaReintegro, $feriados, $diasDescanso)) {
            $fechaReintegro = $service->fechaReintegro($fechaFin, $feriados, $diasDescanso);
        }
        $horaReintegro = trim((string)($_POST['hora_reintegro'] ?? ''));
        if ($horaReintegro === '') $horaReintegro = (string)($service->horaDesdeHorario((string)($employee['horario_habitual'] ?? '')) ?? '');
        if ($horaReintegro !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $horaReintegro)) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'La hora de reincorporación no es válida.'];
            Response::redirect('/admin/empleados/vacaciones?periodo=' . $period);
        }

        $manualRights = $repo->derechosManuales($period);
        $right = $service->derechoAnual($employee, $period, $feriados);
        if (isset($manualRights[$employeeId])) $right['dias'] = (int)$manualRights[$employeeId]['dias_corresponden'];
        if ($right['dias'] === null && $state !== 'borrador') {
            $_SESSION['admin_flash'] = ['type' => 'warning', 'text' => 'No hay datos suficientes de antigüedad/asistencia. Cargá la fecha de ingreso o registrá un derecho manual antes de confirmar.'];
            Response::redirect('/admin/empleados/vacaciones?periodo=' . $period);
        }
        $samePeriod = array_values(array_filter($repo->vacacionesDelPeriodo($period), static fn(array $v): bool => (int)$v['admin_user_id'] === $employeeId && (int)$v['id'] !== $id && !in_array((string)$v['estado'], ['borrador', 'cancelado'], true)));
        $fractionAccepted = !empty($_POST['fraccionamiento_aceptado']);
        if ($samePeriod && $state !== 'borrador' && !$fractionAccepted) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'El empleado ya tiene un tramo asignado este período. Confirmá que se acordó el fraccionamiento para agregar otro.'];
            Response::redirect('/admin/empleados/vacaciones?periodo=' . $period);
        }
        $sucursalId = (int)($_POST['sucursal_id'] ?? ($employee['sucursal_trabajo_id'] ?? 0)) ?: null;
        $sucursalNombre = '';
        foreach ((new SucursalRepo())->listarActivas() as $sucursal) {
            if ((int)$sucursal['id'] === (int)($sucursalId ?? 0)) $sucursalNombre = (string)($sucursal['nomsuc'] ?? '');
        }
        $sector = $service->sector($employee);
        $cupo = $repo->cupoAplicable($period, $sector, $sucursalId);
        $activeScope = 0;
        foreach ($employees as $item) {
            if ($service->sector($item) !== $sector) continue;
            if ((int)($cupo['sucursal_id'] ?? 0) > 0 && (int)($item['sucursal_trabajo_id'] ?? 0) !== (int)$cupo['sucursal_id']) continue;
            $activeScope++;
        }
        try {
            $result = $repo->guardarAsignacion([
                'id' => $id,
                'admin_user_id' => $employeeId,
                'periodo' => $period,
                'fecha_inicio' => $start,
                'fecha_fin' => $fechaFin,
                'fecha_reintegro' => $fechaReintegro,
                'hora_reintegro' => $horaReintegro,
                'dias_corridos' => $days,
                'dias_derecho_snapshot' => $right['dias'],
                'sector' => $sector,
                'sucursal_id' => $sucursalId,
                'sucursal_nombre' => $sucursalNombre,
                'estado' => $state,
                'fraccionamiento_aceptado' => $fractionAccepted,
                'observaciones' => trim((string)($_POST['observaciones'] ?? '')),
            ], (int)($admin['id'] ?? 0), $activeScope);
            $warnings = $result['advertencias'];
            if ($state !== 'borrador' && $inicioLegal === null) $warnings[] = 'No hay descanso semanal configurado; verificá el inicio legal antes de notificar.';
            if ($state !== 'borrador' && ($horaReintegro === '' || $diasDescanso === '')) $warnings[] = 'Falta confirmar horario o descanso semanal; no se podrá emitir una nota definitiva hasta completar esos datos.';
            $_SESSION['admin_flash'] = ['type' => $warnings ? 'warning' : 'ok', 'text' => $warnings ? implode(' ', array_unique($warnings)) : 'Vacaciones guardadas.'];
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'No se pudo guardar: ' . $e->getMessage()];
        }
        Response::redirect('/admin/empleados/vacaciones?periodo=' . $period);
    }

    public function derechoGuardar(array $params): void
    {
        $admin = (new AdminAuthService())->requirePermiso('usuarios_admin');
        Csrf::check($_POST['_csrf'] ?? null);
        $empleadoId = (int)($_POST['admin_user_id'] ?? 0);
        $periodo = (int)($_POST['periodo'] ?? date('Y'));
        $dias = (int)($_POST['dias_corresponden'] ?? -1);
        $motivo = trim((string)($_POST['motivo'] ?? ''));
        $employees = (new EmpleadoRepo())->empleadosParaVacaciones();
        if (!$this->employeeById($employees, $empleadoId) || $periodo < 2000 || $periodo > 2100 || $dias < 0 || $dias > 60 || $motivo === '') {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Ingresá días válidos y una justificación para la corrección manual.'];
        } else {
            (new EmpleadoVacacionesRepo())->guardarDerecho($empleadoId, $periodo, $dias, $motivo, (int)($admin['id'] ?? 0));
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Derecho anual actualizado con revisión manual.'];
        }
        Response::redirect('/admin/empleados/vacaciones?periodo=' . $periodo);
    }

    public function cupoGuardar(array $params): void
    {
        $admin = (new AdminAuthService())->requirePermiso('usuarios_admin');
        Csrf::check($_POST['_csrf'] ?? null);
        $periodo = (int)($_POST['periodo'] ?? date('Y'));
        $sector = trim((string)($_POST['sector'] ?? ''));
        $sucursalId = (int)($_POST['sucursal_id'] ?? 0);
        $maximo = (int)($_POST['max_simultaneos'] ?? 0);
        $minimo = (int)($_POST['minimo_activos'] ?? 0);
        $diasMinTramo = (int)($_POST['dias_min_tramo'] ?? 1);
        $branchExists = $sucursalId <= 0;
        if ($sucursalId > 0) {
            $branchExists = (new SucursalRepo())->findById($sucursalId) !== null;
        }
        if ($periodo < 2000 || $periodo > 2100 || $sector === '' || mb_strlen($sector) > 80 || $maximo < 0 || $minimo < 0 || $diasMinTramo < 1 || $diasMinTramo > 60 || !$branchExists) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Revisá los datos del cupo.'];
        } else {
            (new EmpleadoVacacionesRepo())->guardarCupo($periodo, $sector, $sucursalId, $maximo, $minimo, $diasMinTramo, isset($_POST['bloquear_exceso']), (int)($admin['id'] ?? 0));
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Cupo actualizado.'];
        }
        Response::redirect('/admin/empleados/vacaciones?periodo=' . $periodo);
    }

    public function feriadoGuardar(array $params): void
    {
        $admin = (new AdminAuthService())->requirePermiso('usuarios_admin');
        Csrf::check($_POST['_csrf'] ?? null);
        $fecha = trim((string)($_POST['fecha'] ?? ''));
        $descripcion = trim((string)($_POST['descripcion'] ?? ''));
        $tipo = trim((string)($_POST['tipo'] ?? 'nacional'));
        $jurisdiccion = trim((string)($_POST['jurisdiccion'] ?? 'Argentina'));
        if (!$this->fechaValida($fecha) || $descripcion === '' || mb_strlen($descripcion) > 180 || $jurisdiccion === '' || !in_array($tipo, ['nacional', 'provincial', 'local', 'no_laborable'], true)) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Completá fecha, descripción, tipo y jurisdicción válidos.'];
        } else {
            (new EmpleadoVacacionesRepo())->guardarFeriado($fecha, $descripcion, $tipo, $jurisdiccion, (int)($admin['id'] ?? 0));
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Feriado guardado.'];
        }
        Response::redirect('/admin/empleados/vacaciones?periodo=' . (int)substr($fecha, 0, 4));
    }

    public function feriadoEliminar(array $params): void
    {
        (new AdminAuthService())->requirePermiso('usuarios_admin');
        Csrf::check($_POST['_csrf'] ?? null);
        $id = (int)($_POST['id'] ?? 0);
        (new EmpleadoVacacionesRepo())->eliminarFeriado($id);
        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Feriado eliminado.'];
        Response::redirect('/admin/empleados/vacaciones?periodo=' . (int)($_POST['periodo'] ?? date('Y')));
    }

    public function estado(array $params): void
    {
        $admin = (new AdminAuthService())->requirePermiso('usuarios_admin');
        Csrf::check($_POST['_csrf'] ?? null);
        $id = (int)($_POST['id'] ?? 0);
        $state = trim((string)($_POST['estado'] ?? ''));
        $reason = trim((string)($_POST['motivo_cancelacion'] ?? ''));
        try {
            (new EmpleadoVacacionesRepo())->cambiarEstado($id, $state, $reason, (int)($admin['id'] ?? 0));
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Estado de vacaciones actualizado.'];
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => $e->getMessage()];
        }
        Response::redirect('/admin/empleados/vacaciones?periodo=' . (int)($_POST['periodo'] ?? date('Y')));
    }

    public function notaPdf(array $params): void
    {
        $auth = new AdminAuthService();
        $user = $auth->requireLogin();
        $repo = new EmpleadoVacacionesRepo();
        $vacacion = $repo->findConEmpleado((int)($params['id'] ?? 0));
        if (!$vacacion || !$this->puedeVerEmpleado($auth, $user, (int)$vacacion['admin_user_id'])) {
            http_response_code(404);
            echo 'No se encontró la asignación.';
            return;
        }
        if (in_array((string)($vacacion['estado'] ?? ''), ['borrador', 'cancelado'], true)) {
            $_SESSION['admin_flash'] = ['type' => 'warning', 'text' => 'Solo se emite una notificación definitiva para vacaciones planificadas o notificadas.'];
            Response::redirect('/admin/empleados/vacaciones?periodo=' . (int)$vacacion['periodo']);
        }
        if (empty($vacacion['cuil']) || empty($vacacion['fecha_reintegro']) || empty($vacacion['hora_reintegro']) || empty($vacacion['dias_descanso'])) {
            $_SESSION['admin_flash'] = ['type' => 'warning', 'text' => 'Completá CUIL, horario habitual y descanso semanal antes de emitir la notificación.'];
            Response::redirect('/admin/empleados/vacaciones?periodo=' . (int)$vacacion['periodo']);
        }
        $pdf = EmpleadoVacacionesPdf::render($vacacion, (new EmpresaRepo())->getDefault() ?: []);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="notificacion-vacaciones-' . (int)$vacacion['id'] . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
    }

    public function notificar(array $params): void
    {
        $admin = (new AdminAuthService())->requirePermiso('usuarios_admin');
        Csrf::check($_POST['_csrf'] ?? null);
        $id = (int)($_POST['id'] ?? 0);
        $medio = trim((string)($_POST['medio'] ?? 'impresa'));
        if (!in_array($medio, ['impresa', 'whatsapp'], true)) $medio = 'impresa';
        $repo = new EmpleadoVacacionesRepo();
        $vacacion = $repo->findConEmpleado($id);
        if (!$vacacion) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Asignación no encontrada.'];
            Response::redirect('/admin/empleados/vacaciones');
        }
        if (empty($vacacion['cuil']) || empty($vacacion['fecha_reintegro']) || empty($vacacion['hora_reintegro']) || empty($vacacion['dias_descanso'])) {
            $_SESSION['admin_flash'] = ['type' => 'warning', 'text' => 'Completá CUIL, horario habitual y descanso semanal antes de registrar la notificación.'];
            Response::redirect('/admin/empleados/vacaciones?periodo=' . (int)$vacacion['periodo']);
        }
        $texto = $this->mensajeNotificacion($vacacion);
        try {
            $repo->guardarNotificacion($id, $texto, $medio, (int)($admin['id'] ?? 0));
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'La notificación quedó registrada como entregada por ' . $medio . '.'];
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => $e->getMessage()];
        }
        Response::redirect('/admin/empleados/vacaciones?periodo=' . (int)$vacacion['periodo']);
    }

    private function puedeAdministrar(AdminAuthService $auth, array $user): bool
    {
        return ($user['rol'] ?? '') === 'superadmin' || $auth->checkPermiso('usuarios_admin');
    }

    private function puedeVerEmpleado(AdminAuthService $auth, array $user, int $employeeId): bool
    {
        return $this->puedeAdministrar($auth, $user) || (int)($user['id'] ?? 0) === $employeeId;
    }

    private function employeeById(array $employees, int $id): ?array
    {
        foreach ($employees as $employee) if ((int)$employee['admin_user_id'] === $id) return $employee;
        return null;
    }

    private function fechaValida(string $fecha): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) return false;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        return $date !== false && $date->format('Y-m-d') === $fecha;
    }

    private function mensajeNotificacion(array $vacacion): string
    {
        $fecha = static fn(string $v): string => $v !== '' ? date('d/m/Y', strtotime($v)) : 'Pendiente';
        return 'Hola ' . (string)($vacacion['nombre'] ?? '') . '. Te informamos que tus vacaciones correspondientes al período '
            . (int)($vacacion['periodo'] ?? 0) . ' están programadas desde el ' . $fecha((string)($vacacion['fecha_inicio'] ?? ''))
            . ' hasta el ' . $fecha((string)($vacacion['fecha_fin'] ?? '')) . ', por un total de '
            . (int)($vacacion['dias_corridos'] ?? 0) . ' días corridos. Tu reincorporación está prevista para el '
            . $fecha((string)($vacacion['fecha_reintegro'] ?? '')) . ' a las '
            . (string)($vacacion['hora_reintegro'] ?? 'horario pendiente') . '. PerfuShopping.';
    }
}
