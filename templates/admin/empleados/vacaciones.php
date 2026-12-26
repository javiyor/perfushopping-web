<?php
$employees = $employees ?? [];
$vacations = $vacations ?? [];
$calendarVacations = $calendarVacations ?? [];
$calendarHolidays = $calendarHolidays ?? [];
$holidaysYear = $holidaysYear ?? [];
$cupos = $cupos ?? [];
$sucursales = $sucursales ?? [];
$periodo = (int)($periodo ?? date('Y'));
$vista = (string)($vista ?? 'mes');
$mes = (string)($mes ?? ($periodo . '-' . date('m')));
$csrf = (string)($csrf ?? '');
$canManage = (bool)($canManage ?? false);
$today = date('Y-m-d');
$draftCount = count(array_filter($vacations, static fn(array $v): bool => (string)($v['estado'] ?? '') === 'borrador'));
$confirmedCount = count(array_filter($vacations, static fn(array $v): bool => in_array((string)($v['estado'] ?? ''), ['planificado','notificado','en_curso','finalizado'], true)));
$cancelledCount = count(array_filter($vacations, static fn(array $v): bool => (string)($v['estado'] ?? '') === 'cancelado'));
$palette = ['#2563eb', '#059669', '#7c3aed', '#ea580c', '#db2777', '#0891b2', '#65a30d', '#9333ea'];
$employeeColor = static fn(int $id): string => $palette[$id % count($palette)];
$employeeQuickInfo = [];
foreach ($employees as $employee) {
    $employeeQuickInfo[(int)$employee['admin_user_id']] = [
        'nombre' => (string)($employee['nombre'] ?? $employee['username'] ?? ''),
        'dias' => $employee['right']['dias'] ?? null,
        'disponibles' => $employee['dias_disponibles'] ?? null,
        'sucursal_id' => (int)($employee['sucursal_trabajo_id'] ?? 0),
    ];
}
$dateFmt = static fn(string $date): string => $date !== '' ? date('d/m/Y', strtotime($date)) : '—';
$stateLabels = ['borrador' => 'Borrador', 'planificado' => 'Planificado', 'notificado' => 'Notificado', 'en_curso' => 'En curso', 'finalizado' => 'Finalizado', 'cancelado' => 'Cancelado'];
$monthNames = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$monthsToRender = [];
if ($vista === 'anual') {
    for ($monthNumber = 1; $monthNumber <= 12; $monthNumber++) $monthsToRender[] = new DateTimeImmutable(sprintf('%04d-%02d-01', $periodo, $monthNumber));
} else {
    $monthsToRender[] = new DateTimeImmutable($mes . '-01');
}
$holidayByDate = [];
foreach ($calendarHolidays as $holiday) $holidayByDate[(string)$holiday['fecha']][] = $holiday;
$calendarHolidaysByDate = $holidayByDate;
$waLink = static function (array $employee, array $vacation) use ($dateFmt): string {
    $phone = preg_replace('/\D/', '', (string)($employee['telefono'] ?? '')) ?? '';
    if ($phone === '') return '';
    $name = (string)($employee['nombre'] ?? '');
    $message = 'Hola ' . $name . '. Te informamos que tus vacaciones del período ' . (int)($vacation['periodo'] ?? 0)
        . ' están programadas desde el ' . $dateFmt((string)($vacation['fecha_inicio'] ?? ''))
        . ' hasta el ' . $dateFmt((string)($vacation['fecha_fin'] ?? '')) . ', por ' . (int)($vacation['dias_corridos'] ?? 0)
        . ' días corridos. Tu reincorporación está prevista para el ' . $dateFmt((string)($vacation['fecha_reintegro'] ?? ''))
        . ' a las ' . (string)($vacation['hora_reintegro'] ?? 'horario pendiente') . '. PerfuShopping.';
    return 'https://wa.me/' . $phone . '?text=' . rawurlencode($message);
};
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Organizador de vacaciones</h4>
        <p class="text-muted small mb-0">Asignaciones por empleado, calendario, cupos y notificaciones.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary btn-sm" href="/admin/empleados"><i class="bi bi-arrow-left"></i> Empleados</a>
        <a class="btn btn-outline-secondary btn-sm" target="_blank" rel="noopener" href="/admin/empleados/vacaciones/resumen?periodo=<?= $periodo ?>&auto=1"><i class="bi bi-printer"></i> Imprimir borradores y confirmadas</a>
        <?php if ($canManage): ?>
            <button class="btn btn-accent btn-sm" type="button" onclick="abrirNuevaVacacion()"><i class="bi bi-calendar-plus"></i> Asignar vacaciones</button>
        <?php endif; ?>
    </div>
