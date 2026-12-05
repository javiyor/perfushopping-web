-- Datos bancarios y notas adicionales para proveedores del ERP.
ALTER TABLE proveedo
  ADD COLUMN IF NOT EXISTS cbu VARCHAR(22) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS alias_transferencia VARCHAR(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS observaciones TEXT DEFAULT NULL;
