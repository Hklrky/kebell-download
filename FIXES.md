# Perbaikan Kebell Download

## v4.4

### Redesign total tampilan installer

Tampilan installer lama (tema gelap dengan aksen hijau terang) diganti
total menjadi tema terang bersih: latar slate sangat muda, kartu putih
rounded besar dengan bayangan lembut, aksen gradasi indigo–violet untuk
tombol utama dan progress, teks slate gelap, status sukses/error/
peringatan memakai hijau/merah/amber lembut. Header kini memakai logo
mark kotak rounded + nama produk + versi, langkah wizard menjadi
stepper modern (titik bernomor + garis penghubung + label, langkah
selesai bercentang), tabel syarat memakai badge status pill (OK/Gagal)
di dalam wadah scroll horizontal, pilihan radio/checkbox menjadi kartu
pilihan, dan semua tombol full-width di layar HP tanpa overflow
(360px). Halaman terkunci dan halaman selesai didesain ulang seirama;
tombol Buka Website / Buka Admin tetap ada.

Hanya HTML/CSS/teks tampilan di `install/index.php` yang berubah.
Logika backend tidak berubah sama sekali: langkah wizard, nama field,
id/handler JavaScript, endpoint AJAX tes DB, import SQL, pembuatan
admin `password_hash`, penulisan `php/config.php`, `install.lock` +
`php/installed.lock`, OPcache invalidate, halaman terkunci, dan
verifikasi lisensi KD berperilaku persis seperti v4.3. Bahasa desain
yang sama dipakai installer the-lisensi v1.2.5.

Upload v4.4: timpa `install/index.php` saja untuk tampilan baru —
JANGAN menimpa `php/config.php` hasil installer, `install.lock`, atau
`php/installed.lock`.

## v4.3

### 1. Lisensi ber-ID KD, bukan KB1

Akar masalah ada dua lapis. Generator the-lisensi sudah menerbitkan
kunci `KD-XXXX-XXXX-XXXX-XXXX` untuk slug `kebell-download`, tetapi
Kebell hanya menerima kunci lokal `KB1.<data>.<tanda>` dan trial
`TRIAL-...`, sehingga kunci KD terdaftar bisa ditolak installer/admin.
Token server the-lisensi juga berbentuk `<payload>.<tanda>`, sedangkan
Kebell hanya mengenal `KB2.<data>.<tanda>`.

Perbaikan: kunci terdaftar KD diterima dan diverifikasi online ke
`/verify.php`; kunci bertanda tangan baru memakai `KD.…`; trial baru
`KD-TRIAL-…`; token baru `KD2.…`; token mentah server dikenali lalu
disimpan ulang sebagai KD2. Format lama KB1/KB2/TRIAL tetap diterima
untuk kompatibilitas, tetapi tampilan/masking menyebut KD.

### 2. Habis install kembali disuruh install

Akar masalah paling mungkin adalah cache status: `.htaccess` lama
memberi cache 1 jam untuk `application/json`, dan `js/app.js`
mengambil `php/api.php?action=status` tanpa `no-store`. Status
`installed:false` dari sebelum instalasi bisa dipakai lagi sesudah
wizard selesai, lalu browser diarahkan kembali ke `install/`.
Penyebab pendukung: deploy/update bisa menimpa `php/config.php`
hasil installer dengan template `'installed' => false`, dan penulisan
`install.lock` dulu tidak diverifikasi.

Perbaikan: API dinamis selalu `no-store`, fetch status memakai
`cache: 'no-store'`, penanda instalasi ganda (`install.lock` +
`php/installed.lock`), OPcache config di-invalidate, installer
memverifikasi config + penanda sebelum menyatakan selesai, dan
`.cpanel.yml` mempertahankan config/penanda hasil installer.

### 3. Tampilan offside/overflow

Lebar minimum tetap pada grid, kartu, statistik, footer, search,
modal, toast, canvas admin, dan tabel bisa melebihi layar HP atau
memotong teks panjang. CSS kini memakai kolom fleksibel
`minmax(min(…,100%),1fr)`, `min-width:0`, pembungkusan teks,
modal terbatas viewport, dan scroll horizontal hanya di dalam
wadah tabel.

### 4. Mode malam

Toggle lama hanya `body.dark`, default selalu terang, dan tidak
mengikuti sistem. v4.3 memakai `data-theme` pada `<html>`, skrip
`js/theme.js` sebelum CSS untuk mencegah kedip, localStorage untuk
pilihan pengguna, `prefers-color-scheme` sebagai default, serta
toggle di header situs dan panel admin.
