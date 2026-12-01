-- Set the administrator's publication date only for Ganjil 2026/2027.
-- Existing homeroom assignments, locks, grades and report snapshots stay intact.
INSERT INTO rapor_administrasi(kelas_id,tahun_ajaran,semester,jenis,tanggal_terbit)
SELECT k.id,'2026/2027','Ganjil',j.jenis,'2026-12-18'
FROM kelas k
CROSS JOIN (SELECT 'UTS' jenis UNION ALL SELECT 'UAS') j
WHERE EXISTS(SELECT 1 FROM pengajaran p WHERE p.kelas_id=k.id AND p.tahun_ajaran='2026/2027' AND p.semester='Ganjil')
   OR EXISTS(SELECT 1 FROM rapor r WHERE r.kelas_id=k.id AND r.tahun_ajaran='2026/2027' AND r.semester='Ganjil')
ON DUPLICATE KEY UPDATE tanggal_terbit=VALUES(tanggal_terbit);

UPDATE rapor_administrasi SET tanggal_terbit='2026-12-18'
WHERE tahun_ajaran='2026/2027' AND semester='Ganjil';
