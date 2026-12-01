-- Peringkat manual terpisah dari nilai dan perhitungan otomatis rapor.
CREATE TABLE IF NOT EXISTS rapor_peringkat_manual (
 rapor_id INT UNSIGNED NOT NULL PRIMARY KEY,
 peringkat SMALLINT UNSIGNED NULL,
 revisi INT UNSIGNED NOT NULL DEFAULT 1,
 updated_by INT UNSIGNED NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_peringkat_manual_rapor FOREIGN KEY (rapor_id) REFERENCES rapor(id) ON DELETE CASCADE,
 CONSTRAINT fk_peringkat_manual_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT chk_peringkat_manual_positif CHECK (peringkat IS NULL OR peringkat >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
