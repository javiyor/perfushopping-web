<?php
use Perfushopping\Web\Support\Format;

$factura = $factura ?? null;
$items = $items ?? [];
$pagos = $pagos ?? [];
$arcaComprobante = $arcaComprobante ?? null;
$edicionPendiente = is_array($edicionPendiente ?? null) ? $edicionPendiente : null;
if (!$factura):
?>
    <div class="alert alert-warning">Factura no encontrada.</div>
<?php return; endif;

$tipoLabels = ['FACT-A'=>'Factura A','FACT-B'=>'Factura B','FACT-C'=>'Factura C','NC'=>'Nota de Crédito','ND'=>'Nota de Débito'];
$tipoBadges = ['FACT-A'=>'primary','FACT-B'=>'success','FACT-C'=>'secondary','NC'=>'warning','ND'=>'danger'];
$estadoBadges = ['pendiente'=>'warning','emitida'=>'success','anulada'=>'secondary'];
$formaPagoLabels = ($formasPagoLabels ?? []) + [
    'efectivo'=>'Efectivo', 'transferencia'=>'Transferencia', 'tarjeta_credito'=>'Tarjeta crédito',
    'tarjeta_debito'=>'Tarjeta débito', 'tarjeta'=>'Tarjetas', 'mercadopago'=>'Mercado Pago',
    'cuenta_corriente'=>'Cta. cte.', 'cheque'=>'Cheque',
];

// Gross price display for CF (B) and Mono (C); net for RI (A)
$discriminaIva = in_array($factura['tipo_comprobante'] ?? '', ['FACT-A']);
$subtotalCents = (int)($factura['subtotal_cents'] ?? 0);
$ivaTotalCents = (int)($factura['iva_cents'] ?? 0);
$descuentoCents = (int)($factura['descuento_cents'] ?? 0);
$puntosCents = (int)($factura['puntos_cents'] ?? 0);
$totalCents = (int)($factura['total_cents'] ?? 0);
$totalSinRedondeoCents = max(0, $subtotalCents + $ivaTotalCents - $descuentoCents - $puntosCents);
$redondeoCents = $totalCents - $totalSinRedondeoCents;
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="/admin/facturas">Facturación</a></li>
        <li class="breadcrumb-item active"><?= htmlspecialchars((string)($factura['codigo'] ?? '')) ?></li>
    </ol>
</nav>

<div class="d-flex gap-2 mb-3">
    <span class="badge bg-<?= $tipoBadges[$factura['tipo_comprobante'] ?? 'FACT-B'] ?? 'secondary' ?> fs-6">
        <?= htmlspecialchars($tipoLabels[$factura['tipo_comprobante'] ?? 'FACT-B'] ?? $factura['tipo_comprobante'] ?? '') ?>
    </span>
    <span class="badge bg-<?= $estadoBadges[$factura['estado'] ?? 'pendiente'] ?? 'secondary' ?> fs-6">
        <?= htmlspecialchars($factura['estado'] ?? 'pendiente') ?>
    </span>
    <span class="badge bg-info fs-6"><?= htmlspecialchars($formaPagoLabels[$factura['forma_pago'] ?? ''] ?? $factura['forma_pago'] ?? '') ?></span>
    <?php if (($factura['entrega_tipo'] ?? 'local') === 'envio'): ?>
        <span class="badge bg-warning text-dark fs-6">Envío: <?= htmlspecialchars($factura['transporte'] ?? '') ?> — <?= htmlspecialchars($factura['envio_estado'] ?? 'pendiente') ?><?= $factura['envio_numero'] ? ' — Nº ' . htmlspecialchars($factura['envio_numero']) : '' ?></span>
    <?php else: ?>
        <span class="badge bg-dark fs-6">Retiro en local</span>
    <?php endif; ?>
</div>

