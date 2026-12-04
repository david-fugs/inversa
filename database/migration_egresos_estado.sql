-- ============================================================
-- MIGRACIÓN: Estado de los comprobantes de egreso
-- Fecha: 2026-12-04
-- pendiente  -> recién subido
-- legalizado -> marcado como legalizado
-- anulado    -> no se puede editar ni agregarle nada más
-- ============================================================

ALTER TABLE `egresos_documentos`
    ADD COLUMN `estado` ENUM('pendiente','legalizado','anulado') NOT NULL DEFAULT 'pendiente',
    ADD COLUMN `observacion` VARCHAR(255) NULL,
    ADD COLUMN `estado_por` INT UNSIGNED NULL,
    ADD COLUMN `estado_at` DATETIME NULL;