</div>

<form method="get" action="/admin/empleados/vacaciones" class="card shadow-sm mb-3">
    <div class="card-body py-2 d-flex flex-wrap align-items-end gap-2">
        <div>
            <label class="form-label small mb-1">Período anual</label>
            <select class="form-select form-select-sm" name="periodo" onchange="this.form.submit()">
                <?php for ($year = max(2000, $periodo - 3); $year <= $periodo + 3; $year++): ?>
                    <option value="<?= $year ?>" <?= $year === $periodo ? 'selected' : '' ?>><?= $year ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <input type="hidden" name="vista" value="<?= htmlspecialchars($vista) ?>" />
        <?php if ($vista === 'mes'): ?>
            <div><label class="form-label small mb-1">Mes</label><select class="form-select form-select-sm" name="mes" onchange="this.form.submit()"><?php for($monthNumber=1;$monthNumber<=12;$monthNumber++): $monthValue=sprintf('%04d-%02d',$periodo,$monthNumber); ?><option value="<?= $monthValue ?>" <?= $mes===$monthValue?'selected':'' ?>><?= htmlspecialchars(ucfirst($monthNames[$monthNumber-1])) ?></option><?php endfor; ?></select></div>
        <?php endif; ?>
        <div class="btn-group btn-group-sm ms-auto" role="group">
            <a class="btn <?= $vista === 'mes' ? 'btn-primary' : 'btn-outline-primary' ?>" href="/admin/empleados/vacaciones?periodo=<?= $periodo ?>&vista=mes&mes=<?= $periodo ?>-<?= substr($mes, 5, 2) ?>">Vista mensual</a>
            <a class="btn <?= $vista === 'anual' ? 'btn-primary' : 'btn-outline-primary' ?>" href="/admin/empleados/vacaciones?periodo=<?= $periodo ?>&vista=anual">Vista anual</a>
        </div>
    </div>
</form>

