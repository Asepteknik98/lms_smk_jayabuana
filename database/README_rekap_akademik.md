# Pembaruan rekap akademik UTS / UAS

Jalankan `2026_10_03_capaian_penilaian.sql` pada database tujuan sebelum memasang pembaruan PHP. Migrasi menambahkan tabel capaian; nilai tetap menggunakan `nilai_komponen` dan riwayat tetap menggunakan `riwayat_nilai`.

Halaman rekap guru yang sudah ada juga memerlukan `2026_08_12_nilai_manual_guru.sql`. Untuk instalasi lama yang sudah memiliki tabel tugas manual tanpa kolom pertemuan, gunakan migrasi `2026_08_12_nilai_manual_pertemuan.sql` yang tersedia. Kedua tabel yang diperlukan sudah tersedia pada database lokal setelah pembaruan ini.

- Guru: buka Rekap Nilai, pilih pengajaran, lalu bagian **Nilai dan Deskripsi Capaian UTS / UAS**. Komponen UTS/UAS harus sudah ditambahkan. Simpan per siswa; draf tanpa nilai diperbolehkan. Nilai ujian dapat disimpan terpisah dari kelengkapan bobot nilai akhir.
- Admin: buka Rekap Nilai, pilih **Gabungan Semua Mapel UTS / UAS**. Pilih tahun ajaran, semester, kelas, dan mode per kelas/per siswa. Satu siswa satu baris; semua mapel berjajar horizontal dengan subkolom ulangan harian, tugas harian, kehadiran, UTS, UAS, nilai akhir dan deskripsi. UTS/UAS ditampilkan bersama dalam layar dan unduhan. Bobot dan sumber nilai otomatis mengikuti rekap guru. Nilai akhir ditandai belum lengkap jika nilai manual belum diisi, atau bobot belum tepat 100%.
- Lengkap berarti nilai dan deskripsi sudah tersimpan. Belum diisi berbeda dari nilai nol. Tidak ada langkah finalisasi tambahan; admin langsung melihat data guru yang tersimpan.
- Rekap mengikuti keanggotaan kelas siswa saat ini (`siswa.kelas_id`), sesuai struktur aplikasi. Riwayat keanggotaan kelas lintas tahun belum tersedia. Jika satu mapel memiliki beberapa pengajaran/guru, masing-masing ditampilkan dengan nama gurunya agar nilai tidak digabung tanpa aturan akademik.
- Excel menggunakan format XML Spreadsheet `.xls`, sesuai pola ekspor aplikasi. Excel memisahkan setiap mapel/pengajaran menjadi sheet sendiri, berisi identitas siswa, komponen nilai, UTS/UAS, nilai akhir, deskripsi. Nama sheet dibuat unik dan dibatasi 31 karakter; nama mapel lengkap serta guru tetap tercantum di judul sheet. Kolom identitas dan header dibekukan. PDF menggunakan halaman landscape lebar dengan mapel tetap berjajar horizontal; teks panjang diteruskan ke halaman berikutnya. Di atas 19 pengajaran, PDF membagi lebar ke beberapa bagian dengan identitas siswa diulang untuk menjaga batas ukuran halaman PDF. Deskripsi UTS dan UAS disertakan dengan label masing-masing.

Uji regresi: `node --test tests/rekap-akademik.test.cjs`. Data uji menggunakan tabel sementara pada koneksi database, tanpa mengubah catatan sekolah.


## Deskripsi tanpa komponen saran

Saran Capaian Pembelajaran tidak lagi menjadi isian rekap UTS/UAS atau
Capaian Satu Kelas, kolom monitoring/rekap gabungan, maupun kolom ekspor
rekap. Kelengkapan rekap dan kesiapan rapor tidak mensyaratkan saran.
Deskripsi capaian tetap diisi, disimpan dan tampil pada rapor seperti semula.
Kolom `saran` di database tidak dihapus; isi lama tidak dikosongkan atau ditimpa
saat guru menyimpan nilai/deskripsi atau mengimpor capaian.

Unduhan template impor UTS/UAS sekarang berupa XLSX dengan empat kolom:
Nama Siswa, Kelas, Nilai, Deskripsi Capaian Pembelajaran. Kolom lembar Excel,
area filter dan area judul berakhir di D. Komponen selain UTS/UAS tetap
memakai tiga kolom identitas/nilai. Template baru dibaca lewat nama header,
sehingga penghilangan kolom saran tidak menggeser nilai atau deskripsi.

File lama dengan kolom saran masih diterima; seluruh isian saran diabaikan,
termasuk teks panjang pada kolom tersebut. Format Asli/Penyesuaian tetap
berlaku. Nilai lama (termasuk nol) serta deskripsi yang terisi tidak ditimpa
melalui impor Excel. Mode Perbarui satu kelas hanya mengganti deskripsi,
memakai pratinjau dan pemeriksaan versi sebelumnya. Parameter saran pada
pemanggil/formulir lama sengaja diabaikan di server, bukan diteruskan ke
penyimpanan. Tidak ada migrasi baru.

Uji `tests/nilai-description-only.test.cjs` menjalankan formulir/endpoint PHP
nyata pada schema uji kosong: unduh template UTS dan UAS, lengkapi workbook,
unggah lewat multipart HTTP, konfirmasi, lalu cocokkan nilai/deskripsi/saran
langsung di database uji. Diperiksa juga format lama lima kolom, capaian kelas,
status lengkap tanpa saran, nilai nol, dan deskripsi pada template rapor.
`tests/nilai-import.test.cjs` dan `tests/rekap-akademik.test.cjs` mencakup
format XLS/XLSX lain, nama ganda, kelas/guru berbeda, rollback, konflik versi,
monitoring, serta ekspor yang disesuaikan. Semua menggunakan data sintetis.


