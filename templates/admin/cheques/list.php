<?php
use Perfushopping\Web\Support\Format;

$list = $list ?? [];
$tipo = (string)($tipo ?? '');
$estado = (string)($estado ?? '');
$q = (string)($q ?? '');
$sort = (string)($sort ?? 'vencimiento');
$order = (string)($order ?? 'asc');
$modo = (string)($modo ?? 'lista');
$mes = (string)($mes ?? date('Y-m'));
$chequesCalendario = $chequesCalendario ?? [];
$totalPendienteCalendario = (int)($totalPendienteCalendario ?? 0);
$totalCobradoCalendario = (int)($totalCobradoCalendario ?? 0);
$cantidadCalendario = (int)($cantidadCalendario ?? 0);
$estadosDisponibles = ['' => 'Todos', 'en_cartera' => 'En cartera', 'emitido' => 'Emitido', 'entregado' => 'Entregado', 'depositado' => 'Depositado', 'cobrado' => 'Cobrado', 'rechazado' => 'Rechazado', 'anulado' => 'Anulado'];

$mesDate = DateTimeImmutable::createFromFormat('!Y-m', $mes) ?: new DateTimeImmutable(date('Y-m-01'));
$mesInicio = $mesDate->modify('first day of this month');
$diasMes = (int)$mesInicio->format('t');
$offsetMes = (int)$mesInicio->format('w');
$espaciosFinales = (7 - (($offsetMes + $diasMes) % 7)) % 7;
$nombreMeses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$tituloMes = ucfirst($nombreMeses[(int)$mesInicio->format('n') - 1]) . ' ' . $mesInicio->format('Y');
$queryCalendario = ['vista' => 'calendario', 'mes' => $mes];
$queryLista = ['vista' => 'lista'];
foreach (['tipo' => $tipo, 'estado' => $estado, 'q' => $q] as $key => $value) {
    if ($value !== '') {
        $queryCalendario[$key] = $value;
        $queryLista[$key] = $value;
    }
}
$urlMes = static function (DateTimeImmutable $fecha) use ($tipo, $estado, $q): string {
    $query = ['vista' => 'calendario', 'mes' => $fecha->format('Y-m')];
    foreach (['tipo' => $tipo, 'estado' => $estado, 'q' => $q] as $key => $value) {
        if ($value !== '') $query[$key] = $value;
    }
    return '/admin/cheques?' . http_build_query($query);
};

$hoy = date('Y-m-d');
$estadosFinales = ['cobrado', 'rechazado', 'anulado', 'compensado', 'debitado'];
$esEnFecha = static function (array $c) use ($hoy, $estadosFinales): bool {
    $ven = substr((string)($c['fecha_vencimiento'] ?? ''), 0, 10);
    $emi = substr((string)($c['fecha_emision'] ?? ''), 0, 10);
    if ($ven === '' || $ven === '0000-00-00') {
        return false;
    }
    if (in_array((string)($c['estado'] ?? ''), $estadosFinales, true)) {
        return false;
    }
    if ($emi !== '' && $emi !== '0000-00-00' && $emi > $hoy) {
        return false;
    }
    return $ven >= $hoy;
};

$propios = array_values(array_filter($list, static fn ($c) => ($c['tipo'] ?? '') === 'propio'));
$terceros = array_values(array_filter($list, static fn ($c) => ($c['tipo'] ?? '') === 'tercero'));
$mostrarPropios = $tipo !== 'tercero';
$mostrarTerceros = $tipo !== 'propio';
$badgeMap = ['en_cartera' => 'secondary', 'emitido' => 'info', 'entregado' => 'warning', 'depositado' => 'primary', 'cobrado' => 'success', 'rechazado' => 'danger', 'anulado' => 'dark'];

$preserve = [];
if ($estado !== '') $preserve['estado'] = $estado;
if ($q !== '') $preserve['q'] = $q;
if ($tipo !== '') $preserve['tipo'] = $tipo;
$sortUrl = static fn (string $col) => '/admin/cheques?' . http_build_query(array_merge($preserve, [
    'sort' => $col,
    'order' => ($sort === $col && $order === 'asc') ? 'desc' : 'asc',
]));
$th = static function (string $col, string $label) use ($sortUrl, $sort, $order): string {
    $arrow = '';
    if ($sort === $col) {
        $arrow = $order === 'asc' ? ' <i class="bi bi-arrow-up small"></i>' : ' <i class="bi bi-arrow-down small"></i>';
    }
    return '<th><a class="text-decoration-none text-body fw-semibold" href="' . htmlspecialchars($sortUrl($col)) . '">' . $label . $arrow . '</a></th>';
};

