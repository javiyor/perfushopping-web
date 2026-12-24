<?php
use Perfushopping\Web\Support\Format;

$factura = $factura ?? null;
$items = $items ?? [];
$pagos = $pagos ?? [];
$empresa = $empresa ?? null;
$formato = in_array($formato ?? '', ['a4','80mm','58mm']) ? $formato : '80mm';
if (!$factura) exit;

$autoPrint = isset($_GET['auto']) && $_GET['auto'] === '1';

$tipoLabels = ['FACT-A'=>'Factura A','FACT-B'=>'Factura B','FACT-C'=>'Factura C','NC'=>'Nota de Crédito','ND'=>'Nota de Débito'];
$formaPagoLabels = ($formasPagoLabels ?? []) + [
    'efectivo'=>'Efectivo', 'transferencia'=>'Transferencia', 'tarjeta_credito'=>'Tarjeta crédito',
    'tarjeta_debito'=>'Tarjeta débito', 'tarjeta'=>'Tarjetas', 'mercadopago'=>'Mercado Pago',
    'cuenta_corriente'=>'Cta. cte.', 'cheque'=>'Cheque',
];
$discriminaIva = in_array($factura['tipo_comprobante'] ?? '', ['FACT-A', 'FACT-C']);
$subtotalCents = (int)($factura['subtotal_cents'] ?? 0);
$ivaTotalCents = (int)($factura['iva_cents'] ?? 0);
$descuentoCents = (int)($factura['descuento_cents'] ?? 0);
$puntosCents = (int)($factura['puntos_cents'] ?? 0);
$totalCents = (int)($factura['total_cents'] ?? 0);
$totalSinRedondeoCents = max(0, $subtotalCents + $ivaTotalCents - $descuentoCents - $puntosCents);
$redondeoCents = $totalCents - $totalSinRedondeoCents;
$isTicket = $formato !== 'a4';
$bodyWidth = $formato === '58mm' ? '58mm' : ($formato === '80mm' ? '80mm' : '210mm');
$bodyFontSize = $formato === '58mm' ? '11px' : '13px';
$logo = trim((string)($empresa['logo'] ?? ''));
$logoUrl = $logo !== '' ? Format::uploadUrl($logo) : '/assets/brand/logo-header.png';
$transportes = ['propio' => 'Propio', 'delivery' => 'Delivery', 'correo_argentino' => 'Correo Argentino'];
$estadosEnvio = ['pendiente' => 'Pendiente', 'en_transito' => 'En tránsito', 'entregado' => 'Entregado', 'cancelado' => 'Cancelado'];
$esEnvio = ($factura['entrega_tipo'] ?? 'local') === 'envio';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8" />
    <title><?= htmlspecialchars($factura['codigo'] ?? '') ?></title>
    <style>
        @page { <?= $isTicket ? ('size:' . $bodyWidth . ' auto; margin:0;') : 'margin:20mm 15mm;' ?> }
        * { box-sizing:border-box; }
        <?php if ($isTicket): ?>
        .cut-space { display:none; }
        <?php endif; ?>
        body {
            font-family:<?= $isTicket ? "Verdana, Tahoma, Geneva, sans-serif" : 'Arial,Helvetica,sans-serif' ?>;
            font-size:<?= $bodyFontSize ?>; line-height:<?= $isTicket ? '1.5' : '1.4' ?>; color:#000;
            width:<?= $bodyWidth ?>; margin:0 auto;
            <?php if ($isTicket): ?>-webkit-text-stroke:0.15px currentColor;<?php endif; ?>
        }
        h1 { font-size:<?= $formato === '58mm' ? '14px' : '17px' ?>; text-align:center; margin:0 0 4px; }
        .header { text-align:center; margin-bottom:10px; }
        .header .logo { <?= $isTicket ? 'width:80px; height:auto; image-rendering:-webkit-optimize-contrast;' : 'max-width:150px;' ?> margin-bottom:4px; }
        .header .razon { font-size:<?= $formato === 'a4' ? '19px' : '15px' ?>; font-weight:bold; }
        .header .data { font-size:<?= $formato === '58mm' ? '10px' : '12px' ?>; }
        hr { border:none; border-top:1px dashed #000; margin:6px 0; }
        table { width:100%; border-collapse:collapse; table-layout:fixed; font-size:<?= $formato === '58mm' ? '10px' : ($isTicket ? '12px' : '13px') ?>; }
        th, td { padding:<?= $isTicket ? '2px 3px' : '6px 8px' ?>; text-align:left; <?= $isTicket ? 'word-break:break-word; overflow-wrap:anywhere; overflow:hidden;' : '' ?> }
        .text-right { text-align:right; <?= $isTicket ? 'word-break:break-word; overflow-wrap:anywhere; overflow:hidden;' : '' ?> }
        <?php if ($isTicket): ?>
        .ticket-item { margin:0 0 5px; font-size:<?= $formato === '58mm' ? '10px' : '12px' ?>; }
        .ticket-item-name { font-weight:bold; word-break:break-word; overflow-wrap:anywhere; }
        .ticket-item-line { display:flex; justify-content:space-between; gap:4px; min-width:0; }
        <?php endif; ?>
        th { border-bottom:1px solid #000; <?= $formato === 'a4' ? 'background:#f5f5f5;' : '' ?> }
        .text-right { text-align:right; }
        .text-center { text-align:center; }
        .totals { margin-top:6px; }
        .totals .row { display:flex; justify-content:space-between; padding:2px 0; }
        .totals .total { font-size:<?= $formato === '58mm' ? '14px' : '17px' ?>; font-weight:bold; border-top:2px solid #000; padding-top:4px; margin-top:4px; }
        .footer { text-align:center; margin-top:12px; font-size:<?= $isTicket ? '12px' : '11px' ?>; color:<?= $isTicket ? '#000' : '#666' ?>; <?php if ($isTicket): ?>font-weight:600;<?php endif; ?> }
        .ticket-separator { text-align:center; white-space:nowrap; overflow:hidden; color:#000; font-size:<?= $formato === '58mm' ? '9px' : '11px' ?>; letter-spacing:1px; line-height:1; margin:8px 0; }
        .shipping-slip { page-break-inside:avoid; text-align:left; font-size:<?= $formato === '58mm' ? '10px' : '12px' ?>; line-height:1.35; margin-top:6px; }
        .shipping-slip-header { text-align:center; margin-bottom:6px; font-weight:bold; }
        .shipping-slip-logo { width:<?= $formato === '58mm' ? '58px' : '72px' ?>; height:auto; display:block; margin:0 auto 4px; }
        .shipping-slip-row { margin:2px 0; overflow-wrap:anywhere; }
        .a4-layout { display:none; }
        <?php if ($formato === 'a4'): ?>
        body { width:210mm; }
        .a4-layout { display:block; }
        .totals { border:1px solid #ddd; padding:12px; border-radius:4px; }
        .cliente-box { background:#f9f9f9; padding:8px 12px; border-radius:4px; <?= $formato === 'a4' ? 'margin-bottom:8px;' : '' ?> }
        <?php endif; ?>
        @media print {
            html, body { margin:0; padding:0; }
            body { width:<?= $formato === '58mm' ? '48mm' : ($isTicket ? '72mm' : '100%') ?>; margin:0 auto; }
            <?php if ($isTicket): ?>
            body { margin:0; padding:0 5mm 0 2mm; }
            .cut-space { display:block; height:10mm; }
            <?php endif; ?>
            .no-print { display:none; }
        }
    </style>
</head>
<body>
    <?php if ($autoPrint): ?>
    <script>
    window.onload = function() { setTimeout(function() { window.print(); }, 500); };
    window.addEventListener('afterprint', function() {
        try { window.parent.postMessage({ type: 'ticket_impreso' }, '*'); } catch (e) {}
        if (window.self === window.top) { window.location.href = '/admin/facturas'; }
    });
    </script>
    <?php endif; ?>
    <div class="header">
        <img class="logo" src="<?= htmlspecialchars($logoUrl) ?>" alt="<?= htmlspecialchars($empresa['nomemp'] ?? 'Perfushopping') ?>" onerror="this.style.display='none'" />
        <div class="razon"><?= htmlspecialchars($empresa['razon_emp'] ?? 'PERFUSHOPPING S.R.L.') ?></div>
        <?php if ($empresa['cuit'] ?? ''): ?><div class="data">CUIT: <?= htmlspecialchars($empresa['cuit']) ?></div><?php endif; ?>
        <?php if ($empresa['ing_brutos'] ?? ''): ?><div class="data">Ing. Brutos: <?= htmlspecialchars($empresa['ing_brutos']) ?></div><?php endif; ?>
        <?php if ($empresa['dire_emp'] ?? ''): ?><div class="data"><?= htmlspecialchars($empresa['dire_emp']) ?></div><?php endif; ?>
        <?php if ($empresa['telefono'] ?? ''): ?><div class="data">Tel: <?= htmlspecialchars($empresa['telefono']) ?></div><?php endif; ?>
        <?php if ($empresa['mail'] ?? ''): ?><div class="data"><?= htmlspecialchars($empresa['mail']) ?></div><?php endif; ?>
        <?php if (!empty($sucursal)): ?>
        <hr />
        <div class="data"><strong>Sucursal:</strong> <?= htmlspecialchars($sucursal['nomsuc'] ?? '') ?></div>
        <?php if (!empty($sucursal['direccion'])): ?><div class="data"><?= htmlspecialchars($sucursal['direccion']) ?></div><?php endif; ?>
        <?php if (!empty($sucursal['telefono'])): ?><div class="data">Tel: <?= htmlspecialchars($sucursal['telefono']) ?></div><?php endif; ?>
        <?php endif; ?>
        <hr />
        <h1><?= htmlspecialchars($tipoLabels[$factura['tipo_comprobante'] ?? 'FACT-B'] ?? $factura['tipo_comprobante'] ?? '') ?></h1>
        <?php $esCodigoArca = (bool)preg_match('/^\d{4,5}-\d{8}$/', (string)($factura['codigo'] ?? '')); ?>
        <div class="data"><?= $esCodigoArca ? 'Comprobante' : 'Código' ?>: <strong><?= htmlspecialchars($factura['codigo'] ?? '') ?></strong></div>
        <div class="data">Fecha: <?= !empty($factura['fecha']) ? date('d/m/Y', strtotime($factura['fecha'])) : '' ?></div>
        <?php if (!$esCodigoArca && ($factura['punto_venta'] ?? 0)): ?>
        <div class="data">Punto de venta: <?= (int)$factura['punto_venta'] ?></div>
        <?php endif; ?>
        <?php if ($factura['cae'] ?? ''): ?>
        <div class="data">CAE: <strong><?= htmlspecialchars($factura['cae']) ?></strong></div>
        <div class="data">Vto. CAE: <?= !empty($factura['cae_vto']) ? date('d/m/Y', strtotime($factura['cae_vto'])) : '' ?></div>
        <?php endif; ?>
        <hr />
        <div class="data<?= $formato === 'a4' ? ' cliente-box' : '' ?>" style="text-align:left">
            <strong>Cliente:</strong> <?= htmlspecialchars($factura['cliente_nombre'] ?? 'Consumidor Final') ?><br />
            <?php if ($factura['cliente_cuit'] ?? ''): ?>
            <strong>CUIT:</strong> <?= htmlspecialchars($factura['cliente_cuit']) ?><br />
            <?php endif; ?>
            <?php if ($factura['cliente_direc'] ?? ''): ?>
            <strong>Direc:</strong> <?= htmlspecialchars($factura['cliente_direc']) ?><br />
            <?php endif; ?>
            <strong>Cond. IVA:</strong> <?= htmlspecialchars($factura['cliente_condicion_iva'] ?? 'Consumidor Final') ?>
        </div>
    </div>
    <hr />

    <?php if ($isTicket): ?>
        <?php foreach ($items as $it):
            $qty = max(1, (int)($it['qty'] ?? 1));
            $netPrice = (int)($it['unit_price_cents'] ?? 0);
            $itemIvaCents = (int)($it['iva_cents'] ?? 0);
            $unitDisplay = $discriminaIva ? $netPrice : $netPrice + (int)round($itemIvaCents / $qty);
            $totalDisplay = (int)($it['total_cents'] ?? 0);
            $dtoPct = (float)($it['descuento_pct'] ?? 0);
        ?>
        <div class="ticket-item">
            <div class="ticket-item-name"><?= htmlspecialchars((string)($it['producto'] ?? '')) ?><?= ($it['variedad'] ?? '') ? ' (' . htmlspecialchars($it['variedad']) . ')' : '' ?></div>
            <div class="ticket-item-line"><span><?= $qty ?> x <?= htmlspecialchars(Format::moneyRoundedFromCents($unitDisplay)) ?><?= $dtoPct > 0 ? ' (-' . rtrim(rtrim(number_format($dtoPct, 2, ',', '.'), '0'), ',') . '%)' : '' ?></span><strong><?= htmlspecialchars(Format::moneyRoundedFromCents($totalDisplay)) ?></strong></div>
        </div>
        <?php endforeach; ?>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Cant</th>
                <th>Producto</th>
                <th class="text-right">Precio</th>
                <th class="text-right">Dto.</th>
                <th class="text-right">Total</th>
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
                <td class="text-center"><?= $qty ?></td>
                <td><?= htmlspecialchars((string)($it['producto'] ?? '')) ?><?= ($it['variedad'] ?? '') ? ' (' . htmlspecialchars($it['variedad']) . ')' : '' ?></td>
                <td class="text-right"><?= htmlspecialchars(Format::moneyRoundedFromCents($unitDisplay)) ?></td>
                <td class="text-right"><?= ((float)($it['descuento_pct'] ?? 0) > 0 ? rtrim(rtrim(number_format((float)$it['descuento_pct'], 2, ',', '.'), '0'), ',') . ' %' : '—') ?></td>
                <td class="text-right"><?= htmlspecialchars(Format::moneyRoundedFromCents($totalDisplay)) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <div class="totals">
        <?php if ($discriminaIva): ?>
        <div class="row"><span>Subtotal:</span><span><?= htmlspecialchars(Format::moneyRoundedFromCents($subtotalCents)) ?></span></div>
        <div class="row"><span>IVA:</span><span><?= htmlspecialchars(Format::moneyRoundedFromCents($ivaTotalCents)) ?></span></div>
        <?php else: ?>
        <div class="row"><span>Subtotal (con IVA):</span><span><?= htmlspecialchars(Format::moneyRoundedFromCents($subtotalCents + $ivaTotalCents)) ?></span></div>
        <?php endif; ?>
        <?php $descuento = $descuentoCents; ?>
        <?php if ($descuento > 0): ?>
        <div class="row"><span>Descuento:</span><span>-<?= htmlspecialchars(Format::moneyRoundedFromCents($descuento)) ?></span></div>
        <?php endif; ?>
        <?php if ($puntosCents > 0): ?>
        <div class="row"><span>Canje puntos:</span><span>-<?= htmlspecialchars(Format::moneyRoundedFromCents($puntosCents)) ?> (<?= (int)($puntosCents / 100) ?> pts)</span></div>
        <?php endif; ?>
        <?php if ($redondeoCents !== 0): ?>
        <div class="row"><span>Redondeo al peso:</span><span><?= $redondeoCents > 0 ? '+' : '−' ?><?= htmlspecialchars(Format::moneyFromCents(abs($redondeoCents))) ?></span></div>
        <?php endif; ?>
        <div class="row total"><span>TOTAL:</span><span><?= htmlspecialchars(Format::moneyRoundedFromCents($totalCents)) ?></span></div>
    </div>

    <?php if ($pagos): ?>
    <hr />
    <div class="totals">
        <?php foreach ($pagos as $pg): ?>
        <?php $label = $formaPagoLabels[$pg['forma_pago'] ?? ''] ?? $pg['forma_pago'] ?? ''; ?>
        <?php if ($label === 'Cheque'): $label = 'Cheque' . ($pg['banco_nombre'] ?? $pg['cheque_banco'] ?? '' ? ' ' . htmlspecialchars($pg['banco_nombre'] ?? $pg['cheque_banco']) : '') . ($pg['numero_cheque'] ? ' N°' . htmlspecialchars($pg['numero_cheque']) : ''); endif; ?>
        <?php if ($pg['forma_pago'] === 'tarjeta_credito'): $label .= $pg['cupon_numero'] ? ' - Cupón N°' . htmlspecialchars($pg['cupon_numero']) : ''; endif; ?>
        <?php if ($pg['forma_pago'] === 'cuenta_corriente'): $label .= $pg['plazo_descripcion'] ? ' - ' . htmlspecialchars($pg['plazo_descripcion']) : ''; endif; ?>
        <?php if (!empty($pg['moneda']) && (int)($pg['monto_moneda_cents'] ?? 0) > 0): $label .= ' (' . $pg['moneda'] . ' ' . number_format((int)$pg['monto_moneda_cents'] / 100, 2, ',', '.') . (!empty($pg['cotizacion']) ? ' · TC ' . number_format((float)$pg['cotizacion'], 2, ',', '.') : '') . ')'; endif; ?>
        <div class="row"><span><?= htmlspecialchars($label) ?>:</span><span><?= htmlspecialchars(Format::moneyRoundedFromCents((int)($pg['monto_cents'] ?? 0))) ?></span></div>
        <?php endforeach; ?>
    </div>
        <?php endif; ?>

        <?php if (($puntosObtenidos ?? 0) > 0 || ($puntosTotales ?? 0) > 0): ?>
        <div class="totals">
            <?php if (($puntosObtenidos ?? 0) > 0): ?>
            <div class="row"><span>Puntos sumados en esta compra:</span><span><?= (int)$puntosObtenidos ?> pts</span></div>
            <?php endif; ?>
            <?php if (($puntosTotales ?? 0) > 0): ?>
            <div class="row"><span>Total de puntos acumulados:</span><span><?= (int)$puntosTotales ?> pts</span></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <hr />
        <?php if ($qrUrl ?? null): ?>
    <div style="text-align:center;margin:8px 0">
        <img src="https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=<?= urlencode($qrUrl) ?>" alt="Código QR AFIP" style="width:120px;height:120px" />
    </div>
    <?php endif; ?>
    <div class="footer">
        <p>Gracias por su compra</p>
        <p>www.perfushopping.com.ar</p>
    </div>
    <?php if ($esEnvio): ?>
    <div class="ticket-separator" aria-hidden="true">··········································</div>
    <section class="shipping-slip">
        <div class="shipping-slip-header">
            <img class="shipping-slip-logo" src="<?= htmlspecialchars($logoUrl) ?>" alt="Perfushopping" onerror="this.style.display='none'" />
            <div>DETALLE DEL ENVÍO</div>
        </div>
        <div class="shipping-slip-row"><strong>Factura:</strong> <?= htmlspecialchars((string)($factura['codigo'] ?? '')) ?></div>
        <div class="shipping-slip-row"><strong>Destinatario:</strong> <?= htmlspecialchars((string)($factura['cliente_nombre'] ?? '')) ?></div>
        <?php if (trim((string)($factura['transporte'] ?? '')) !== ''): ?>
        <div class="shipping-slip-row"><strong>Transporte:</strong> <?= htmlspecialchars($transportes[(string)$factura['transporte']] ?? (string)$factura['transporte']) ?></div>
        <?php endif; ?>
        <?php if (trim((string)($factura['envio_direccion'] ?? '')) !== ''): ?>
        <div class="shipping-slip-row"><strong>Dirección:</strong> <?= htmlspecialchars((string)$factura['envio_direccion']) ?></div>
        <?php endif; ?>
        <?php if (trim((string)($factura['cliente_tele'] ?? '')) !== ''): ?>
        <div class="shipping-slip-row"><strong>Teléfono:</strong> <?= htmlspecialchars((string)$factura['cliente_tele']) ?></div>
        <?php endif; ?>
        <?php if (trim((string)($factura['envio_observacion'] ?? '')) !== ''): ?>
        <div class="shipping-slip-row"><strong>Observaciones:</strong> <?= nl2br(htmlspecialchars((string)$factura['envio_observacion'])) ?></div>
        <?php endif; ?>
        <?php if (trim((string)($factura['envio_numero'] ?? '')) !== ''): ?>
        <div class="shipping-slip-row"><strong>Seguimiento:</strong> <?= htmlspecialchars((string)$factura['envio_numero']) ?></div>
        <?php endif; ?>
        <?php if (trim((string)($factura['envio_estado'] ?? '')) !== ''): ?>
        <div class="shipping-slip-row"><strong>Estado:</strong> <?= htmlspecialchars($estadosEnvio[(string)$factura['envio_estado']] ?? (string)$factura['envio_estado']) ?></div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if ($isTicket): ?><div class="cut-space"></div><?php endif; ?>

    <div class="no-print" style="text-align:center;margin-top:20px">
        <button onclick="window.print()" style="padding:8px 24px;font-size:14px;cursor:pointer">🖨 Imprimir</button>
        <button onclick="window.close()" style="padding:8px 24px;font-size:14px;cursor:pointer">Cerrar</button>
    </div>
</body>
</html>
