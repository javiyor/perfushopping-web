<?php
$stats = $stats ?? [];
$pendingOrders = $pendingOrders ?? [];
$paidOrders = $paidOrders ?? [];
$abandonedCarts = $abandonedCarts ?? [];
$unconvertedCarts = $unconvertedCarts ?? [];
$openCarts = $openCarts ?? [];
$topProducts = $topProducts ?? [];
$adminRol = $adminUser['rol'] ?? '';
$isSuper = $adminRol === 'superadmin';
$can = $can ?? function () { return false; };
$taskSessionActive = (bool)($taskSessionActive ?? false);
$taskEmployees = $taskEmployees ?? [];
$shiftTasks = $shiftTasks ?? [];
$canAssignTasks = (bool)($canAssignTasks ?? false);
$currentEmployeeId = (int)($adminUser['id'] ?? 0);
?>

<div class="d-flex justify-content-between align-items-start mb-4">
    <div>
        <h2 class="fw-bold mb-1">Panel Principal</h2>
        <p class="text-muted">Resumen del sistema de gestión</p>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center gap-2">
        <span><i class="bi bi-list-check me-1"></i> Tareas del turno</span>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-secondary"><?= count($shiftTasks) ?></span>
            <?php if ($canAssignTasks && $taskEmployees): ?>
                <button class="btn btn-accent btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#empleadoTareaModal">
                    <i class="bi bi-plus-lg"></i> Asignar tarea
                </button>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if (!$taskSessionActive): ?>
            <div class="p-3 text-muted small">Iniciá un turno para ver las tareas del punto de venta.</div>
        <?php elseif (!$taskEmployees): ?>
            <div class="p-3 text-muted small">No hay empleados asignados a este turno.</div>
        <?php elseif (!$shiftTasks): ?>
            <div class="p-3 text-muted small">No hay tareas para los empleados de este punto de venta.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Tarea</th>
                            <th>Empleado</th>
                            <th>Fecha límite</th>
                            <th>Estado</th>
                            <th class="text-end">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($shiftTasks as $task):
                            $completed = !empty($task['completada_at']);
                            $late = !$completed && (string)($task['fecha_limite'] ?? '') < date('Y-m-d');
                            $canComplete = !$completed && (int)($task['admin_user_id'] ?? 0) === $currentEmployeeId;
                        ?>
                            <tr>
                                <td><?= nl2br(htmlspecialchars((string)($task['descripcion'] ?? ''))) ?></td>
                                <td><?= htmlspecialchars((string)($task['empleado_nombre'] ?? '')) ?></td>
                                <td class="text-nowrap <?= $late ? 'text-danger fw-semibold' : '' ?>">
                                    <?= !empty($task['fecha_limite']) ? date('d/m/Y', strtotime((string)$task['fecha_limite'])) : '—' ?>
                                    <?php if ($late): ?><span class="badge bg-danger ms-1">Vencida</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($completed): ?>
                                        <span class="badge bg-success">Realizada</span>
                                        <span class="small text-muted"><?= date('d/m H:i', strtotime((string)$task['completada_at'])) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Pendiente</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($canComplete): ?>
                                        <form method="post" action="/admin/tareas/completar">
                                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                                            <input type="hidden" name="id" value="<?= (int)$task['id'] ?>" />
                                            <button class="btn btn-sm btn-outline-success" type="submit"><i class="bi bi-check2"></i> Realizada</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canAssignTasks && $taskEmployees): ?>
