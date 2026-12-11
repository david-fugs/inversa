-- Nombre y cédula de quien firma el servicio de vuelo (SATENA)
ALTER TABLE `flight_services`
    ADD COLUMN `firma_nombre` VARCHAR(150) NULL DEFAULT NULL COMMENT 'Nombre de quien firma' AFTER `firma_path`,
    ADD COLUMN `firma_cedula` VARCHAR(30) NULL DEFAULT NULL COMMENT 'Cédula de quien firma' AFTER `firma_nombre`;
