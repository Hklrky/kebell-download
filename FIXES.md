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

## v4.6 — Ikon raksasa di live site + redesain hijau gelap

### Gejala
Di king.bayarkuy.web.id (screenshot HP): ikon SVG raksasa ~150–200px
(cari, hati Favorit, jam Riwayat, panah logo), tombol jadi pill raksasa,
teks banner pengumuman terpotong, label "Cari APK" terlepas dari input.

### Akar masalah (terverifikasi di kode v4.5)
v4.5 mengganti emoji menjadi 31 simbol SVG inline. Semua `<svg class="icon">`
di `index.html` dan generator ikon JS (`js/app.js:70`, `js/admin.js:48`)
tidak punya atribut width/height — ukuran hanya dari CSS
`.icon{width:18px;height:18px}`. `.htaccess` memberi cache CSS/JS 7 hari,
dan upload sebelumnya terbukti bisa parsial (theme.js sempat 404 di live).
Bila browser/HP memegang CSS lama (era emoji, tanpa aturan `.icon`)
sementara HTML sudah v4.5, SVG tanpa atribut ukuran jatuh ke ukuran
bawaan 300x150 — persis yang terlihat di screenshot.

### Perbaikan
- Atribut `width`+`height` eksplisit di semua `<svg class="icon">`
  (63 di index.html + 1 icon-defs 0x0), generator `icon()`/`stars()` JS,
  dan 24 SVG installer.
- Penahan CSS `svg:not([width]):not(.chart-svg):not(.spark-svg)` 18px.
- Cache-busting `?v=4.6` di 5 referensi aset; aturan cache `.htaccess`
  tidak diubah.
- Banner: `line-height: 1.5`, tanpa tinggi tetap / pemotong.
- Bonus v4.6: tema gelap elegan/hijau sebagai utama (terang tetap ada),
  migrasi aksen indigo→hijau dibalik di app.js/admin.js, ubin kategori,
  breadcrumb modal detail, grid kartu 2 kolom di HP, installer gelap
  seirama (logika backend tidak berubah — diff hanya CSS + pill + ukuran SVG).

Upload v4.6: timpa semua file KECUALI `php/config.php`, `install.lock`,
`php/installed.lock`; lalu hard refresh sekali (Ctrl+Shift+R / di HP:
tutup tab lalu buka ulang) supaya CSS `?v=4.6` terambil.

### Bonus: pencarian server sempat HY093
`php/api.php` memakai `:q` tiga kali dalam satu statement pencarian
(nama/deskripsi/developer) padahal PDO native (`EMULATE_PREPARES=false`).
Kini `:q1`/`:q2`/`:q3` dengan tiga binding — query daftar dan query hitung
diperbaiki sekaligus.

## v4.7 — Admin tidak bisa baca lisensi + dashboard admin baru

### Gejala
Admin melaporkan "tidak bisa baca lisensi": panel Lisensi di dashboard menampilkan "Mode statis — Status lisensi tidak bisa dicek dari sini", padahal lisensi sudah diaktifkan dan situs berjalan.

### Akar masalah (terverifikasi di kode, 3 lapis)
1. **Sesi PHP tidak terbentuk, gagalnya diam-diam (utama).** Login admin JS memakai hash lokal (localStorage, SHA-256 `admin123`), lalu "menjembatani" ke sesi PHP lewat POST `php/admin-api.php?action=login` — tapi hasilnya diabaikan kecuali flag `state.serverAdmin`. Bila password admin di database (dibuat installer) berbeda dari password lokal, POST itu 401 dan `license_status` ikut 401 ("Belum login"). `renderLicenseStatus()` lama menelan SEMUA kegagalan — 401, 503, 500, JSON rusak — menjadi satu pesan generik "Mode statis", sehingga penyebab sebenarnya tidak pernah terlihat.
2. **Respons tidak lengkap.** `license_status` tidak mengembalikan `domain`/`product`, dan `kebell_license_check()` tidak mengembalikan domain sama sekali — admin hanya bisa menampilkan kunci + masa berlaku, bukan produk/domain yang diminta.
3. **Kemungkinan sisi bridge (tidak bisa diverifikasi dari VM — checklist, bukan tebakan).** Kunci KD terdaftar diverifikasi online ke `verify.php` (timeout 10 detik). Bila bridge tidak terjangkau / produk `kebell-download` belum dibuat / lisensi KD belum dibuat di admin bridge (pembuatan produk sempat error phpMyAdmin #1136), verifikasi gagal dengan alasan "Server lisensi tidak bisa dihubungi" / "tidak valid di server lisensi". Checklist untuk Andrea: pastikan produk + lisensi KD ada di bridge, coba `curl` ke `verify.php`, cek `license_key` di tabel `settings` king.bayarkuy.web.id, cek log error PHP.

### Perbaikan
- `js/admin.js` `renderLicenseStatus()` kini memeriksa `r.ok` dan menampilkan pesan error asli server + petunjuk per kasus (401: sesi habis / password server beda — login ulang pakai password database; 503: database belum dikonfigurasi; lain: cek error_log cPanel). Hanya fetch gagal total yang dilabeli "Mode statis".
- Login admin kini memberi peringatan jelas (toast) bila jembatan sesi PHP gagal, dengan alasan dari server.
- `kebell_license_check()` mengembalikan `domain` dan menyimpannya ke settings `license_domain`; `license_status` (admin-api + license.php `action=status`) mengembalikan `product` + `domain`; tombol "Periksa ulang" (`?force=1`) melewati cache 6 jam.
- Halaman Lisensi baru di admin (menu dropdown): status lengkap + form aktivasi kunci baru.
- Bonus audit v4.7: tagline admin tidak pernah tampil (JS menulis ke id `siteTagline` yang tidak ada) — kini ditulis ke `#heroText`; id JS↔HTML diaudit (admin.js 78/78 cocok, app.js hanya `licenseBanner`/`updateBadge` yang memang dibuat dinamis); endpoint `stats` tidak digate lisensi, jadi realtime tetap jalan walau lisensi tidak valid (hanya unduh/lihat yang digate).

### Dashboard admin baru
Sidebar/tab navigasi lama diganti satu menu dropdown di bawah header "Kebell Download — Admin" (Dashboard, APK, Kategori, Database, Lisensi, Pengaturan, Log Aktivitas); dropdown menutup saat klik di luar / Esc, menu aktif ditandai gradien + centang; layout satu kolom; kartu KPI + tabel tetap seirama tema gelap elegan v4.6.

Upload v4.7: timpa semua file KECUALI `php/config.php`, `install.lock`, `php/installed.lock`; lalu hard refresh sekali (Ctrl+Shift+R / di HP: tutup tab lalu buka ulang) supaya aset `?v=4.7` terambil.
