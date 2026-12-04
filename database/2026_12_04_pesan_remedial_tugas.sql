-- Existing message and grade records are preserved.
CREATE TABLE IF NOT EXISTS pesan_remedial_tugas (
 pesan_id BIGINT UNSIGNED NOT NULL,
 jenis ENUM('portofolio','esai') NOT NULL,
 jawaban MEDIUMTEXT NULL,
 file_jawaban VARCHAR(255) NULL,
 nama_file VARCHAR(255) NULL,
 dikumpulkan_pada DATETIME NULL,
 nilai DECIMAL(5,2) NULL,
 umpan_balik TEXT NULL,
 dinilai_pada DATETIME NULL,
 versi INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(pesan_id),
 CONSTRAINT fk_pesan_remedial_tugas_pesan FOREIGN KEY(pesan_id) REFERENCES pesan_remedial(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
