-- ============================================================
-- MIGRACIÓN: Rol "Consulta Pagos" (solo consulta, sin acciones)
-- Fecha: 2026-12-04
-- ============================================================

INSERT INTO `roles` (`nombre`)
SELECT 'Consulta Pagos' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `nombre` = 'Consulta Pagos');
