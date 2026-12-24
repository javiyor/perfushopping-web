<?php
$cheque = $cheque ?? [];
$esPropio = (string)($cheque['tipo'] ?? '') === 'propio';
$fechaEmision = substr((string)($cheque['fecha_emision'] ?? ''), 0, 10);
$fechaVencimiento = substr((string)($cheque['fecha_vencimiento'] ?? ''), 0, 10);
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="/admin/cheques">Cheques</a></li>
        <li class="breadcrumb-item"><a href="/admin/cheques/<?= (int)($cheque['id'] ?? 0) ?>">Cheque #<?= (int)($cheque['id'] ?? 0) ?></a></li>
        <li class="breadcrumb-item active">Editar</li>
    </ol>
</nav>

<div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">Editar cheque <?= $esPropio ? 'propio' : 'de tercero' ?> #<?= (int)($cheque['id'] ?? 0) ?></div>
    <div class="card-body">
        <form method="post" action="/admin/cheques/guardar">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
            <input type="hidden" name="id" value="<?= (int)($cheque['id'] ?? 0) ?>" />
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Número de cheque <span class="text-danger">*</span></label>
                    <input class="form-control" name="numero_cheque" maxlength="30" value="<?= htmlspecialchars((string)($cheque['numero_cheque'] ?? '')) ?>" required />
                </div>
                <div class="col-md-6">
                    <label class="form-label">Banco emisor</label>
                    <input class="form-control" name="banco_emisor" maxlength="100" value="<?= htmlspecialchars((string)($cheque['banco_emisor'] ?? '')) ?>" />
                </div>
                <div class="col-md-6">
                    <label class="form-label">Titular</label>
                    <input class="form-control" name="titular" maxlength="200" value="<?= htmlspecialchars((string)($cheque['titular'] ?? '')) ?>" />
                </div>
                <div class="col-md-6">
                    <label class="form-label">CUIT del titular</label>
                    <input class="form-control" name="cuit_titular" maxlength="20" value="<?= htmlspecialchars((string)($cheque['cuit_titular'] ?? '')) ?>" />
                </div>
                <?php if (!$esPropio): ?>
                <div class="col-md-6">
                    <label class="form-label">Quién lo entregó</label>
                    <input class="form-control" name="quien_entrego" maxlength="200" value="<?= htmlspecialchars((string)($cheque['quien_entrego'] ?? '')) ?>" />
                </div>
                <?php endif; ?>
                <div class="col-md-6">
                    <label class="form-label">Monto <span class="text-danger">*</span></label>
                    <input class="form-control" type="number" name="monto" min="0.01" step="0.01" value="<?= number_format((int)($cheque['monto_cents'] ?? 0) / 100, 2, '.', '') ?>" required />
                </div>
                <div class="col-md-6">
                    <label class="form-label">Fecha de emisión <span class="text-danger">*</span></label>
                    <input class="form-control" type="date" name="fecha_emision" value="<?= htmlspecialchars($fechaEmision) ?>" required />
                </div>
                <div class="col-md-6">
                    <label class="form-label">Fecha de vencimiento</label>
                    <input class="form-control" type="date" name="fecha_vencimiento" value="<?= htmlspecialchars($fechaVencimiento === '0000-00-00' ? '' : $fechaVencimiento) ?>" />
                </div>
                <div class="col-md-6">
                    <label class="form-label">Cuenta bancaria <?= $esPropio ? '<span class="text-danger">*</span>' : '' ?></label>
                    <select class="form-select" name="banco_cuenta_id" <?= $esPropio ? 'required' : '' ?>>
                        <option value="">— Sin cuenta asociada —</option>
                        <?php foreach (($bancos ?? []) as $banco): ?>
                            <option value="<?= (int)$banco['id'] ?>" <?= (int)($cheque['banco_cuenta_id'] ?? 0) === (int)$banco['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string)($banco['banco'] ?? '')) ?> · <?= htmlspecialchars((string)($banco['numero_cuenta'] ?? '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Concepto</label>
                    <textarea class="form-control" name="concepto" rows="2" maxlength="255"><?= htmlspecialchars((string)($cheque['concepto'] ?? '')) ?></textarea>
                </div>
            </div>
            <div class="d-flex gap-2 mt-3">
                <button class="btn btn-accent" type="submit"><i class="bi bi-check-lg"></i> Guardar cambios</button>
                <a class="btn btn-outline-secondary" href="/admin/cheques/<?= (int)($cheque['id'] ?? 0) ?>">Cancelar</a>
            </div>
        </form>
        <div class="form-text mt-3">Solo se pueden editar cheques propios emitidos o cheques de terceros en cartera que no estén vinculados a pagos o movimientos bancarios.</div>
    </div>
</div>
