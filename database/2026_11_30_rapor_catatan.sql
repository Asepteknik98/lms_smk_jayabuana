-- Additive migration: existing report notes and all school data remain unchanged.
-- siswa_id = 0 stores the class-wide note; other IDs store personal notes.
CREATE TABLE IF NOT EXISTS rapor_catatan (
 kelas_id INT UNSIGNED NOT NULL,
 tahun_ajaran VARCHAR(10) NOT NULL,
 semester ENUM('Ganjil','Genap') NOT NULL,
 siswa_id INT UNSIGNED NOT NULL DEFAULT 0,
 catatan TEXT NOT NULL,
 updated_by INT UNSIGNED NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (kelas_id,tahun_ajaran,semester,siswa_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
