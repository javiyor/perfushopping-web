<?php
$periodo = (int)($periodo ?? date('Y'));
$drafts = $drafts ?? [];
$confirmed = $confirmed ?? [];
$cancelled = $cancelled ?? [];
$autoPrint = !empty($autoPrint);
$dateFmt = static fn(string $date): string => $date !== '' ? date('d/m/Y', strtotime($date)) : '—';
$stateLabel = ['borrador'=>'Borrador','planificado'=>'Planificado','notificado'=>'Notificado','en_curso'=>'En curso','finalizado'=>'Finalizado','cancelado'=>'Cancelado'];
$daysTotal = static fn(array $rows): int => array_sum(array_map(static fn(array $row): int => (int)($row['dias_corridos'] ?? 0), $rows));
$renderRows = static function (array $rows, string $empty) use ($dateFmt, $stateLabel): void { ?>
    <table>
        <thead><tr><th>Empleado</th><th>Sector / sucursal</th><th>Inicio – fin</th><th>Días</th><th>Reincorporación</th><th>Estado</th><th>Observaciones</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="7" class="empty"><?= htmlspecialchars($empty) ?></td></tr><?php endif; ?>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><strong><?= htmlspecialchars((string)($row['empleado_nombre'] ?? '')) ?></strong></td>
                <td><?= htmlspecialchars((string)($row['sector_snapshot'] ?? '')) ?><?= !empty($row['sucursal_nombre_snapshot']) ? '<br><span class="muted">' . htmlspecialchars((string)$row['sucursal_nombre_snapshot']) . '</span>' : '' ?></td>
                <td><?= $dateFmt((string)($row['fecha_inicio'] ?? '')) ?><br>al <?= $dateFmt((string)($row['fecha_fin'] ?? '')) ?></td>
                <td class="center"><?= (int)($row['dias_corridos'] ?? 0) ?></td>
                <td><?= $dateFmt((string)($row['fecha_reintegro'] ?? '')) ?><?= !empty($row['hora_reintegro']) ? '<br><span class="muted">' . htmlspecialchars(substr((string)$row['hora_reintegro'], 0, 5)) . '</span>' : '' ?></td>
                <td><?= htmlspecialchars($stateLabel[(string)($row['estado'] ?? '')] ?? (string)($row['estado'] ?? '')) ?></td>
                <td><?= nl2br(htmlspecialchars((string)($row['observaciones'] ?? ''))) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php }; ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Resumen de vacaciones <?= $periodo ?></title>
    <style>
        @page { size:A4; margin:12mm; }
        * { box-sizing:border-box; }
        body { font-family:Arial,Helvetica,sans-serif; font-size:10px; color:#151515; margin:0 auto; max-width:190mm; }
        .toolbar { display:flex; justify-content:flex-end; gap:8px; margin:12px 0; }
        .toolbar button,.toolbar a { border:1px solid #555; background:#fff; border-radius:4px; padding:6px 10px; color:#111; text-decoration:none; cursor:pointer; }
        .brand { width:190px; height:auto; max-height:58px; object-fit:contain; object-position:left center; }
        .header { border-bottom:2px solid #b89b53; padding-bottom:8px; margin-bottom:12px; display:flex; justify-content:space-between; align-items:center; gap:12px; }
        h1 { font-size:16px; margin:0; text-align:right; }
        h2 { font-size:12px; margin:16px 0 4px; background:#f5f2ea; padding:6px; border-left:3px solid #b89b53; }
        .meta { text-align:right; color:#555; font-size:9px; margin-top:4px; }
        .summary { display:flex; gap:12px; margin:8px 0; font-size:9px; }
        .summary span { border:1px solid #ddd; padding:5px 8px; border-radius:4px; }
        table { width:100%; border-collapse:collapse; table-layout:fixed; font-size:8.5px; }
        th,td { border:1px solid #cfcfcf; padding:5px 4px; vertical-align:top; overflow-wrap:anywhere; }
        th { background:#f1f1f1; text-align:left; }
        .center { text-align:center; }
        .muted { color:#666; }
        .empty { text-align:center; color:#777; padding:10px; }
        .note { margin-top:12px; font-size:8.5px; color:#666; }
        @media print { .toolbar { display:none; } body { max-width:none; } }
    </style>
</head>
<body>
    <?php if ($autoPrint): ?><script>window.addEventListener('load',function(){setTimeout(function(){window.print();},250);});</script><?php endif; ?>
    <div class="toolbar"><button type="button" onclick="window.print()">Imprimir / Guardar PDF</button><a href="/admin/empleados/vacaciones?periodo=<?= $periodo ?>">Volver al organizador</a></div>
    <header class="header">
        <img class="brand" src="/assets/brand/logo-banner.jpg" alt="PerfuShopping" onerror="this.style.display='none'">
        <div><h1>Resumen de vacaciones · <?= $periodo ?></h1><div class="meta">Emitido el <?= date('d/m/Y H:i') ?></div></div>
    </header>

    <div class="summary">
        <span><strong>Borradores:</strong> <?= count($drafts) ?> · <?= $daysTotal($drafts) ?> días</span>
        <span><strong>Confirmadas / activas:</strong> <?= count($confirmed) ?> · <?= $daysTotal($confirmed) ?> días</span>
        <span><strong>Canceladas:</strong> <?= count($cancelled) ?> · <?= $daysTotal($cancelled) ?> días</span>
    </div>

    <h2>Borradores — todavía no reservan cupo</h2>
    <?php $renderRows($drafts, 'No hay borradores para este período.'); ?>
    <h2>Confirmadas, notificadas y en curso</h2>
    <?php $renderRows($confirmed, 'No hay vacaciones confirmadas para este período.'); ?>
    <h2>Canceladas — historial</h2>
    <?php $renderRows($cancelled, 'No hay vacaciones canceladas para este período.'); ?>
    <p class="note">Este resumen presenta las asignaciones registradas en el organizador. Los derechos proporcionales o sujetos a validación de asistencia deben ser revisados por administración y conforme al convenio aplicable.</p>
</body>
</html>
