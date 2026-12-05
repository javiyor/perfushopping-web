<?php
$list = $list ?? [];
$sucursales = $sucursales ?? [];
$flash = $flash ?? null;
$baseUrl = rtrim(\Perfushopping\Web\Support\Format::baseUrl(), '/');
?>
<?php if ($flash): ?>
<div class="alert alert-<?= ($flash['type'] ?? '') === 'ok' ? 'success' : 'danger' ?> py-2">
    <?= htmlspecialchars((string)($flash['text'] ?? '')) ?>
</div>
<?php endif; ?>
<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1">Impresoras de tickets</h4>
        <p class="text-muted small mb-0">Asociá una impresora activa a cada punto de venta para imprimir las facturas.</p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary btn-sm" href="/admin/impresion/spooler"><i class="bi bi-printer"></i> Spooler</a>
        <button class="btn btn-accent btn-sm" onclick="abrirModal(null)"><i class="bi bi-plus-lg"></i> Nueva</button>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-admin table-hover mb-0">
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Punto de venta</th>
                    <th>Sucursal</th>
                    <th>Papel</th>
                    <th>Estado</th>
                    <th>Impresora de etiquetas</th>
                    <th style="width:245px">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Todavía no hay impresoras configuradas. Agregá una por cada punto de venta.</td></tr>
                <?php else: ?>
                    <?php foreach ($list as $imp): ?>
                    <tr>
                        <td class="fw-semibold"><?= htmlspecialchars((string)($imp['nombre'] ?? '')) ?></td>
                        <td><span class="badge bg-primary">PV <?= (int)($imp['punto_venta'] ?? 0) ?></span></td>
                        <td class="small"><?= htmlspecialchars((string)($imp['sucursal_nombre'] ?? '—')) ?></td>
                        <td class="small"><?= htmlspecialchars((string)($imp['formato'] ?? '80mm')) ?></td>
                        <td>
                            <?php if (!empty($imp['activo'])): ?>
                                <span class="badge bg-success">Activa</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Inactiva</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($imp['etiquetas_default'])): ?>
                                <form method="post" action="/admin/impresion/impresora/etiquetas" class="d-inline">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                                    <input type="hidden" name="id" value="<?= (int)$imp['id'] ?>" />
                                    <input type="hidden" name="quitar" value="1" />
                                    <button type="submit" class="btn btn-sm badge text-bg-warning border-0" title="Desmarcar como impresora para etiquetas"><i class="bi bi-star-fill"></i> Predeterminada</button>
                                </form>
                            <?php else: ?>
                                <form method="post" action="/admin/impresion/impresora/etiquetas" class="d-inline">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                                    <input type="hidden" name="id" value="<?= (int)$imp['id'] ?>" />
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Usar para imprimir etiquetas de productos"><i class="bi bi-star"></i> Usar</button>
                                </form>
                            <?php endif; ?>
                        </td>
                        <td>
                            <button class="btn btn-sm btn-outline-secondary" onclick="abrirModal(<?= (int)$imp['id'] ?>)" title="Editar configuración"><i class="bi bi-pencil"></i> Editar</button>
                            <form method="post" action="/admin/impresion/impresora/toggle" class="d-inline">
                                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                                <input type="hidden" name="id" value="<?= (int)$imp['id'] ?>" />
                                <button type="submit" class="btn btn-sm btn-outline-warning" title="<?= !empty($imp['activo']) ? 'Desactivar' : 'Activar' ?>"><i class="bi bi-power"></i> <?= !empty($imp['activo']) ? 'Desactivar' : 'Activar' ?></button>
                            </form>
                            <form method="post" action="/admin/impresion/impresora/eliminar" class="d-inline" onsubmit="return confirm('¿Eliminar esta impresora?')">
                                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                                <input type="hidden" name="id" value="<?= (int)$imp['id'] ?>" />
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar impresora"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card border-primary-subtle bg-primary-subtle mt-3">
    <div class="card-body">
        <h6 class="fw-bold"><i class="bi bi-info-circle"></i> ¿Cómo activar la impresión automática?</h6>
        <ol class="small mb-2">
            <li>Verificá que haya una impresora <strong>activa</strong> para el punto de venta de la caja.</li>
            <li>En la computadora de la caja, iniciá sesión y abrí el <a href="/admin/impresion/spooler"><strong>Spooler de impresión</strong></a>.</li>
            <li>Dejá esa pantalla abierta. Las facturas nuevas se enviarán a la impresora automáticamente.</li>
        </ol>
        <div class="small text-muted">Para el uso habitual no hace falta copiar enlaces ni tokens. “Papel” indica el ancho configurado del ticket.</div>
    </div>