<?php if ($edicionPendiente): ?>
<div class="alert alert-warning py-2">
    Edición de esta factura pendiente de autorización (#<?= (int)$edicionPendiente['id'] ?>, estado <?= htmlspecialchars((string)$edicionPendiente['status']) ?>). La factura sigue mostrando los datos vigentes hasta que otro administrador la apruebe.
</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Productos</span>
                <span class="badge bg-secondary"><?= count($items) ?> item(s)</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th>Variedad</th>
                            <th class="text-center">Cant.</th>
                            <th class="text-end">P. unit.</th>
                            <th class="text-end">Dto.</th>
                            <?php if ($discriminaIva): ?>
                            <th class="text-end">IVA</th>
                            <?php endif; ?>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $it):
                            $qty = max(1, (int)($it['qty'] ?? 1));
                            $netPrice = (int)($it['unit_price_cents'] ?? 0);
                            $itemIvaCents = (int)($it['iva_cents'] ?? 0);
                            $unitDisplay = $discriminaIva ? $netPrice : $netPrice + (int)round($itemIvaCents / $qty);
                            $totalDisplay = (int)($it['total_cents'] ?? 0);
                        ?>
                            <tr>
                                <td><?= htmlspecialchars((string)($it['producto'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($it['variedad'] ?? '')) ?: '<span class="text-muted">—</span>' ?></td>
                                <td class="text-center"><?= $qty ?></td>
                                <td class="text-end"><?= htmlspecialchars(Format::moneyRoundedFromCents($unitDisplay)) ?></td>
                                <td class="text-end"><?= ((float)($it['descuento_pct'] ?? 0) > 0 ? rtrim(rtrim(number_format((float)$it['descuento_pct'], 2, ',', '.'), '0'), ',') . ' %' : '—') ?></td>
                                <?php if ($discriminaIva): ?>
                                <td class="text-end"><?= htmlspecialchars(Format::moneyRoundedFromCents($itemIvaCents)) ?></td>
                                <?php endif; ?>
                                <td class="text-end fw-bold"><?= htmlspecialchars(Format::moneyRoundedFromCents($totalDisplay)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
            <div class="card-footer bg-white text-end">
                <div class="row">
                    <div class="col-md-5 offset-md-7">
                        <div class="d-flex justify-content-between small">
                            <span><?= $discriminaIva ? 'Subtotal:' : 'Subtotal (con IVA):' ?></span>
                            <span><?= htmlspecialchars(Format::moneyRoundedFromCents($discriminaIva ? $subtotalCents : ($subtotalCents + $ivaTotalCents))) ?></span>
                        </div>
                        <?php if ($discriminaIva): ?>
                        <div class="d-flex justify-content-between small">
                            <span>IVA:</span>
                            <span><?= htmlspecialchars(Format::moneyRoundedFromCents((int)($factura['iva_cents'] ?? 0))) ?></span>
                        </div>
                        <?php endif; ?>
                        <?php $descuento = $descuentoCents; ?>
                        <?php if ($descuento > 0): ?>
                        <div class="d-flex justify-content-between small text-danger">
                            <span>Descuento:</span>
                            <span>-<?= htmlspecialchars(Format::moneyRoundedFromCents($descuento)) ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($puntosCents > 0): ?>
                        <div class="d-flex justify-content-between small text-warning">
                            <span>Canje de puntos:</span>
                            <span>-<?= htmlspecialchars(Format::moneyRoundedFromCents($puntosCents)) ?> (<?= (int)($puntosCents / 100) ?> pts)</span>
                        </div>
                        <?php endif; ?>
                        <?php if ($redondeoCents !== 0): ?>
                        <div class="d-flex justify-content-between small">
                            <span>Redondeo al peso:</span>
                            <span><?= $redondeoCents > 0 ? '+' : '−' ?><?= htmlspecialchars(Format::moneyFromCents(abs($redondeoCents))) ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="d-flex justify-content-between fw-bold" style="font-size:20px">
                            <span>Total:</span>
                            <span><?= htmlspecialchars(Format::moneyRoundedFromCents($totalCents)) ?></span>
                        </div>
                        <?php $cliNombre = trim((string)($factura['cliente_nombre'] ?? '')); ?>
                        <?php if ($cliNombre !== '' && strcasecmp($cliNombre, 'Consumidor Final') !== 0): ?>
                        <div class="d-flex justify-content-between small mt-1" style="color:#b8860b">
                            <span>Puntos de esta compra:</span>
                            <span><?= (int)($puntosObtenidos ?? 0) ?> pts</span>
                        </div>
                        <div class="d-flex justify-content-between small" style="color:#b8860b">
                            <span>Total de puntos del cliente:</span>
                            <span><?= (int)($puntosTotales ?? 0) ?> pts</span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Acciones</span>
            </div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-outline-primary btn-sm" href="/admin/facturas/imprimir/<?= (int)($factura['id'] ?? 0) ?>" target="_blank" id="printLinkFactura">
                        <i class="bi bi-printer"></i> Imprimir
                    </a>
                    <?php if (($factura['cliente_mail'] ?? '') !== '' && ($factura['estado'] ?? '') !== 'anulada'): ?>
                        <button class="btn btn-outline-info btn-sm" onclick="enviarEmail(<?= (int)($factura['id'] ?? 0) ?>)">
                            <i class="bi bi-envelope"></i> Enviar email
                        </button>
                    <?php endif; ?>
                    <?php
                    $caeActual = trim((string)($factura['cae'] ?? ''));
                    $puedeEditar = ($factura['estado'] ?? '') !== 'anulada'
                        && ($caeActual === '' || $caeActual === 'NULL')
                        && (($arcaComprobante['resultado'] ?? '') !== 'A');
                    ?>
                    <?php if ($puedeEditar): ?>
                        <a class="btn btn-outline-warning btn-sm" href="/admin/facturas/editar/<?= (int)($factura['id'] ?? 0) ?>">
                            <i class="bi bi-pencil"></i> Editar
                        </a>
                    <?php endif; ?>
                    <?php if (in_array($factura['tipo_comprobante'] ?? '', ['FACT-A', 'FACT-B', 'FACT-C'], true) && ($factura['estado'] ?? '') !== 'anulada'): ?>
                        <a class="btn btn-outline-warning btn-sm" href="/admin/facturas/nueva?nc_de=<?= (int)($factura['id'] ?? 0) ?>">
                            <i class="bi bi-file-earmark-minus"></i> Generar NC
                        </a>
                    <?php endif; ?>
                    <?php if (($factura['entrega_tipo'] ?? 'local') === 'envio' && in_array($factura['envio_estado'] ?? '', ['pendiente','en_transito'], true)): ?>
                        <form method="post" action="/admin/envios/entregar" style="display:inline" onsubmit="return confirm('¿Confirmar entrega y cobro?')">
                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                            <input type="hidden" name="id" value="<?= (int)($factura['id'] ?? 0) ?>" />
                            <button class="btn btn-accent btn-sm" type="submit"><i class="bi bi-truck"></i> Marcar entregado</button>
                        </form>
                    <?php endif; ?>
                    <?php if (($factura['estado'] ?? '') !== 'anulada'): ?>
                        <form method="post" action="/admin/facturas/estado" style="display:inline">
                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                            <input type="hidden" name="id" value="<?= (int)($factura['id'] ?? 0) ?>" />
                            <input type="hidden" name="estado" value="anulada" />
                            <button class="btn btn-outline-danger btn-sm" onclick="return confirm('Anular esta factura?')">
                                <i class="bi bi-x-lg"></i> Anular
                            </button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="/admin/facturas/delete" onsubmit="return confirm('Eliminar esta factura?')" style="display:inline">
                        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                        <input type="hidden" name="id" value="<?= (int)($factura['id'] ?? 0) ?>" />
                        <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> Eliminar</button>
                    </form>
                </div>
            </div>
        </div>

<script>
(function() {
    var link = document.getElementById('printLinkFactura');
    if (link) {
        var fmt = localStorage.getItem('perfushopping_print_format') || '80mm';
        link.href = link.href.split('?')[0] + '?formato=' + fmt;
    }
})();
</script>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Cliente</div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-5">Nombre</dt>
                    <dd class="col-sm-7"><?= htmlspecialchars((string)($factura['cliente_nombre'] ?? '-')) ?></dd>
                    <?php if ($factura['cliente_cuit'] ?? ''): ?>
                    <dt class="col-sm-5">CUIT</dt>
                    <dd class="col-sm-7"><?= htmlspecialchars($factura['cliente_cuit']) ?></dd>
                    <?php endif; ?>
                    <?php if ($factura['cliente_condicion_iva'] ?? ''): ?>
                    <dt class="col-sm-5">Cond. IVA</dt>
                    <dd class="col-sm-7"><?= htmlspecialchars($factura['cliente_condicion_iva']) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <?php if ($pagos): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Pagos</div>
            <div class="card-body">
                <?php foreach ($pagos as $pg): ?>
                <div class="d-flex justify-content-between small mb-1">
                    <span>
                        <?php if (($pg['forma_pago'] ?? '') === 'cheque'): ?>
                            <span class="badge bg-info">Cheque</span>
                            <?php $bancoChq = $pg['banco_nombre'] ?? $pg['cheque_banco'] ?? ''; ?>
                            <?php if ($bancoChq): ?>
                                <div class="text-muted" style="font-size:11px"><?= htmlspecialchars($bancoChq) ?> N°<?= htmlspecialchars($pg['numero_cheque'] ?? '') ?></div>
                            <?php endif; ?>
                            <a href="/admin/cheques/<?= (int)($pg['cheque_id'] ?? 0) ?>" class="small">Ver cheque</a>
                        <?php elseif (($pg['forma_pago'] ?? '') === 'tarjeta_credito'): ?>
                            <span class="badge bg-primary">Tarjeta de crédito</span>
                            <?php if ($pg['cupon_numero'] ?? ''): ?>
                                <div class="text-muted" style="font-size:11px">Cupón N°<?= htmlspecialchars($pg['cupon_numero']) ?></div>
                            <?php endif; ?>
                            <?php if ((int)($pg['cupon_monto_cents'] ?? 0) > 0): ?>
                                <div class="text-muted" style="font-size:11px">Valor cupón: <?= htmlspecialchars(Format::moneyRoundedFromCents((int)$pg['cupon_monto_cents'])) ?></div>
                            <?php endif; ?>
                        <?php elseif (($pg['forma_pago'] ?? '') === 'cuenta_corriente'): ?>
                            <span class="badge bg-warning text-dark">Cuenta corriente</span>
                            <?php if ($pg['plazo_descripcion'] ?? ''): ?>
                                <div class="text-muted" style="font-size:11px"><?= htmlspecialchars($pg['plazo_descripcion']) ?><?= $pg['plazo_cuotas'] > 1 ? ' (cuotas: ' . (int)$pg['plazo_cuotas'] . ')' : '' ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <?= htmlspecialchars($formaPagoLabels[$pg['forma_pago'] ?? ''] ?? $pg['forma_pago'] ?? '') ?>
                        <?php endif; ?>
                    </span>
                    <?php if (!empty($pg['moneda']) && (int)($pg['monto_moneda_cents'] ?? 0) > 0): ?>
                        <div class="text-muted" style="font-size:11px"><?= htmlspecialchars($pg['moneda']) ?> <?= htmlspecialchars(number_format((int)$pg['monto_moneda_cents'] / 100, 2, ',', '.')) ?><?= !empty($pg['cotizacion']) ? ' · TC ' . htmlspecialchars(number_format((float)$pg['cotizacion'], 2, ',', '.')) : '' ?></div>
                    <?php endif; ?>
                    <span class="fw-bold"><?= htmlspecialchars(Format::moneyRoundedFromCents((int)($pg['monto_cents'] ?? 0))) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($arcaComprobante || ($factura['cae'] ?? '') || ($factura['arca_obs'] ?? '')): ?>
        <?php $arcaResultado = (string)($arcaComprobante['resultado'] ?? $factura['resultado_arca'] ?? 'A'); ?>
        <?php $arcaObservaciones = (string)($arcaComprobante['observaciones'] ?? $factura['arca_obs'] ?? ''); ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span><i class="bi bi-cloud-check"></i> ARCA</span>
                <span class="badge bg-<?= ($arcaResultado === 'A') ? 'success' : 'danger' ?>">
                    <?= ($arcaResultado === 'A') ? 'Aprobado' : 'Rechazado' ?>
                </span>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-5">CAE</dt>
                    <dd class="col-sm-7"><code><?= htmlspecialchars((string)($factura['cae'] ?? '-')) ?></code></dd>
                    <?php if ($factura['cae_vto'] ?? ''): ?>
                    <dt class="col-sm-5">Vto. CAE</dt>
                    <dd class="col-sm-7"><?= date('d/m/Y', strtotime($factura['cae_vto'])) ?></dd>
                    <?php endif; ?>
                    <?php if ($arcaObservaciones !== ''): ?>
                    <dt class="col-sm-12" style="margin-top:6px">Obs.</dt>
                    <dd class="col-sm-12 text-muted" style="font-size:11px"><?= nl2br(htmlspecialchars($arcaObservaciones)) ?></dd>
                    <?php elseif ($arcaResultado === 'R'): ?>
                    <dt class="col-sm-12" style="margin-top:6px">Obs.</dt>
                    <dd class="col-sm-12 text-muted" style="font-size:11px">ARCA no devolvió detalle del rechazo.</dd>
                    <?php endif; ?>
                </dl>
                <?php if ($qrUrl ?? null): ?>
                <hr />
                <div style="text-align:center">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=<?= urlencode($qrUrl) ?>" alt="Código QR AFIP" style="width:100px;height:100px" />
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php elseif (($factura['estado'] ?? '') !== 'anulada'): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-cloud-arrow-up"></i> ARCA</div>
            <div class="card-body">
                <p class="small text-muted mb-2">Esta factura aún no se envió a ARCA.</p>
                <form method="post" action="/admin/arca/reenviar">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                    <input type="hidden" name="factura_id" value="<?= (int)($factura['id'] ?? 0) ?>" />
                    <button class="btn btn-outline-primary btn-sm" type="submit"><i class="bi bi-send"></i> Enviar a ARCA</button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Detalles</div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-5">Código</dt>
                    <dd class="col-sm-7"><strong><?= htmlspecialchars((string)($factura['codigo'] ?? '')) ?></strong></dd>
                <dt class="col-sm-5">Fecha</dt>
                <dd class="col-sm-7"><?= !empty($factura['fecha']) ? date('d/m/Y', strtotime($factura['fecha'])) : '-' ?></dd>
                <dt class="col-sm-5">Hora de emisión</dt>
                <dd class="col-sm-7"><?= !empty($factura['created_at']) ? date('d/m/Y H:i', strtotime($factura['created_at'])) : '-' ?></dd>
                    <?php if (!empty($factura['caja_apertura_id'])): ?>
                    <dt class="col-sm-5">Caja</dt>
                    <dd class="col-sm-7"><span class="badge bg-secondary">Imputada al cierre #<?= (int)$factura['caja_apertura_id'] ?></span></dd>
                    <?php endif; ?>
                    <?php if ($factura['remito_id']): ?>
                    <dt class="col-sm-5">Remito</dt>
                    <dd class="col-sm-7"><a href="/admin/remitos/<?= (int)$factura['remito_id'] ?>">#<?= (int)$factura['remito_id'] ?></a></dd>
                    <?php endif; ?>
                    <?php if (!empty($factura['order_id'])): ?>
                    <dt class="col-sm-5">Pedido web</dt>
                    <dd class="col-sm-7"><a href="/admin/orders">Pedido #<?= (int)$factura['order_id'] ?></a></dd>
                    <?php endif; ?>
                    <?php if ($factura['vendedor_nombre'] ?? ''): ?>
                    <dt class="col-sm-5">Vendedor</dt>
                    <dd class="col-sm-7"><?= htmlspecialchars($factura['vendedor_nombre']) ?></dd>
                    <?php endif; ?>
                    <dt class="col-sm-5">Creado por</dt>
                    <dd class="col-sm-7"><?= htmlspecialchars((string)($factura['created_by_nombre'] ?? '-')) ?></dd>
                    <dt class="col-sm-5">Creado</dt>
                    <dd class="col-sm-7"><?= !empty($factura['created_at']) ? date('d/m/Y H:i', strtotime($factura['created_at'])) : '-' ?></dd>
                </dl>
            </div>
        </div>

        <?php if (($factura['notas'] ?? '') !== ''): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Notas</div>
            <div class="card-body">
                <p class="small mb-0"><?= nl2br(htmlspecialchars((string)$factura['notas'])) ?></p>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (($factura['cliente_mail'] ?? '') !== ''): ?>
<script>
function enviarEmail(id) {
    if (!confirm('Enviar esta factura por email a <?= htmlspecialchars($factura['cliente_mail'] ?? '') ?>?')) return;
    const btn = event.target.closest('button');
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
    const f = document.createElement('form');
    f.method = 'POST'; f.action = '/admin/facturas/' + id + '/enviar-email';
    const c = document.createElement('input'); c.type = 'hidden'; c.name = '_csrf'; c.value = '<?= htmlspecialchars($csrf ?? '') ?>';
    f.appendChild(c);
    document.body.appendChild(f);
    fetch(f.action, { method: 'POST', body: new FormData(f) })
        .then(r => r.json())
        .then(res => {
            if (res.ok) {
                alert('✅ ' + (res.message || 'Enviado'));
            } else {
                alert('❌ ' + (res.error || 'Error'));
                btn.disabled = false; btn.innerHTML = '<i class="bi bi-envelope"></i> Enviar email';
            }
        })
        .catch(() => { alert('Error de conexión'); btn.disabled = false; btn.innerHTML = '<i class="bi bi-envelope"></i> Enviar email'; });
    f.remove();
}
</script>
<?php endif; ?>
