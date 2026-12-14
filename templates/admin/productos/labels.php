<?php
use Perfushopping\Web\Support\Barcode;

$product = $product ?? [];
$variants = $variants ?? [];
$showPrice = $showPrice ?? true;
$showWholesale = $showWholesale ?? false;
$showDesc = $showDesc ?? true;
$showVariant = $showVariant ?? true;
$quantities = $quantities ?? [];
$selectedVariants = $selectedVariants ?? [];

$productName = (string)($product['produ'] ?? '');
$descripcion = trim((string)($product['observ'] ?? ''));
$priceGross = number_format((float)($product['precio'] ?? 0) * (1 + ((float)($product['tiva'] ?? 0) / 100)), 0, ',', '.');
$priceGrossWs = number_format((float)($product['precio1'] ?? 0) * (1 + ((float)($product['tiva'] ?? 0) / 100)), 0, ',', '.');
$idprodu = (int)($product['idprodu'] ?? 0);
$isPost = count($selectedVariants) > 0;
$impresoraEtiquetas = $impresoraEtiquetas ?? null;
?>
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Etiquetas - <?= htmlspecialchars(mb_substr($productName, 0, 30)) ?></title>
<style>
@page { margin:0; size:80mm 26mm; }
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family:Arial,Helvetica,sans-serif; width:80mm; }
.config-bar { display:none; }
.label-grid { display:flex; flex-direction:column; gap:2mm; padding:2mm 1mm; }
.label-row { display:grid; grid-template-columns:38mm 36mm; column-gap:4mm; justify-content:center; width:80mm; min-height:26mm; }
.label {
    width:38mm; min-height:25mm; margin:0;
    display:flex; flex-direction:column; align-items:center;
    border:1px dashed #ccc; overflow:hidden; padding:0.4mm;
}
.label .row-produ { flex:0 0 3.8mm; height:3.8mm; font-size:8px; font-weight:bold; text-align:center; line-height:1.05; overflow:hidden; word-break:break-all; width:100%; }
.label .row-id { flex:0 0 auto; width:100%; font-size:7px; color:#555; text-align:center; line-height:1; margin:0; white-space:nowrap; overflow:hidden; }
.label .row-price { flex:0 0 auto; font-size:11px; line-height:1.1; font-weight:bold; margin:0; }
.label .row-price-ws { flex:0 0 auto; font-size:8px; color:#666; }
.label .barcode-wrap { flex:0 0 auto; width:100%; margin-top:0; line-height:0; }
.label-right { width:36mm; }
@media print {
    html, body { width:80mm !important; min-width:80mm !important; max-width:80mm !important; margin:0 !important; padding:0 !important; }
    .label-grid {
        display:block !important;
        width:80mm !important;
        max-width:80mm !important;
        padding:0 !important;
    }
    .label-row {
        display:grid !important;
        grid-template-columns:38mm 36mm !important;
        column-gap:4mm !important;
        justify-content:center !important;
        width:80mm !important;
        height:26mm !important;
        min-height:26mm !important;
        padding:0 1mm !important;
        break-after:page;
        page-break-after:always;
    }
    .label-row:last-child { break-after:auto; page-break-after:auto; }
    .label { width:38mm !important; height:25mm !important; min-height:25mm !important; margin:0 !important; break-inside:avoid; page-break-inside:avoid; transform:none !important; }
    .label-right { width:36mm !important; }
    .label { border:none; }
    .config-bar { display:none !important; }
    .selection-form { display:none !important; }
}
@media screen {
    body { width:auto; min-width:80mm; padding:10px; background:#f5f5f5; }
    .config-bar { display:block; background:#fff; border-radius:8px; padding:10px; margin-bottom:10px; max-width:180mm; font-family:Arial,sans-serif; font-size:13px; }
    .config-bar label { margin-right:15px; cursor:pointer; }
    .config-bar .btn-print { margin-left:10px; }
    .label-grid { background:#fff; border-radius:8px; padding:4mm; max-width:180mm; width:auto; }
    .label-row { background:#fff; border:1px solid #ddd; border-radius:2px; padding:1mm; }
    .label { border:1px solid #ddd; border-radius:2px; }
    .selection-form { max-width: 180mm; margin-bottom: 20px; padding: 15px; background: #fff; border-radius: 8px; border: 1px solid #ddd; }
    .selection-form h4 { margin: 0 0 15px; font-size: 14px; }
    .variant-row { display: flex; align-items: center; gap: 10px; padding: 8px; margin-bottom: 8px; background: #f8f9fa; border-radius: 4px; }
    .variant-row input[type="checkbox"] { width: 18px; height: 18px; }
    .variant-row .variant-info { flex: 1; font-size: 13px; }
    .variant-row .variant-name { font-weight: bold; }
    .variant-row .variant-code { font-size: 11px; color: #666; }
    .variant-row input[type="number"] { width: 60px; padding: 4px; font-size: 13px; }
    .selection-form .btn { margin-top: 15px; }
}
</style>
</head><body>
<?php if (!$isPost): ?>
<!-- Formulario de selección -->
<div class="selection-form">
    <h4>Seleccionar variedades e indicar cantidades</h4>
    <?php if ($impresoraEtiquetas): ?>
    <div class="alert alert-info py-2 small" style="margin-bottom:12px">
        <i class="bi bi-printer"></i>
        Impresora de etiquetas: <strong><?= htmlspecialchars((string)($impresoraEtiquetas['nombre'] ?? '')) ?></strong>
        (<?= htmlspecialchars((string)(($impresoraEtiquetas['formato'] ?? '') ?: '80mm')) ?>)
        · <a href="/admin/impresion/impresoras">Cambiar</a>
    </div>
    <?php endif; ?>
    <form method="post" action="/admin/productos/etiquetas/<?= $idprodu ?>">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
        <?php foreach ($variants as $v): 
            $variantId = (int)($v['idcodgusto'] ?? 0);
            $variantName = htmlspecialchars((string)($v['nomgusto'] ?? ''));
            $codscan = htmlspecialchars((string)($v['codscan'] ?? ''));
            $stock = (int)($v['stockact'] ?? 0);
        ?>
        <div class="variant-row">
            <input type="checkbox" name="variants[]" value="<?= $variantId ?>" checked>
            <div class="variant-info">
                <div class="variant-name"><?= $variantName ?></div>
                <?php if ($codscan): ?>
                    <div class="variant-code">Cód: <?= $codscan ?> | Stock: <?= $stock ?></div>
                <?php else: ?>
                    <div class="variant-code">Stock: <?= $stock ?></div>
                <?php endif; ?>
            </div>
            <label>Cant:
                <input type="number" name="qty[<?= $variantId ?>]" value="1" min="1" max="999" style="width:60px">
            </label>
        </div>
        <?php endforeach; ?>
        <div style="display:flex;gap:10px;align-items:center;margin-top:12px;flex-wrap:wrap">
            <label style="font-size:13px">DPI:
                <select name="dpi" style="width:70px">
                    <option value="203">203</option>
                    <option value="300">300</option>
                </select>
            </label>
            <label style="font-size:13px">Rotación:
                <select name="rot" style="width:90px">
                    <option value="0" selected>0°</option>
                    <option value="1">90°</option>
                    <option value="2">180°</option>
                    <option value="3">270°</option>
                </select>
            </label>
            <?php if ((float)($product['precio1'] ?? 0) > 0): ?>
                <label class="form-check mb-0" style="font-size:13px">
                    <input class="form-check-input" type="checkbox" name="precio_mayorista" value="1" <?= $showWholesale ? 'checked' : '' ?> />
                    <span class="form-check-label">Agregar precio por mayor</span>
                </label>
            <?php endif; ?>
            <button type="submit" class="btn btn-accent btn-print"><i class="bi bi-print"></i> Generar e imprimir etiquetas</button>
            <button type="submit" formaction="/admin/productos/etiquetas/epl/<?= $idprodu ?>" class="btn btn-outline-secondary btn-print"><i class="bi bi-file-earmark-arrow-down"></i> Descargar EPL (Honeywell PC42t)</button>
        </div>
    </form>
</div>
<?php else: ?>
<!-- Etiquetas para imprimir -->
<div class="config-bar" id="configBar">
    <label><input type="checkbox" id="chkPrice" <?= $showPrice ? 'checked' : '' ?> onchange="toggleLabels()"> Precio público</label>
    <?php if ((float)($product['precio1'] ?? 0) > 0): ?>
        <label><input type="checkbox" id="chkWholesale" <?= $showWholesale ? 'checked' : '' ?> onchange="toggleLabels()"> Precio por mayor</label>
    <?php endif; ?>
    <label><input type="checkbox" id="chkDesc" <?= $showDesc ? 'checked' : '' ?> onchange="toggleLabels()"> Descripci&oacute;n</label>
    <label><input type="checkbox" id="chkVariant" <?= $showVariant ? 'checked' : '' ?> onchange="toggleLabels()"> Variedad</label>
    <button class="btn-print" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir</button>
    <a href="/admin/productos/<?= $idprodu ?>" class="btn-print" style="text-decoration:none">Volver</a>
</div>
<?php $labelIndex = 0; ?>
<div class="label-grid" id="labelGrid">
<?php foreach ($variants as $v):
    $variantId = (int)($v['idcodgusto'] ?? 0);
    $qty = max(1, (int)($quantities[$variantId] ?? 1));
    $codscan = trim((string)($v['codscan'] ?? ''));
    $ean = ($codscan !== '' && strlen($codscan) === 13 && ctype_digit($codscan))
        ? $codscan
        : Barcode::ean13((int)($v['idcodgusto'] ?? 0));
    $variantName = htmlspecialchars((string)($v['nomgusto'] ?? ''));
?>
    <?php for ($i = 0; $i < $qty; $i++): ?>
    <?php if ($labelIndex % 2 === 0): ?><div class="label-row"><?php endif; ?>
    <div class="label<?= $labelIndex % 2 === 1 ? ' label-right' : '' ?>">
        <div class="row-produ"><?= htmlspecialchars(mb_substr($productName, 0, 50)) ?></div>
        <div class="row-id">#<?= $idprodu ?><?php if ($variantName): ?> / <span class="name-variant"><?= $variantName ?></span><?php endif; ?></div>
        <div class="row-price">$<?= $priceGross ?></div>
        <div class="row-price-ws" style="<?= $showWholesale ? '' : 'display:none' ?>">May: $<?= $priceGrossWs ?></div>
        <div class="barcode-wrap"><?= Barcode::ean13Svg($ean, 65) ?></div>
    </div>
    <?php $labelIndex++; ?>
    <?php if ($labelIndex % 2 === 0): ?></div><?php endif; ?>
    <?php endfor; ?>
<?php endforeach; ?>
<?php if ($labelIndex % 2 === 1): ?></div><?php endif; ?>
</div>
<script>
function toggleLabels() {
    const showPrice = document.getElementById('chkPrice').checked;
    const wholesaleToggle = document.getElementById('chkWholesale');
    const showWholesale = wholesaleToggle ? wholesaleToggle.checked : false;
    const showDesc = document.getElementById('chkDesc').checked;
    const showVar = document.getElementById('chkVariant').checked;
    document.querySelectorAll('#labelGrid .label').forEach(function(el) {
        el.querySelector('.row-price').style.display = showPrice ? '' : 'none';
        el.querySelector('.row-price-ws').style.display = showWholesale ? '' : 'none';
        const varEl = el.querySelector('.name-variant');
        if (varEl) varEl.style.display = showVar ? '' : 'none';
        const idEl = el.querySelector('.row-id');
        if (idEl) {
            const txt = idEl.textContent || '';
            idEl.style.display = (!showVar && txt.includes(' / ')) ? 'none' : '';
        }
    });
}
toggleLabels();
</script>
<?php endif; ?>
</body></html>