<div class="modal fade" id="empleadoTareaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="/admin/tareas/guardar">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                <div class="modal-header">
                    <h5 class="modal-title">Asignar tarea del turno</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Descripción de la tarea</label>
                        <textarea class="form-control" name="descripcion" maxlength="500" rows="3" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Fecha límite</label>
                        <input class="form-control" type="date" name="fecha_limite" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required />
                    </div>
                    <div>
                        <label class="form-label">Empleado designado</label>
                        <select class="form-select" name="admin_user_id" required>
                            <option value="">Seleccionar empleado...</option>
                            <?php foreach ($taskEmployees as $employee): ?>
                                <option value="<?= (int)$employee['id'] ?>"><?= htmlspecialchars((string)($employee['nombre'] ?? $employee['username'] ?? '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-accent" type="submit">Asignar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<h6 class="text-uppercase text-muted fw-semibold mb-2">Pedidos</h6>
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0"><?= (int)($stats['orders_today'] ?? 0) ?></div>
            <div class="small text-muted">Pedidos hoy</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0"><?= (int)($stats['orders_7d'] ?? 0) ?></div>
            <div class="small text-muted">Pedidos ult. 7 dias</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0"><?= (int)($stats['orders_30d'] ?? 0) ?></div>
            <div class="small text-muted">Pedidos ult. 30 dias</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0 text-warning"><?= (int)($stats['pending_payment'] ?? 0) ?></div>
            <div class="small text-muted">Pendientes pago</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0 text-primary"><?= (int)($stats['paid'] ?? 0) ?></div>
            <div class="small text-muted">Pagados</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0 text-info"><?= (int)($stats['pending_transfer'] ?? 0) ?></div>
            <div class="small text-muted">Transf. pend.</div>
        </div>
    </div>
</div>

<h6 class="text-uppercase text-muted fw-semibold mb-2">Usuarios y sistema</h6>
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0 text-success"><?= (int)($stats['users_today'] ?? 0) ?></div>
            <div class="small text-muted">Usuarios hoy</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0"><?= (int)($stats['admins'] ?? 0) ?></div>
            <div class="small text-muted">Admins activos</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0 text-danger"><?= (int)($stats['abandoned'] ?? 0) ?></div>
            <div class="small text-muted">Carritos abandonados</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0 text-danger"><?= (int)($stats['unconverted'] ?? 0) ?></div>
            <div class="small text-muted">No concretadas 30d</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0 text-warning"><?= (int)($stats['carts_open'] ?? 0) ?></div>
            <div class="small text-muted">Sin checkout 2h+</div>
        </div>
    </div>
</div>

<h6 class="text-uppercase text-muted fw-semibold mb-2">Web</h6>
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0 text-success"><?= (int)($stats['visitas_hoy'] ?? 0) ?></div>
            <div class="small text-muted">Visitas hoy</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card-dashboard text-center">
            <div class="h3 fw-bold mb-0"><?= (int)($stats['visitantes_7d'] ?? 0) ?></div>
            <div class="small text-muted">Visitantes 7 dias</div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Acceso rápido</span>
            </div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-accent" href="/admin/prepare"><i class="bi bi-box"></i> Preparar pedidos</a>
                    <?php if ($can('facturacion')): ?>
                    <a class="btn btn-accent" href="/admin/facturas"><i class="bi bi-receipt-cutoff"></i> Facturación</a>
                    <?php endif; ?>
                    <?php if ($can('compras') || $can('caja_movimientos')): ?>
                    <a class="btn btn-outline-secondary" href="/admin/gastos"><i class="bi bi-cash-coin"></i> Gastos</a>
                    <?php endif; ?>
                    <?php if ($can('compras')): ?>
                    <a class="btn btn-outline-secondary" href="/admin/compras"><i class="bi bi-receipt"></i> Facturas compra</a>
                    <?php endif; ?>
                    <?php if ($can('productos')): ?>
                    <a class="btn btn-outline-secondary" href="/admin/stock"><i class="bi bi-boxes"></i> Stock</a>
                    <?php endif; ?>
                    <?php if ($isSuper): ?>
                    <a class="btn btn-outline-secondary" href="/admin/caja/general"><i class="bi bi-piggy-bank"></i> Caja General</a>
                    <a class="btn btn-outline-secondary" href="/admin/reportes"><i class="bi bi-graph-up"></i> Reportes</a>
                    <?php endif; ?>
                    <a class="btn btn-outline-secondary" href="/admin/orders"><i class="bi bi-cart"></i> Todos los pedidos</a>
                    <a class="btn btn-outline-secondary" href="/admin/productos"><i class="bi bi-box-seam"></i> Productos</a>
                    <a class="btn btn-outline-secondary" href="/admin/clientes"><i class="bi bi-people"></i> Clientes</a>
                    <a class="btn btn-outline-secondary" href="/admin/users"><i class="bi bi-person-gear"></i> Usuarios web</a>
                    <?php if ($isSuper): ?>
                    <a class="btn btn-outline-secondary" href="/admin/usuarios"><i class="bi bi-shield-lock"></i> Admins</a>
                    <?php endif; ?>
                    <a class="btn btn-outline-secondary" href="/admin/wholesale"><i class="bi bi-shop"></i> Mayoristas</a>
                    <a class="btn btn-outline-secondary" href="/admin/withdrawals"><i class="bi bi-cash"></i> Retiros</a>
                    <a class="btn btn-outline-secondary" href="/admin/correo"><i class="bi bi-truck"></i> Correo Argentino</a>
                    <a class="btn btn-outline-secondary" href="/admin/capacitaciones"><i class="bi bi-calendar-event"></i> Capacitaciones</a>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mt-3">
            <div class="card-header bg-white fw-semibold">Acciones</div>
            <div class="card-body">
                <form method="post" action="/admin/affiliate/release" class="mb-2">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                    <button class="btn btn-outline-secondary btn-sm" type="submit"><i class="bi bi-cash-stack"></i> Liberar comisiones pendientes</button>
                </form>
                <form method="post" action="/admin/orders/recover-abandoned" class="mb-2">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                    <button class="btn btn-outline-secondary btn-sm" type="submit"><i class="bi bi-envelope"></i> Email recuperación carritos</button>
                </form>
                <form method="post" action="/admin/orders/archive-abandoned">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                    <button class="btn btn-outline-secondary btn-sm" type="submit"><i class="bi bi-archive"></i> Archivar carritos abandonados</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Últimos pedidos pendientes</span>
                <span class="badge bg-warning"><?= count($pendingOrders) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (!$pendingOrders): ?>
                    <div class="p-3 text-muted small">No hay pedidos pendientes de pago.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($pendingOrders as $o): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                                <div>
                                    <a href="/admin/orders?q=<?= urlencode((string)($o['order_code'] ?? '')) ?>" class="fw-semibold text-decoration-none"><?= htmlspecialchars((string)($o['order_code'] ?? '#' . $o['id'])) ?></a>
                                    <div class="small text-muted"><?= htmlspecialchars(mb_substr((string)($o['email'] ?? ''), 0, 30)) ?></div>
                                </div>
                                <span class="badge bg-warning rounded-pill"><?= \Perfushopping\Web\Support\Format::moneyRoundedFromCents((int)($o['total_cents'] ?? 0)) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm mt-3">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Últimos pagados</span>
                <span class="badge bg-primary"><?= count($paidOrders) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (!$paidOrders): ?>
                    <div class="p-3 text-muted small">No hay pedidos pagados recientes.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($paidOrders as $o): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                                <div>
                                    <a href="/admin/orders?q=<?= urlencode((string)($o['order_code'] ?? '')) ?>" class="fw-semibold text-decoration-none"><?= htmlspecialchars((string)($o['order_code'] ?? '#' . $o['id'])) ?></a>
                                    <div class="small text-muted"><?= htmlspecialchars(mb_substr((string)($o['email'] ?? ''), 0, 30)) ?></div>
                                </div>
                                <span class="badge bg-primary rounded-pill"><?= \Perfushopping\Web\Support\Format::moneyRoundedFromCents((int)($o['total_cents'] ?? 0)) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Productos más vistos (30 días)</span>
            </div>
            <div class="card-body p-0">
                <?php if (!$topProducts): ?>
                    <div class="p-3 text-muted small">Aún no hay datos de visitas de productos.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($topProducts as $tp): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                                <a href="/admin/productos/<?= (int)($tp['idprodu'] ?? 0) ?>" class="fw-semibold text-decoration-none text-truncate" style="max-width:75%"><?= htmlspecialchars((string)($tp['produ'] ?? '')) ?></a>
                                <span class="badge bg-success rounded-pill"><?= (int)($tp['vistas'] ?? 0) ?> visitas</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Carritos abandonados con contacto</span>
                <span class="badge bg-danger"><?= count($abandonedCarts) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (!$abandonedCarts): ?>
                    <div class="p-3 text-muted small">No hay carritos abandonados recientes.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($abandonedCarts as $o): ?>
                            <li class="list-group-item py-2">
                                <div class="d-flex justify-content-between align-items-center">
                                    <a href="/admin/orders?q=<?= urlencode((string)($o['order_code'] ?? '')) ?>" class="fw-semibold text-decoration-none"><?= htmlspecialchars((string)($o['order_code'] ?? '#' . $o['id'])) ?></a>
                                    <span class="badge bg-warning rounded-pill"><?= \Perfushopping\Web\Support\Format::moneyRoundedFromCents((int)($o['total_cents'] ?? 0)) ?></span>
                                </div>
                                <div class="small text-muted"><?= htmlspecialchars((string)($o['ship_name'] ?? '')) ?></div>
                                <div class="small">
                                    <?php $abEmail = trim((string)($o['email'] ?? '')); ?>
                                    <?php $abPhone = trim((string)($o['phone'] ?? '')); ?>
                                    <?php if ($abEmail !== ''): ?>
                                        <a class="me-2" href="mailto:<?= htmlspecialchars($abEmail) ?>"><i class="bi bi-envelope"></i> <?= htmlspecialchars(mb_substr($abEmail, 0, 30)) ?></a>
                                    <?php endif; ?>
                                    <?php if ($abPhone !== ''): ?>
                                        <a href="https://wa.me/<?= rawurlencode(preg_replace('/\D/', '', $abPhone)) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> <?= htmlspecialchars($abPhone) ?></a>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Pedidos cancelados (30 días)</span>
                <span class="badge bg-danger"><?= count($unconvertedCarts) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (!$unconvertedCarts): ?>
                    <div class="p-3 text-muted small">No hay pedidos cancelados recientes.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($unconvertedCarts as $o): ?>
                            <li class="list-group-item py-2">
                                <div class="d-flex justify-content-between align-items-center">
                                    <a href="/admin/orders?q=<?= urlencode((string)($o['order_code'] ?? '')) ?>" class="fw-semibold text-decoration-none"><?= htmlspecialchars((string)($o['order_code'] ?? '#' . $o['id'])) ?></a>
                                    <span class="badge bg-warning rounded-pill"><?= \Perfushopping\Web\Support\Format::moneyRoundedFromCents((int)($o['total_cents'] ?? 0)) ?></span>
                                </div>
                                <div class="small text-muted"><?= htmlspecialchars((string)($o['ship_name'] ?? '')) ?> · <?= htmlspecialchars(substr((string)($o['created_at'] ?? ''), 0, 16)) ?></div>
                                <div class="small">
                                    <?php $unEmail = trim((string)($o['email'] ?? '')); ?>
                                    <?php $unPhone = trim((string)($o['phone'] ?? '')); ?>
                                    <?php if ($unEmail !== ''): ?>
                                        <a class="me-2" href="mailto:<?= htmlspecialchars($unEmail) ?>"><i class="bi bi-envelope"></i> <?= htmlspecialchars(mb_substr($unEmail, 0, 30)) ?></a>
                                    <?php endif; ?>
                                    <?php if ($unPhone !== ''): ?>
                                        <a href="https://wa.me/<?= rawurlencode(preg_replace('/\D/', '', $unPhone)) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> <?= htmlspecialchars($unPhone) ?></a>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Carritos web sin checkout (2h+)</span>
                <span class="badge bg-warning"><?= count($openCarts) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (!$openCarts): ?>
                    <div class="p-3 text-muted small">No hay carritos sin checkout recientes.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($openCarts as $s):
                            $sLines = json_decode((string)($s['items_json'] ?? '[]'), true);
                            if (!is_array($sLines)) $sLines = [];
                            $sNames = [];
                            foreach ($sLines as $sl) {
                                if (count($sNames) >= 2) break;
                                $nm = trim((string)(is_array($sl) ? ($sl['produ'] ?? '') : ''));
                                if ($nm !== '') $sNames[] = $nm;
                            }
                            $sAgeH = max(0, (time() - (int)strtotime((string)($s['updated_at'] ?? 'now'))) / 3600);
                            $sAge = $sAgeH >= 24 ? ((int)floor($sAgeH / 24) . 'd') : ((int)floor($sAgeH) . 'h');
                            $sEmail = trim((string)($s['email'] ?? ''));
                        ?>
                            <li class="list-group-item py-2">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="fw-semibold"><?= (int)($s['items_count'] ?? 0) ?> ítems</span>
                                    <span class="badge bg-warning rounded-pill"><?= \Perfushopping\Web\Support\Format::moneyRoundedFromCents((int)($s['total_cents'] ?? 0)) ?></span>
                                </div>
                                <div class="small text-muted text-truncate"><?= htmlspecialchars(implode(' · ', $sNames)) ?></div>
                                <div class="small text-muted"><?= $sEmail !== '' ? htmlspecialchars(mb_substr($sEmail, 0, 30)) : 'Invitado' ?> · hace <?= htmlspecialchars($sAge) ?></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
