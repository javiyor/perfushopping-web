<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1">Envíos pendientes</h4>
        <p class="text-muted small">Facturas con entrega a domicilio. Efectivo contra entrega queda pendiente hasta cobrar.</p>
    </div>
    <div>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/envios?estado=pendiente">Pendientes</a>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/envios?estado=entregado">Entregados</a>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/envios?estado=cancelado">Cancelados</a>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/envios">Todos pendientes</a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-admin table-hover mb-0">
            <thead>
                <tr>
                    <th>Código</th>
                    <th>Cliente</th>
                    <th>Transporte</th>
                    <th>Dirección</th>
                    <th>Total</th>
                    <th>Pago</th>
                    <th>Estado</th>
                    <th>Cobro</th>
                    <th style="width:250px">Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$list): ?>
                <tr><td colspan="9" class="text-center text-muted py-3">No hay envíos.</td></tr>
            <?php else: foreach ($list as $f): ?>
                <tr>
                    <td><a href="/admin/facturas/<?= (int)$f['id'] ?>"><?= htmlspecialchars($f['codigo'] ?? '') ?></a><div class="small text-muted"><?= htmlspecialchars($f['fecha'] ?? '') ?></div></td>
                    <td><?= htmlspecialchars($f['cliente_nombre'] ?? '') ?><div class="small text-muted"><?= htmlspecialchars($f['cliente_tele'] ?? '') ?></div></td>
                    <td><span class="badge bg-info"><?= htmlspecialchars($f['transporte'] ?? '') ?></span></td>
                    <td class="small" style="max-width:220px"><?= htmlspecialchars($f['envio_direccion'] ?? $f['cliente_direc'] ?? '') ?></td>
                    <td class="fw-semibold"><?= \Perfushopping\Web\Support\Format::moneyRoundedFromCents((int)($f['total_cents'] ?? 0)) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($f['forma_pago'] ?? '') ?></span></td>
                    <td><span class="badge bg-<?= ($f['envio_estado'] ?? '')==='entregado'?'success':(($f['envio_estado'] ?? '')==='cancelado'?'secondary':'warning') ?>"><?= htmlspecialchars($f['envio_estado'] ?? '') ?></span></td>
                    <td>
                        <?php if (($f['envio_estado'] ?? '') === 'cancelado'): ?>
                        <span class="badge bg-secondary">Cancelado</span>
                        <?php elseif ((int)($f['efectivo_cents'] ?? 0) > 0): ?>
                            <?php if (!empty($f['envio_cobrado_at'])): ?>
                            <span class="badge bg-success">Cobrado</span>
                            <?php else: ?>
                            <span class="badge bg-warning text-dark">Pendiente de cobro</span>
                            <?php endif; ?>
                        <?php else: ?>
                        <span class="badge bg-light text-dark border">Sin efectivo contra entrega</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                        <?php if (in_array($f['envio_estado'] ?? '', ['pendiente','en_transito'], true)): ?>
                        <form method="post" action="/admin/envios/entregar" onsubmit="return confirm('¿Confirmar que el envío fue entregado?')">
                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>" />
                            <input type="hidden" name="id" value="<?= (int)$f['id'] ?>" />
                            <button class="btn btn-sm btn-accent" type="submit"><i class="bi bi-check-lg"></i> Entregado</button>
                        </form>
                        <?php endif; ?>
                        <?php if (($f['envio_estado'] ?? '') !== 'cancelado' && (int)($f['efectivo_cents'] ?? 0) > 0 && empty($f['envio_cobrado_at'])): ?>
                        <form method="post" action="/admin/envios/cobrar" onsubmit="return confirm('¿Registrar el cobro del envío en caja?')">
                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>" />
                            <input type="hidden" name="id" value="<?= (int)$f['id'] ?>" />
                            <button class="btn btn-sm btn-outline-success" type="submit"><i class="bi bi-cash"></i> Cobrado</button>
                        </form>
                        <?php endif; ?>
                        <?php if (in_array($f['envio_estado'] ?? '', ['pendiente','en_transito'], true) && empty($f['envio_cobrado_at'])): ?>
                        <form method="post" action="/admin/envios/cancelar" onsubmit="return confirm('¿Cancelar envío?')">
                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>" />
                            <input type="hidden" name="id" value="<?= (int)$f['id'] ?>" />
                            <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-x-lg"></i></button>
                        </form>
                        <?php endif; ?>
                        </div>
                        <?php if ($f['transporte'] === 'correo_argentino'): ?>
                        <div class="small mt-1">
                            Nº envío: <?= htmlspecialchars($f['envio_numero'] ?? '—') ?>
                            <?php if (in_array($f['envio_estado'] ?? '', ['pendiente','en_transito'], true)): ?>
                            <form method="post" action="/admin/envios/numero" class="d-inline-flex gap-1 ms-1" onsubmit="return confirm('Guardar número?')">
                                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>" />
                                <input type="hidden" name="id" value="<?= (int)$f['id'] ?>" />
                                <input type="text" name="numero" value="<?= htmlspecialchars($f['envio_numero'] ?? '') ?>" class="form-control form-control-sm" style="width:100px" />
                                <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-save"></i></button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