$renderTabla = static function (array $rows, string $tipoTabla) use ($th, $esEnFecha, $badgeMap): void {
    $esPropio = $tipoTabla === 'propio';
    ?>
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2 px-3">
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0 cheques-densas">
                    <thead>
                        <tr>
                            <?= $th('id', '#') ?>
                            <th>Banco</th>
                            <th>N° Cheque</th>
                            <?= $th('titular', 'Proveedor / Titular') ?>
                            <th><?= $esPropio ? 'Concepto' : 'Quién entregó' ?></th>
                            <th class="text-end">Monto</th>
                            <?= $th('emision', 'Emisión') ?>
                            <?= $th('vencimiento', 'Vencimiento') ?>
                            <th>Estado</th>
                            <th style="width:72px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$rows): ?>
                            <tr><td colspan="10" class="text-muted text-center">Sin cheques.</td></tr>
                        <?php else: ?>
                            <?php foreach ($rows as $c):
                                $enFecha = $esEnFecha($c); ?>
                                <tr class="<?= $enFecha ? 'fila-en-fecha' : '' ?>">
                                    <td class="text-muted"><?= (int)($c['id'] ?? 0) ?></td>
                                    <td><?= htmlspecialchars((string)($c['banco_emisor'] ?? '')) ?></td>
                                    <td><?= htmlspecialchars((string)($c['numero_cheque'] ?? '')) ?></td>
                                    <td><?= htmlspecialchars((string)($c['titular'] ?? '')) ?></td>
                                    <td class="text-truncate" style="max-width:180px"><?= htmlspecialchars((string)($c[$esPropio ? 'concepto' : 'quien_entrego'] ?? '')) ?></td>
                                    <td class="text-end fw-bold"><?= Format::moneyFromCents((int)($c['monto_cents'] ?? 0)) ?></td>
                                    <td><?= htmlspecialchars(substr((string)($c['fecha_emision'] ?? ''), 0, 10)) ?></td>
                                    <td class="fw-semibold">
                                        <?= htmlspecialchars(substr((string)($c['fecha_vencimiento'] ?? ''), 0, 10)) ?>
                                        <?php if ($enFecha): ?>
                                            <span class="badge bg-success">En fecha</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-<?= $badgeMap[$c['estado'] ?? 'en_cartera'] ?? 'secondary' ?>"><?= htmlspecialchars((string)($c['estado'] ?? '')) ?></span></td>
                                    <td class="text-nowrap">
                                        <a class="btn btn-sm btn-outline-secondary py-0 px-1" href="/admin/cheques/<?= (int)($c['id'] ?? 0) ?>" title="Ver"><i class="bi bi-eye"></i></a>
                                        <a class="btn btn-sm btn-outline-primary py-0 px-1" href="/admin/cheques/<?= (int)($c['id'] ?? 0) ?>/editar" title="Editar"><i class="bi bi-pencil"></i></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php
};
?>
<style>
.cheques-densas > thead > tr > th,
.cheques-densas > tbody > tr > td {
    padding: 0.1rem 0.35rem;
    line-height: 1.25;
    vertical-align: middle;
    white-space: nowrap;
}
.cheques-densas > tbody > tr.fila-en-fecha > td {
    background-color: #d1e7dd;
}
.cheques-densas > thead > tr > th > a {
    color: inherit;
}
.cheque-calendar-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 4px;
}
.cheque-calendar-weekdays { margin-bottom: 4px; }
.cheque-calendar-weekdays > div { text-align: center; font-size: .8rem; font-weight: 600; color: #6c757d; padding: 5px 2px; }
.cheque-calendar-day {
    min-height: 100px;
    padding: 7px;
    border: 1px solid #dee2e6;
    border-radius: 6px;
    background: #fff;
}
.cheque-calendar-day.has-cheques { background: #eaf3ff; border-color: #9ec5fe; }
.cheque-calendar-day.has-cobrado { background: #d1e7dd; border-color: #75b798; }
.cheque-calendar-day.has-parcial { background: #fff3cd; border-color: #ffda6a; }
.cheque-calendar-empty { border-color: transparent; background: transparent; }
.cheque-calendar-amount { margin-top: 10px; font-size: .95rem; font-weight: 700; overflow-wrap: anywhere; }
.cheque-calendar-details { border-top: 1px solid rgba(0,0,0,.1); margin-top: 6px; padding-top: 4px; }
.cheque-calendar-check { border-bottom: 1px solid rgba(0,0,0,.08); padding: 4px 0; font-size: .75rem; line-height: 1.3; overflow-wrap: anywhere; }
.cheque-calendar-check:last-child { border-bottom: 0; }
@media (max-width: 576px) {
    .cheque-calendar-grid { gap: 2px; }
    .cheque-calendar-weekdays > div { font-size: .65rem; }
    .cheque-calendar-day { min-height: 74px; padding: 4px; font-size: .8rem; }
    .cheque-calendar-day .badge { font-size: .6rem; }
    .cheque-calendar-amount { margin-top: 7px; font-size: .68rem; }
    .cheque-calendar-day .small { font-size: .6rem; }
    .cheque-calendar-check { font-size: .62rem; }
}
</style>

<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1">Cheques</h4>
        <p class="text-muted small mb-0">Importes agrupados por fecha de vencimiento · resaltado en verde = <strong>en fecha para cobrar/pagar</strong></p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-primary btn-sm" href="/admin/cheques/emitir?tipo=tercero"><i class="bi bi-plus-lg"></i> Cheque de tercero</a>
        <a class="btn btn-accent btn-sm" href="/admin/cheques/emitir"><i class="bi bi-plus-lg"></i> Emitir cheque propio</a>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="get" action="/admin/cheques" class="row g-2">
            <?php if ($tipo !== ''): ?>
                <input type="hidden" name="tipo" value="<?= htmlspecialchars($tipo) ?>" />
            <?php endif; ?>
            <input type="hidden" name="vista" value="<?= htmlspecialchars($modo) ?>" />
            <?php if ($modo === 'calendario'): ?><input type="hidden" name="mes" value="<?= htmlspecialchars($mes) ?>" /><?php endif; ?>
            <div class="col-lg-3">
                <select class="form-select form-select-sm" name="estado">
                    <?php foreach ($estadosDisponibles as $v => $l): ?>
                        <option value="<?= htmlspecialchars($v) ?>" <?= $estado === $v ? 'selected' : '' ?>><?= htmlspecialchars($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-7">
                <input class="form-control form-control-sm" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Buscar por titular, banco o número" />
            </div>
            <div class="col-lg-2">
                <button class="btn btn-accent btn-sm w-100" type="submit"><i class="bi bi-search"></i> Buscar</button>
            </div>
        </form>
    </div>
</div>

<div class="d-flex justify-content-end mb-3">
    <div class="btn-group btn-group-sm" role="group" aria-label="Vista de cheques">
        <a class="btn <?= $modo === 'lista' ? 'btn-primary' : 'btn-outline-primary' ?>" href="/admin/cheques?<?= htmlspecialchars(http_build_query($queryLista)) ?>"><i class="bi bi-list-ul"></i> Listado</a>
        <a class="btn <?= $modo === 'calendario' ? 'btn-primary' : 'btn-outline-primary' ?>" href="/admin/cheques?<?= htmlspecialchars(http_build_query($queryCalendario)) ?>"><i class="bi bi-calendar3"></i> Calendario mensual</a>
    </div>
</div>

<?php if ($modo === 'calendario'): ?>
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars($urlMes($mesInicio->modify('-1 month'))) ?>" aria-label="Mes anterior"><i class="bi bi-chevron-left"></i></a>
            <div class="text-center">
                <h5 class="fw-bold mb-0"><?= htmlspecialchars($tituloMes) ?></h5>
                <span class="small text-muted"><?= $cantidadCalendario ?> cheque(s) · Pendiente <?= Format::moneyFromCents($totalPendienteCalendario) ?> · Cobrado <?= Format::moneyFromCents($totalCobradoCalendario) ?></span>
            </div>
            <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars($urlMes($mesInicio->modify('+1 month'))) ?>" aria-label="Mes siguiente"><i class="bi bi-chevron-right"></i></a>
        </div>
        <div class="card-body p-2 p-md-3">
            <div class="cheque-calendar-grid cheque-calendar-weekdays">
                <?php foreach (['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'] as $diaNombre): ?>
                    <div><?= htmlspecialchars($diaNombre) ?></div>
                <?php endforeach; ?>
            </div>
            <div class="cheque-calendar-grid">
                <?php for ($blank = 0; $blank < $offsetMes; $blank++): ?><div class="cheque-calendar-day cheque-calendar-empty"></div><?php endfor; ?>
                <?php for ($dia = 1; $dia <= $diasMes; $dia++):
                    $fechaIso = $mesInicio->setDate((int)$mesInicio->format('Y'), (int)$mesInicio->format('n'), $dia)->format('Y-m-d');
                    $chequesDia = $chequesCalendario[$fechaIso] ?? [];
                    $totalDiaCobrado = array_sum(array_map(static fn(array $c): int => (int)($c['monto_cobrado_cents'] ?? 0), $chequesDia));
                    $totalDiaPendiente = array_sum(array_map(static fn(array $c): int => (int)($c['monto_pendiente_cents'] ?? 0), $chequesDia));
                    $claseDia = $chequesDia && $totalDiaPendiente === 0 && $totalDiaCobrado > 0 ? 'has-cobrado' : ($totalDiaCobrado > 0 ? 'has-parcial' : ($chequesDia ? 'has-cheques' : ''));
                ?>
                    <div class="cheque-calendar-day <?= $claseDia ?>">
                        <div class="d-flex justify-content-between align-items-start">
                            <span class="fw-semibold"><?= $dia ?></span>
                            <?php if ($chequesDia): ?><span class="badge bg-primary"><?= count($chequesDia) ?></span><?php endif; ?>
                        </div>
                        <?php if ($chequesDia): ?>
                            <?php if ($totalDiaPendiente > 0): ?><div class="cheque-calendar-amount">Pendiente <?= Format::moneyFromCents($totalDiaPendiente) ?></div><?php endif; ?>
                            <?php if ($totalDiaCobrado > 0): ?><div class="cheque-calendar-amount text-success">Cobrado <?= Format::moneyFromCents($totalDiaCobrado) ?></div><?php endif; ?>
                            <div class="cheque-calendar-details">
                                <?php foreach ($chequesDia as $chequeDia):
                                    $montoCobrado = (int)($chequeDia['monto_cobrado_cents'] ?? 0);
                                    $montoPendiente = (int)($chequeDia['monto_pendiente_cents'] ?? 0);
                                    $fechaCobroRaw = substr((string)($chequeDia['fecha_cobro'] ?? ''), 0, 10);
                                    $fechaCobro = $fechaCobroRaw !== '' && $fechaCobroRaw !== '0000-00-00' ? date('d/m/Y', strtotime($fechaCobroRaw)) : '';
                                    $numeroCheque = trim((string)($chequeDia['numero_cheque'] ?? ''));
                                ?>
                                    <div class="cheque-calendar-check">
                                        <strong>Cheque <?= $numeroCheque !== '' ? '#' . htmlspecialchars($numeroCheque) : '#' . (int)$chequeDia['id'] ?></strong>
                                        <?php if ($montoCobrado > 0): ?>
                                            <div class="text-success">Cobrado <?= Format::moneyFromCents($montoCobrado) ?><?= $fechaCobro !== '' ? ' · ' . htmlspecialchars($fechaCobro) : '' ?></div>
                                        <?php endif; ?>
                                        <?php if ($montoPendiente > 0): ?><div class="text-muted">Sin cobrar <?= Format::moneyFromCents($montoPendiente) ?></div><?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endfor; ?>
                <?php for ($blank = 0; $blank < $espaciosFinales; $blank++): ?><div class="cheque-calendar-day cheque-calendar-empty"></div><?php endfor; ?>
            </div>
        </div>
    </div>
<?php else: ?>
<?php if ($mostrarPropios): ?>
    <div class="d-flex align-items-center gap-2 mb-1">
        <h5 class="fw-bold mb-0">Cheques propios</h5>
        <span class="badge bg-secondary"><?= count($propios) ?></span>
    </div>
    <?= $renderTabla($propios, 'propio') ?>
<?php endif; ?>

<?php if ($mostrarTerceros): ?>
    <div class="d-flex align-items-center gap-2 mb-1">
        <h5 class="fw-bold mb-0">Cheques de terceros</h5>
        <span class="badge bg-secondary"><?= count($terceros) ?></span>
    </div>
    <?= $renderTabla($terceros, 'tercero') ?>
<?php endif; ?>
<?php endif; ?>