## Pesan remedial nilai akhir

Jalankan `2026_12_04_pesan_remedial.sql` saat memasang pembaruan di server.
Skrip sudah diterapkan pada database lokal. Satu tabel `pesan_remedial`
menyimpan pesan, snapshot nilai/KKM/periode, fingerprint pengiriman, dan waktu
pesan ditandai dibaca. Tabel nilai dan rumus perhitungan tidak diubah.

Guru membuka Rekap Nilai > Kirim Pesan Remedial, atau tombol pada kolom Aksi
untuk satu siswa. Isi instruksi (maksimal 2000 karakter), batas waktu opsional
(WIB), dan pilih penerima. Siswa tuntas atau dengan bobot/nilai belum lengkap
tidak dapat dipilih. Server memeriksa ulang kepemilikan pengajaran, anggota
kelas, bobot 100%, nilai otomatis/pengganti manual dan KKM sebelum mengirim.
Simpan perubahan nilai di rekap terlebih dahulu. Label remedial di rekap
mengikuti KKM pengajaran, bukan angka tetap 75.

Pesan muncul di lonceng dashboard siswa dan menu Pesan Remedial. Pesan tetap
ada setelah batas waktu lewat; nilai dalam pesan merupakan snapshot saat
pengiriman. Siswa bisa menandai pesan telah dibaca. Guru melihat 100 pesan
terakhir pengajarannya beserta status dibaca; siswa melihat 200 pesan terakhir
miliknya. Pesan identik untuk siswa/pengajaran/nilai/KKM/instruksi/batas waktu
yang sama tidak dikirim ulang, termasuk ketika formulir dikirim dua kali.
Mengubah instruksi, batas waktu atau nilai menghasilkan pesan baru.

Pengujian memakai tabel sementara/database terisolasi, tidak mengirim pesan
ke siswa sekolah:
`node --test --test-concurrency=1 tests/pesan-remedial.test.cjs tests/pesan-remedial-http.test.cjs tests/rekap-akademik.test.cjs`.
Meliputi KKM selain 75, bobot/nilai belum lengkap, nilai otomatis dan manual,
penerima satu/banyak siswa, pengiriman ganda, CSRF, akses guru lain, akses
siswa lain, escaping instruksi, notifikasi, status dibaca, serta nilai dan
snapshot rapor yang tetap utuh.


## Tugas remedial nilai akhir: Portofolio dan Essai

Jalankan `2026_12_04_pesan_remedial_tugas.sql` setelah migrasi pesan remedial.
Sudah diterapkan pada database lokal. Tabel tambahan menyimpan bentuk tugas,
jawaban, berkas, waktu pengumpulan, nilai tugas, dan umpan balik. Pesan lama,
nilai komponen, nilai akhir, dan snapshot rapor tetap utuh.

Guru: Rekap Nilai > Beri Tugas Remedial, pilih Portofolio atau Essai, isi
instruksi, batas waktu opsional dan peserta. Siswa: Notifikasi atau menu Pesan
Remedial > tugas yang diterima. Portofolio memakai Buka kamera atau Pilih
file (JPG/PNG/WEBP/PDF/DOCX, maksimal 10 MB), sedangkan Essai memakai textarea
langsung di website. Pengumpulan satu kali, dan server menolak penerima lain,
pengiriman melewati tenggat, file palsu, serta pengiriman berulang.

Di komputer, Buka kamera memerlukan izin kamera dan HTTPS (localhost juga
didukung). Jika API kamera tidak tersedia, pemilih kamera/foto perangkat tetap
tersedia. Pilih file selalu dapat digunakan. Kamera dihentikan setelah foto
diambil, ditutup, atau halaman ditinggalkan. Uji kamera memakai kamera
simulasi Chrome, bukan perangkat kamera milik pengguna.

Guru memeriksa jawaban di bagian Tugas dan jawaban remedial, lalu memberi
nilai 0-100 dan umpan balik. Nilai tugas disimpan terpisah, tidak otomatis
mengganti nilai akhir. Perubahan nilai akhir tetap melalui Rekap Nilai agar
tidak menetapkan rumus remedial baru tanpa kesepakatan. Penilaian memakai
versi untuk mencegah dua tab menimpa perubahan satu sama lain.

Berkas memakai penyimpanan privat `storage/remedial` yang sudah dipakai tugas
remedial lama. Unduhan melalui `pesan_remedial_file.php` memeriksa akun guru
pemilik atau siswa penerima, serta menggunakan attachment dan nosniff.
Nama fungsi modul pesan kini memakai awalan `prm_` agar aman ketika dimuat
bersama modul penugasan remedial lama yang memakai `pr_`.

Uji: `node --test --test-concurrency=1 tests/pesan-remedial.test.cjs tests/pesan-remedial-http.test.cjs tests/pesan-remedial-camera.test.cjs`.
Uji HTTP juga mencakup jawaban esai, penilaian/umpan balik, versi basi,
portofolio dari dua kontrol unggahan, MIME palsu, akses unduhan dan data nilai
yang tidak berubah. Uji browser mencakup kamera simulasi serta ukuran layar
390/768/1440 piksel. File unggahan uji dan database terisolasi dibersihkan.
