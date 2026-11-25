-- Firma dibujada (PNG 600x200) por servicio de vuelo, guardada en app/storage/flight_services
ALTER TABLE `flight_services`
    ADD COLUMN `firma_path` VARCHAR(255) NULL DEFAULT NULL
        COMMENT 'Archivo PNG de la firma del servicio';