</div>

<details class="card shadow-sm mt-3">
    <summary class="card-header bg-white fw-semibold" style="cursor:pointer">Integración técnica con un agente local (opcional)</summary>
    <div class="card-body">
        <p class="small text-muted">Esto no es una página para abrir manualmente. Solo se usa si tenés un programa agente instalado en la computadora de impresión; el agente consulta la API con el token privado de cada impresora.</p>
        <?php if ($list): ?>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>Impresora</th><th>Punto de venta</th><th>Dirección para el agente</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($list as $imp): $apiUrl = $baseUrl . '/api/print/jobs?token=' . rawurlencode((string)($imp['token'] ?? '')); ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($imp['nombre'] ?? '')) ?></td>
                        <td>PV <?= (int)($imp['punto_venta'] ?? 0) ?></td>
                        <td><code class="small text-break"><?= htmlspecialchars($apiUrl) ?></code></td>
                        <td><button class="btn btn-sm btn-outline-secondary" type="button" onclick="copiarDireccionAgente(this)" data-url="<?= htmlspecialchars($apiUrl, ENT_QUOTES) ?>"><i class="bi bi-clipboard"></i> Copiar</button></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="modalImpresora" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" action="/admin/impresion/impresora/guardar" class="modal-content">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
            <input type="hidden" name="id" id="inputId" value="" />
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Nueva impresora</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Nombre</label>
                    <input type="text" name="nombre" id="inputNombre" class="form-control" required placeholder="Ej: Ticket mostrador" />
                </div>
                <div class="row mb-3">
                    <div class="col">
                        <label class="form-label">Punto de venta (ARCA)</label>
                        <input type="number" name="punto_venta" id="inputPv" class="form-control" min="1" required />
                    </div>
                    <div class="col">
                        <label class="form-label">Sucursal</label>
                        <select name="sucursal_id" id="inputSucursal" class="form-select">
                            <option value="">—</option>
                            <?php foreach ($sucursales as $s): ?>
                            <option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars((string)($s['nomsuc'] ?? '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col">
                        <label class="form-label">Papel</label>
                        <select name="formato" id="inputFormato" class="form-select">
                            <option value="80mm">80mm</option>
                            <option value="58mm">58mm</option>
                        </select>
                    </div>
                </div>
                <div class="form-check">
                    <input type="checkbox" name="activo" id="inputActivo" class="form-check-input" value="1" checked />
                    <label class="form-check-label" for="inputActivo">Activa</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-accent">Guardar</button>
            </div>
        </form>
    </div>
</div>

<script>
const impresoras = <?= json_encode(array_map(function($imp) {
    return [
        'id' => (int)$imp['id'],
        'nombre' => $imp['nombre'] ?? '',
        'punto_venta' => (int)($imp['punto_venta'] ?? 0),
        'sucursal_id' => (int)($imp['sucursal_id'] ?? 0),
        'formato' => (string)($imp['formato'] ?? '80mm'),
        'activo' => !empty($imp['activo']),
    ];
}, $list)) ?>;

function copiarDireccionAgente(button) {
    const url = button.dataset.url || '';
    if (!url) return;
    if (!navigator.clipboard || !navigator.clipboard.writeText) {
        window.prompt('Copiá la dirección del agente:', url);
        return;
    }
    navigator.clipboard.writeText(url).then(function() {
        const anterior = button.innerHTML;
        button.innerHTML = '<i class="bi bi-check-lg"></i> Copiado';
        setTimeout(function() { button.innerHTML = anterior; }, 1500);
    }).catch(function() {
        window.prompt('Copiá la dirección del agente:', url);
    });
}

function abrirModal(id) {
    const modal = new bootstrap.Modal(document.getElementById('modalImpresora'));
    document.getElementById('inputId').value = '';
    document.getElementById('inputNombre').value = '';
    document.getElementById('inputPv').value = '';
    document.getElementById('inputSucursal').value = '';
    document.getElementById('inputFormato').value = '80mm';
    document.getElementById('inputActivo').checked = true;
    document.getElementById('modalTitle').textContent = 'Nueva impresora';

    if (id) {
        const imp = impresoras.find(x => x.id === id);
        if (imp) {
            document.getElementById('inputId').value = imp.id;
            document.getElementById('inputNombre').value = imp.nombre;
            document.getElementById('inputPv').value = imp.punto_venta;
            document.getElementById('inputSucursal').value = imp.sucursal_id || '';
            document.getElementById('inputFormato').value = imp.formato || '80mm';
            document.getElementById('inputActivo').checked = imp.activo;
            document.getElementById('modalTitle').textContent = 'Editar impresora';
        }
    }
    modal.show();
}
</script>
