-- Independent PKL reports. No regular report tables or source grades are modified.
CREATE TABLE IF NOT EXISTS rapor_pkl_penugasan (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT,
 kelas_id INT UNSIGNED NOT NULL,
 tahun_ajaran VARCHAR(10) NOT NULL,
 semester ENUM('Ganjil','Genap') NOT NULL,
 wali_guru_id INT UNSIGNED NOT NULL,
 konsentrasi VARCHAR(150) NOT NULL DEFAULT '',
 nama_kepala_sekolah VARCHAR(100) NOT NULL DEFAULT '',
 tempat_terbit VARCHAR(100) NOT NULL DEFAULT '',
 tanggal_terbit DATE NULL,
 aktif TINYINT UNSIGNED NOT NULL DEFAULT 1,
 terkunci TINYINT UNSIGNED NOT NULL DEFAULT 0,
 versi INT UNSIGNED NOT NULL DEFAULT 1,
 updated_by INT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_pkl_kelas_periode(kelas_id,tahun_ajaran,semester),
 KEY idx_pkl_wali(wali_guru_id,aktif),
 CONSTRAINT fk_pkl_penugasan_kelas FOREIGN KEY(kelas_id) REFERENCES kelas(id) ON DELETE RESTRICT,
 CONSTRAINT fk_pkl_penugasan_wali FOREIGN KEY(wali_guru_id) REFERENCES guru(id) ON DELETE RESTRICT,
 CONSTRAINT fk_pkl_penugasan_editor FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rapor_pkl (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT,
 penugasan_id INT UNSIGNED NOT NULL,
 siswa_id INT UNSIGNED NOT NULL,
 nama_siswa VARCHAR(100) NOT NULL,
 nis VARCHAR(20) NOT NULL DEFAULT '',
 nisn VARCHAR(20) NOT NULL DEFAULT '',
 nama_kelas VARCHAR(50) NOT NULL,
 data LONGTEXT NOT NULL,
 versi INT UNSIGNED NOT NULL DEFAULT 1,
 updated_by INT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_pkl_siswa_penugasan(penugasan_id,siswa_id),
 CONSTRAINT fk_pkl_rapor_penugasan FOREIGN KEY(penugasan_id) REFERENCES rapor_pkl_penugasan(id) ON DELETE RESTRICT,
 CONSTRAINT fk_pkl_rapor_siswa FOREIGN KEY(siswa_id) REFERENCES siswa(id) ON DELETE RESTRICT,
 CONSTRAINT fk_pkl_rapor_editor FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rapor_pkl_log (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 penugasan_id INT UNSIGNED NOT NULL,
 rapor_id INT UNSIGNED NULL,
 user_id INT UNSIGNED NOT NULL,
 aksi VARCHAR(30) NOT NULL,
 sebelum LONGTEXT NULL,
 sesudah LONGTEXT NULL,
 dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 KEY idx_pkl_log_penugasan(penugasan_id,id),
 CONSTRAINT fk_pkl_log_penugasan FOREIGN KEY(penugasan_id) REFERENCES rapor_pkl_penugasan(id) ON DELETE RESTRICT,
 CONSTRAINT fk_pkl_log_rapor FOREIGN KEY(rapor_id) REFERENCES rapor_pkl(id) ON DELETE RESTRICT,
 CONSTRAINT fk_pkl_log_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