<div class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">Resumen por empleado · <?= $periodo ?></div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>Empleado</th><th>Sector</th><th>Sucursal</th><th>Ingreso</th><th>Antigüedad al 31/12</th><th class="text-end">Corresponden</th><th class="text-end">Planificados</th><th class="text-end">Notificados</th><th class="text-end">Tomados</th><th class="text-end">Saldo</th><?php if ($canManage): ?><th></th><?php endif; ?></tr></thead>
            <tbody>
            <?php if (!$employees): ?><tr><td colspan="<?= $canManage ? 11 : 10 ?>" class="text-center text-muted py-3">No hay empleados activos para mostrar.</td></tr><?php endif; ?>
            <?php foreach ($employees as $employee): $right = $employee['right'] ?? []; $assigned = (int)($employee['dias_planificados'] ?? 0); ?>
                <tr>
                    <td><span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:<?= htmlspecialchars($employeeColor((int)$employee['admin_user_id'])) ?>"></span><strong><?= htmlspecialchars((string)($employee['nombre'] ?? $employee['username'] ?? '')) ?></strong><div class="small text-muted"><?= htmlspecialchars((string)($employee['cuil'] ?? 'CUIL pendiente')) ?></div></td>
                    <td><?= htmlspecialchars((string)($employee['sector_label'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($employee['sucursal_nombre'] ?? 'Sin sucursal')) ?></td>
                    <td><?= !empty($employee['fecha_ingreso']) ? $dateFmt((string)$employee['fecha_ingreso']) : '<span class="text-warning">Pendiente</span>' ?></td>
                    <td><?= isset($right['antiguedad']) ? (int)$right['antiguedad'] . ' años' : '—' ?><div class="small text-muted"><?= htmlspecialchars((string)($right['estado'] ?? '')) ?></div></td>
                    <td class="text-end fw-semibold"><?= $right['dias'] === null ? '<span class="text-warning">Revisar</span>' : (int)$right['dias'] ?></td>
                    <td class="text-end"><?= $assigned ?></td>
                    <td class="text-end"><?= (int)($employee['dias_notificados'] ?? 0) ?></td>
                    <td class="text-end"><?= (int)($employee['dias_tomados'] ?? 0) ?></td>
                    <td class="text-end fw-bold <?= ($employee['dias_disponibles'] ?? 0) < 0 ? 'text-danger' : (($employee['dias_disponibles'] ?? 0) > 0 ? 'text-success' : 'text-muted') ?>"><?= $employee['dias_disponibles'] === null ? '—' : (int)$employee['dias_disponibles'] ?></td>
                    <?php if ($canManage): ?>
                    <td class="text-nowrap">
                        <button class="btn btn-sm btn-outline-primary" type="button" onclick='abrirNuevaVacacion(<?= json_encode($employee, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)' title="Asignar vacaciones"><i class="bi bi-calendar-plus"></i></button>
                        <button class="btn btn-sm btn-outline-secondary" type="button" onclick='abrirDerecho(<?= (int)$employee['admin_user_id'] ?>, <?= json_encode((string)($employee['nombre'] ?? '')) ?>, <?= (int)($right['dias'] ?? 0) ?>)' title="Revisar derecho anual"><i class="bi bi-sliders"></i></button>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-muted">Los derechos proporcionales basados en asistencias se muestran para revisión cuando los registros pueden estar incompletos. No se inventan fechas de ingreso ni CUIL.</div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <strong>Calendario de vacaciones</strong>
        <?php if ($vista === 'mes'): ?>
            <?php $monthDate = new DateTimeImmutable($mes . '-01'); ?>
            <div class="d-flex gap-2 align-items-center">
                <a class="btn btn-sm btn-outline-secondary" href="?periodo=<?= $periodo ?>&vista=mes&mes=<?= $monthDate->modify('-1 month')->format('Y-m') ?>">‹</a>
                <strong><?= htmlspecialchars(ucfirst($monthNames[(int)$monthDate->format('n') - 1]) . ' ' . $monthDate->format('Y')) ?></strong>
                <a class="btn btn-sm btn-outline-secondary" href="?periodo=<?= $periodo ?>&vista=mes&mes=<?= $monthDate->modify('+1 month')->format('Y-m') ?>">›</a>
                <a class="btn btn-sm btn-outline-primary" href="/admin/empleados/vacaciones?periodo=<?= date('Y') ?>&vista=mes&mes=<?= date('Y-m') ?>">Hoy</a>
            </div>
        <?php else: ?><strong><?= $periodo ?></strong><?php endif; ?>
    </div>
    <div class="card-body">
        <?php if ($canManage): ?><div class="small text-muted mb-2">Seleccioná una fecha inicial y otra final para preparar un tramo. Los días legales se cuentan corridos e incluyen fines de semana y feriados.</div><?php endif; ?>
        <?php $months = [];
        if ($vista === 'anual') { for ($m=1;$m<=12;$m++) $months[] = new DateTimeImmutable(sprintf('%04d-%02d-01',$periodo,$m)); }
        else $months[] = new DateTimeImmutable($mes . '-01'); ?>
        <div class="row g-3">
        <?php foreach ($months as $monthDate): $first=$monthDate->modify('first day of this month'); $last=$monthDate->modify('last day of this month'); $col=$vista==='anual'?'col-12 col-sm-6 col-xl-4':'col-12'; ?>
            <div class="<?= $col ?>">
                <div class="border rounded p-2 h-100">
                    <?php if ($vista==='anual'): ?><div class="fw-semibold text-center mb-2"><?= htmlspecialchars(ucfirst($monthNames[(int)$first->format('n')-1])) ?></div><?php endif; ?>
                    <div class="vac-calendar">
                        <?php foreach (['Lu','Ma','Mi','Ju','Vi','Sa','Do'] as $weekday): ?><div class="vac-weekday"><?= $weekday ?></div><?php endforeach; ?>
                        <?php $offset=(int)$first->format('N')-1; for($blank=0;$blank<$offset;$blank++): ?><div class="vac-day vac-empty"></div><?php endfor; ?>
                        <?php for($day=1;$day<=(int)$first->format('t');$day++):
                            $date=$first->setDate((int)$first->format('Y'),(int)$first->format('m'),$day)->format('Y-m-d');
                            $dayEvents=array_values(array_filter($calendarVacations,static fn(array $v):bool=>$date>=(string)$v['fecha_inicio']&&$date<=(string)$v['fecha_fin']));
                            $dayHolidays=$calendarHolidaysByDate[$date]??[];
                        ?>
                            <div class="vac-day <?= $dayHolidays?'vac-holiday':'' ?> <?= $canManage && $date >= date('Y-m-d') ? 'vac-selectable' : '' ?>" <?= $canManage && $date >= date('Y-m-d') ? 'role="button" tabindex="0" onclick="selectVacationDate(this)" data-date="' . htmlspecialchars($date) . '"' : '' ?> title="<?= $dayHolidays ? htmlspecialchars(implode(', ', array_column($dayHolidays,'descripcion'))) : '' ?>">
                                <span class="vac-day-number"><?= $day ?></span>
                                <?php foreach ($dayEvents as $event): $eventColor=$employeeColor((int)$event['admin_user_id']); $eventState=(string)($event['estado']??''); ?>
                                    <span class="vac-chip <?= $eventState==='cancelado'?'vac-cancelled':'' ?>" style="--employee-color:<?= htmlspecialchars($eventColor) ?>" title="<?= htmlspecialchars((string)($event['empleado_nombre']??'').' · '.($stateLabels[$eventState]??$eventState)) ?>"><?= htmlspecialchars(mb_substr((string)($event['empleado_nombre']??''),0,13)) ?></span>
                                <?php endforeach; ?>
                                <?php foreach ($dayHolidays as $holiday): ?><span class="vac-holiday-label" title="<?= htmlspecialchars((string)$holiday['jurisdiccion']) ?>">Feriado</span><?php endforeach; ?>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
        <div class="small text-muted mt-2">El calendario muestra fechas y reservas; los cálculos guardados de cada licencia son días corridos.</div>
    </div>
</div>

<div class="card shadow-sm mb-3" id="vacaciones-asignaciones">
    <div class="card-header bg-white fw-semibold d-flex flex-wrap justify-content-between gap-2">
        <span>Asignaciones del período <?= $periodo ?></span>
        <span class="small"><span class="badge bg-secondary">Borradores <?= $draftCount ?></span> <span class="badge bg-primary">Confirmadas/activas <?= $confirmedCount ?></span> <span class="badge bg-dark">Canceladas <?= $cancelledCount ?></span></span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>Empleado</th><th>Tramo</th><th>Días</th><th>Reintegro</th><th>Estado</th><th>Observaciones</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php if (!$vacations): ?><tr><td colspan="7" class="text-center text-muted py-3">No hay vacaciones cargadas para el período.</td></tr><?php endif; ?>
            <?php foreach ($vacations as $vacation):
                $state=(string)($vacation['estado']??'');
                $employeeForVacation=null;
                foreach ($employees as $candidate) if ((int)$candidate['admin_user_id']===(int)$vacation['admin_user_id']) { $employeeForVacation=$candidate; break; }
                $phone=preg_replace('/\D/','',(string)($employeeForVacation['telefono']??''))??'';
                $waText='Hola '.(string)($vacation['empleado_nombre']??'').'. Te informamos que tus vacaciones del período '.(int)$vacation['periodo'].' están programadas desde '.$dateFmt((string)$vacation['fecha_inicio']).' hasta '.$dateFmt((string)$vacation['fecha_fin']).', por '.(int)$vacation['dias_corridos'].' días corridos. Tu reincorporación está prevista para el '.$dateFmt((string)$vacation['fecha_reintegro']).' a las '.((string)($vacation['hora_reintegro']??'horario pendiente')).'. PerfuShopping.';
            ?>
                <tr class="<?= $state==='cancelado'?'text-muted':'' ?>">
                    <td><strong><?= htmlspecialchars((string)($vacation['empleado_nombre']??'')) ?></strong><div class="small text-muted"><?= htmlspecialchars((string)($vacation['sector_snapshot']??'')) ?><?= !empty($vacation['sucursal_nombre_snapshot'])?' · '.htmlspecialchars((string)$vacation['sucursal_nombre_snapshot']):'' ?></div></td>
                    <td class="text-nowrap"><?= $dateFmt((string)$vacation['fecha_inicio']) ?> – <?= $dateFmt((string)$vacation['fecha_fin']) ?></td>
                    <td><?= (int)$vacation['dias_corridos'] ?> corridos</td>
                    <td><?= $dateFmt((string)$vacation['fecha_reintegro']) ?><?= !empty($vacation['hora_reintegro'])?' · '.htmlspecialchars(substr((string)$vacation['hora_reintegro'],0,5)):'' ?></td>
                    <td><span class="badge bg-<?= ['borrador'=>'secondary','planificado'=>'primary','notificado'=>'info','en_curso'=>'warning','finalizado'=>'success','cancelado'=>'dark'][$state]??'secondary' ?>"><?= htmlspecialchars($stateLabels[$state]??$state) ?></span></td>
                    <td class="small"><?= nl2br(htmlspecialchars((string)($vacation['observaciones']??''))) ?></td>
                    <td class="text-nowrap">
                        <?php if ($canManage && in_array($state,['borrador','planificado'],true)): ?>
                            <button class="btn btn-sm btn-outline-primary" type="button" onclick='editarVacacion(<?= json_encode($vacation,JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP) ?>)' title="Editar"><i class="bi bi-pencil"></i></button>
                        <?php endif; ?>
                        <a class="btn btn-sm btn-outline-secondary" href="/admin/empleados/vacaciones/nota/<?= (int)$vacation['id'] ?>" title="Descargar notificación PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                        <?php if ($phone !== ''): ?><a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener" href="https://wa.me/<?= htmlspecialchars($phone) ?>?text=<?= rawurlencode($waText) ?>" title="Abrir WhatsApp con mensaje preparado; no confirma el envío"><i class="bi bi-whatsapp"></i></a><?php endif; ?>
                        <?php if ($canManage && in_array($state,['borrador','planificado','notificado','en_curso'],true)): ?>
                            <?php if ($state==='planificado'): ?>
                                <form class="d-inline" method="post" action="/admin/empleados/vacaciones/notificar"><input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$vacation['id'] ?>"><input type="hidden" name="medio" value="impresa"><button class="btn btn-sm btn-outline-info" title="Registrar notificación"><i class="bi bi-send"></i></button></form>
                                <?php if ($phone !== ''): ?><form class="d-inline" method="post" action="/admin/empleados/vacaciones/notificar"><input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$vacation['id'] ?>"><input type="hidden" name="medio" value="whatsapp"><button class="btn btn-sm btn-outline-success" title="Registrar que enviaste el mensaje por WhatsApp"><i class="bi bi-check2"></i></button></form><?php endif; ?>
                            <?php elseif ($state==='notificado'): ?>
                                <form class="d-inline" method="post" action="/admin/empleados/vacaciones/estado"><input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>"><input type="hidden" name="periodo" value="<?= $periodo ?>"><input type="hidden" name="id" value="<?= (int)$vacation['id'] ?>"><input type="hidden" name="estado" value="en_curso"><button class="btn btn-sm btn-outline-warning" title="Marcar en curso"><i class="bi bi-sun"></i></button></form>
                            <?php elseif ($state==='en_curso'): ?>
                                <form class="d-inline" method="post" action="/admin/empleados/vacaciones/estado"><input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>"><input type="hidden" name="periodo" value="<?= $periodo ?>"><input type="hidden" name="id" value="<?= (int)$vacation['id'] ?>"><input type="hidden" name="estado" value="finalizado"><button class="btn btn-sm btn-outline-success" title="Finalizar"><i class="bi bi-check2-circle"></i></button></form>
                            <?php endif; ?>
                            <form class="d-inline" method="post" action="/admin/empleados/vacaciones/estado" onsubmit="return pedirMotivoVacaciones(this)"><input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>"><input type="hidden" name="periodo" value="<?= $periodo ?>"><input type="hidden" name="id" value="<?= (int)$vacation['id'] ?>"><input type="hidden" name="estado" value="cancelado"><input type="hidden" name="motivo_cancelacion"><button class="btn btn-sm btn-outline-danger" title="Cancelar"><i class="bi bi-x-circle"></i></button></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canManage): ?>
<div class="row g-3 mb-3">
    <div class="col-xl-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Cupos simultáneos · <?= $periodo ?></div>
            <div class="card-body">
                <form method="post" action="/admin/empleados/vacaciones/cupo" class="row g-2 align-items-end mb-3">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>"><input type="hidden" name="periodo" value="<?= $periodo ?>">
                    <div class="col-sm-3"><label class="form-label small">Sector</label><input class="form-control form-control-sm" name="sector" value="Ventas" maxlength="80" required></div>
                    <div class="col-sm-3"><label class="form-label small">Sucursal</label><select class="form-select form-select-sm" name="sucursal_id"><option value="0">Todas</option><?php foreach($sucursales as $branch): ?><option value="<?= (int)$branch['id'] ?>"><?= htmlspecialchars((string)$branch['nomsuc']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-sm-2"><label class="form-label small">Máx. simult.</label><input class="form-control form-control-sm" type="number" min="0" name="max_simultaneos" value="1"></div>
                    <div class="col-sm-2"><label class="form-label small">Mín. activos</label><input class="form-control form-control-sm" type="number" min="0" name="minimo_activos" value="0"></div>
                    <div class="col-sm-2"><label class="form-label small">Mín. días/tramo</label><input class="form-control form-control-sm" type="number" min="1" max="60" name="dias_min_tramo" value="1"></div>
                    <div class="col-sm-2"><button class="btn btn-accent btn-sm w-100">Guardar</button></div>
                    <div class="col-12"><div class="form-check"><input class="form-check-input" id="bloquearCupo" type="checkbox" name="bloquear_exceso" value="1" checked><label class="form-check-label small" for="bloquearCupo">Bloquear excedentes (si no se marca, solo advertir)</label></div></div>
                </form>
                <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Sector</th><th>Sucursal</th><th>Máx.</th><th>Mín. activos</th><th>Mín. días/tramo</th><th>Modo</th></tr></thead><tbody>
                    <?php if(!$cupos): ?><tr><td colspan="6" class="text-muted">Sin cupos configurados.</td></tr><?php endif; ?>
                    <?php foreach($cupos as $cupo): ?><tr><td><?= htmlspecialchars((string)$cupo['sector']) ?></td><td><?= htmlspecialchars((string)($cupo['sucursal_nombre']??'Todas')) ?></td><td><?= (int)$cupo['max_simultaneos']>0?(int)$cupo['max_simultaneos']:'Sin límite' ?></td><td><?= (int)$cupo['minimo_activos'] ?></td><td><?= (int)($cupo['dias_min_tramo']??1) ?></td><td><?= (int)$cupo['bloquear_exceso']?'Bloquea':'Advierte' ?></td></tr><?php endforeach; ?>
                </tbody></table></div>
            </div>
        </div>
    </div>
    <div class="col-xl-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Feriados configurados · <?= $periodo ?></div>
            <div class="card-body">
                <form method="post" action="/admin/empleados/vacaciones/feriado/guardar" class="row g-2 align-items-end mb-3">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>">
                    <div class="col-sm-3"><label class="form-label small">Fecha</label><input class="form-control form-control-sm" type="date" name="fecha" required></div>
                    <div class="col-sm-3"><label class="form-label small">Descripción</label><input class="form-control form-control-sm" name="descripcion" maxlength="180" required></div>
                    <div class="col-sm-2"><label class="form-label small">Tipo</label><select class="form-select form-select-sm" name="tipo"><option value="nacional">Nacional</option><option value="provincial">Provincial</option><option value="local">Local</option><option value="no_laborable">No laborable</option></select></div>
                    <div class="col-sm-2"><label class="form-label small">Jurisdicción</label><input class="form-control form-control-sm" name="jurisdiccion" value="Argentina" maxlength="100" required></div>
                    <div class="col-sm-2"><button class="btn btn-accent btn-sm w-100">Agregar</button></div>
                </form>
                <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Fecha</th><th>Descripción</th><th>Tipo / jurisdicción</th><th></th></tr></thead><tbody>
                    <?php if(!$holidaysYear): ?><tr><td colspan="4" class="text-muted">No hay feriados cargados. No se agregan fechas por defecto.</td></tr><?php endif; ?>
                    <?php foreach($holidaysYear as $holiday): ?><tr><td><?= $dateFmt((string)$holiday['fecha']) ?></td><td><?= htmlspecialchars((string)$holiday['descripcion']) ?></td><td><?= htmlspecialchars((string)$holiday['tipo'].' · '.(string)$holiday['jurisdiccion']) ?></td><td><form method="post" action="/admin/empleados/vacaciones/feriado/eliminar" onsubmit="return confirm('¿Eliminar este feriado?')"><input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$holiday['id'] ?>"><input type="hidden" name="periodo" value="<?= $periodo ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr><?php endforeach; ?>
                </tbody></table></div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canManage): ?>
<div class="modal fade" id="vacacionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <form method="post" action="/admin/empleados/vacaciones/guardar">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>"><input type="hidden" name="id" id="vacacionId" value="0"><input type="hidden" name="periodo" value="<?= $periodo ?>">
            <div class="modal-header"><h5 class="modal-title" id="vacacionModalTitle">Asignar vacaciones</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Empleado</label><select class="form-select" name="admin_user_id" id="vacacionEmpleado" required><option value="">Seleccionar…</option><?php foreach($employees as $employee): ?><option value="<?= (int)$employee['admin_user_id'] ?>" data-sucursal="<?= (int)($employee['sucursal_trabajo_id']??0) ?>"><?= htmlspecialchars((string)($employee['nombre']??$employee['username']??'')) ?> · <?= htmlspecialchars((string)($employee['sector_label']??'')) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-3"><label class="form-label">Fecha inicio</label><input class="form-control" type="date" name="fecha_inicio" id="vacacionInicio" required></div>
                    <div class="col-md-3"><label class="form-label">Días corridos</label><input class="form-control" type="number" name="dias_corridos" id="vacacionDias" min="1" max="60" required></div>
                    <div class="col-md-4"><label class="form-label">Fecha final (inclusive)</label><input class="form-control" id="vacacionFinPreview" readonly></div>
                    <div class="col-md-4"><label class="form-label">Reincorporación</label><input class="form-control" type="date" name="fecha_reintegro" id="vacacionReintegro"></div>
                    <div class="col-md-4"><label class="form-label">Hora reincorporación</label><input class="form-control" type="time" name="hora_reintegro" id="vacacionHora"></div>
                    <div class="col-md-6"><label class="form-label">Sucursal</label><select class="form-select" name="sucursal_id" id="vacacionSucursal"><option value="0">Sin sucursal configurada</option><?php foreach($sucursales as $branch): ?><option value="<?= (int)$branch['id'] ?>"><?= htmlspecialchars((string)$branch['nomsuc']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-6"><label class="form-label">Estado inicial</label><select class="form-select" name="estado" id="vacacionEstado"><option value="planificado">Planificado</option><option value="borrador">Borrador</option></select></div>
                    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="fraccionamiento_aceptado" value="1" id="fraccionamientoAceptado"><label class="form-check-label" for="fraccionamientoAceptado">Confirmo que el fraccionamiento del período fue acordado y revisado</label></div></div>
                    <div class="col-12"><label class="form-label">Observaciones</label><textarea class="form-control" name="observaciones" id="vacacionObservaciones" rows="2"></textarea></div>
                    <div class="col-12"><div id="vacacionBalanceInfo" class="alert alert-light small mb-0">Al seleccionar empleado y período se valida el saldo disponible.</div></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-outline-secondary" type="submit" onclick="document.getElementById('vacacionEstado').value='borrador'">Guardar borrador</button><button class="btn btn-accent" type="submit" onclick="document.getElementById('vacacionEstado').value='planificado'">Confirmar planificación</button></div>
        </form>
    </div></div>
</div>

<div class="modal fade" id="derechoModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="post" action="/admin/empleados/vacaciones/derecho">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>"><input type="hidden" name="periodo" value="<?= $periodo ?>"><input type="hidden" name="admin_user_id" id="derechoEmpleadoId">
        <div class="modal-header"><h5 class="modal-title">Revisar días correspondientes</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><p id="derechoEmpleadoNombre" class="fw-semibold"></p><label class="form-label">Días confirmados por administración</label><input class="form-control" type="number" name="dias_corresponden" min="0" max="60" required><label class="form-label mt-3">Motivo / respaldo de la corrección</label><textarea class="form-control" name="motivo" maxlength="500" required></textarea><div class="form-text">Usá este ajuste cuando falte asistencia o deba aplicarse una condición legal/convenio revisada.</div></div>
        <div class="modal-footer"><button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-accent">Guardar revisión</button></div>
    </form>
</div></div></div>
<?php endif; ?>

<style>
.vac-calendar{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:2px}.vac-weekday{text-align:center;font-size:.7rem;color:#6c757d;font-weight:600;padding:3px 0}.vac-day{min-height:70px;border:1px solid #e5e7eb;border-radius:4px;padding:3px;overflow:hidden;background:#fff}.vac-day-number{font-size:.7rem;font-weight:700;display:block}.vac-empty{background:#f8f9fa;border-color:transparent}.vac-selectable{cursor:pointer}.vac-selectable:hover{outline:2px solid #e0c16c;outline-offset:-2px}.vac-holiday{background:#e9ecef}.vac-holiday-label{display:block;font-size:.55rem;color:#5c636a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.vac-chip{display:block;border-left:3px solid var(--employee-color);background:color-mix(in srgb,var(--employee-color) 13%,white);border-radius:2px;padding:1px 2px;margin-top:2px;font-size:.55rem;line-height:1.1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.vac-chip.vac-cancelled{border-color:#6c757d;background:#e9ecef;text-decoration:line-through;color:#6c757d}@media(max-width:576px){.vac-day{min-height:52px;padding:2px}.vac-chip{font-size:.45rem}.vac-weekday{font-size:.6rem}}
</style>
<script>
const vacFeridados = <?= json_encode(array_map(static fn(array $h): string => (string)$h['fecha'], $calendarHolidays), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>;
const vacacionesEmpleadoInfo = <?= json_encode($employeeQuickInfo, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>;
function selectVacationDate(el) {
    const date = el.dataset.date;
    const start = document.getElementById('vacacionInicio');
    const days = document.getElementById('vacacionDias');
    if (!start.value || window.vacationRangeStart) {
        window.vacationRangeStart = date;
        start.value = date;
        days.value = '1';
        recalcVacationRange();
        return;
    }
    let first = start.value;
    let last = date;
    if (last < first) { first = date; last = start.value; }
    start.value = first;
    const delta = Math.round((new Date(last+'T00:00:00')-new Date(first+'T00:00:00'))/86400000)+1;
    days.value = String(delta);
    window.vacationRangeStart = null;
    recalcVacationRange();
    const modal = new bootstrap.Modal(document.getElementById('vacacionModal'));
    document.getElementById('vacacionEstado').value = 'planificado';
    modal.show();
}
function recalcVacationRange() {
    const startValue = document.getElementById('vacacionInicio').value;
    const count = parseInt(document.getElementById('vacacionDias').value || '0', 10);
    if (!startValue || count < 1) return;
    const start = new Date(startValue + 'T00:00:00');
    const end = new Date(start); end.setDate(end.getDate()+count-1);
    const fmt = d => d.toISOString().slice(0,10);
    document.getElementById('vacacionFinPreview').value = fmt(end);
    let reintegro = new Date(end); reintegro.setDate(reintegro.getDate()+1);
    while (reintegro.getDay() === 0 || vacFeridados.includes(fmt(reintegro))) reintegro.setDate(reintegro.getDate()+1);
    document.getElementById('vacacionReintegro').value = fmt(reintegro);
}
function abrirNuevaVacacion(employee) {
    const form = document.querySelector('#vacacionModal form');
    form.reset();
    document.getElementById('vacacionId').value = '0';
    document.getElementById('vacacionModalTitle').textContent = 'Asignar vacaciones';
    document.getElementById('vacacionEstado').value = 'planificado';
    document.getElementById('vacacionInicio').value = '';
    document.getElementById('vacacionDias').value = '';
    document.getElementById('vacacionFinPreview').value = '';
    if (employee) {
        document.getElementById('vacacionEmpleado').value = String(employee.admin_user_id || '');
        document.getElementById('vacacionSucursal').value = String(employee.sucursal_trabajo_id || '0');
        const avail = employee.dias_disponibles;
        document.getElementById('vacacionBalanceInfo').textContent = employee.right && employee.right.dias !== null
            ? 'Días correspondientes: ' + employee.right.dias + ' · saldo disponible: ' + (avail === null ? 'revisar' : avail)
            : 'Fecha de ingreso o asistencia pendiente de revisar; guardá un borrador o corregí el derecho anual.';
    } else {
        actualizarEmpleadoVacaciones();
    }
    window.vacationRangeStart = null;
    new bootstrap.Modal(document.getElementById('vacacionModal')).show();
}
function actualizarEmpleadoVacaciones() {
    const select = document.getElementById('vacacionEmpleado');
    const info = vacacionesEmpleadoInfo[select.value];
    if (!info) {
        document.getElementById('vacacionBalanceInfo').textContent = 'Seleccioná empleado y período para revisar el saldo.';
        return;
    }
    if (Number(info.sucursal_id || 0) > 0) document.getElementById('vacacionSucursal').value = String(info.sucursal_id);
    document.getElementById('vacacionBalanceInfo').textContent = info.dias === null
        ? 'No hay derecho anual calculable todavía. Cargá la fecha de ingreso o revisá manualmente el derecho.'
        : 'Días correspondientes: ' + info.dias + ' · saldo disponible: ' + (info.disponibles === null ? 'revisar' : info.disponibles);
}
function editarVacacion(v) {
    abrirNuevaVacacion();
    document.getElementById('vacacionModalTitle').textContent = 'Editar vacaciones';
    document.getElementById('vacacionId').value = v.id || '0';
    document.getElementById('vacacionEmpleado').value = String(v.admin_user_id || '');
    document.getElementById('vacacionInicio').value = v.fecha_inicio || '';
    document.getElementById('vacacionDias').value = String(v.dias_corridos || 1);
    document.getElementById('vacacionFinPreview').value = v.fecha_fin || '';
    document.getElementById('vacacionReintegro').value = v.fecha_reintegro || '';
    document.getElementById('vacacionHora').value = (v.hora_reintegro || '').slice(0,5);
    document.getElementById('vacacionSucursal').value = String(v.sucursal_id || '0');
    document.getElementById('vacacionEstado').value = v.estado || 'planificado';
    document.getElementById('fraccionamientoAceptado').checked = Number(v.fraccionamiento_aceptado || 0) === 1;
    document.getElementById('vacacionObservaciones').value = v.observaciones || '';
    window.vacationRangeStart = null;
}
function abrirDerecho(id, nombre, dias) {
    document.getElementById('derechoEmpleadoId').value = String(id);
    document.getElementById('derechoEmpleadoNombre').textContent = nombre;
    document.querySelector('#derechoModal input[name="dias_corresponden"]').value = String(dias || 0);
    new bootstrap.Modal(document.getElementById('derechoModal')).show();
}
function pedirMotivoVacaciones(form) {
    const motivo = prompt('Motivo de cancelación de las vacaciones:');
    if (!motivo || !motivo.trim()) return false;
    form.querySelector('input[name="motivo_cancelacion"]').value = motivo.trim();
    return true;
}
document.getElementById('vacacionInicio')?.addEventListener('change', recalcVacationRange);
document.getElementById('vacacionDias')?.addEventListener('input', recalcVacationRange);
document.getElementById('vacacionEmpleado')?.addEventListener('change', actualizarEmpleadoVacaciones);
</script>
