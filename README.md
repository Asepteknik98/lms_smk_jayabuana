


## Impor PDF kehadiran rapor

Pada Kehadiran & Catatan, pilih **Impor Excel / PDF**, lalu gunakan kartu
**Impor PDF presensi**. Excel tetap tersedia. PDF harus berupa laporan asli
berteks **Laporan Presensi Harian Setiap Kelas**, dengan identitas Tahun Ajaran,
Semester (1/2 atau Ganjil/Genap), Kelas, Periode Presensi (tanggal Indonesia
awal s/d akhir), dan kolom No, NIS, Nama, Hadir, Ijin, Sakit, Alpa, Cuti.

Pilih semua periode yang ingin dihitung dalam satu unggahan (1-12 PDF,
masing-masing maksimal 5 MB, total 20 MB). Sakit, Ijin/Izin, dan Alpa/Alfa
dijumlahkan dan **mengganti** total absensi rapor setelah konfirmasi pratinjau.
Mengunggah satu bulan saja mengganti total dengan bulan tersebut; sistem tidak
menyimpan riwayat kontribusi per bulan. Impor ulang tidak menambah total lama.
Hadir dan Cuti tidak dimasukkan ke Sakit/Izin/Alfa. Catatan wali kelas, nilai,
dan ekstrakurikuler tidak diubah oleh PDF. Siswa yang tidak ada dalam file tidak
diubah. Semua file dalam unggahan harus memuat daftar NIS yang sama.

NIS harus cocok persis (termasuk angka nol awal) dan unik pada draf rapor kelas
tujuan. Periode tumpang tindih, beda kelas/tahun/semester, baris tidak terbaca,
dan NIS tidak cocok ditolak seluruhnya. Akses mengikuti penugasan UTS/UAS,
penguncian admin, CSRF, token pratinjau 30 menit, dan versi rapor yang sudah ada.
PDF scan/foto atau PDF terenkripsi tidak didukung; gunakan PDF teks atau Excel.

Server memerlukan CLI **pdftotext** dan PHP `proc_open`. Lingkungan lokal Windows
menggunakan Xpdf bawaan Git di `C:/Program Files/Git/mingw64/bin/pdftotext.exe`
dengan mode tabel. Linux mencari `/usr/bin/pdftotext` atau
`/usr/local/bin/pdftotext` dengan mode layout. Untuk lokasi lain, isi variabel
lingkungan `RAPOR_PDFTOTEXT` dengan path absolut executable. Jika menggunakan
Xpdf di lokasi lain, set `RAPOR_PDFTOTEXT_MODE=table`; untuk Poppler biarkan
variabel mode kosong. File diproses lokal di direktori sementara, bukan disimpan
sebagai file publik. Tidak memerlukan migrasi database.

Uji: `node --test tests/rapor-attendance-pdf.test.cjs tests/rapor-attendance-import.test.cjs tests/rapor-assignment.test.cjs`.
