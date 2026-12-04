# Perbaikan Kebell Download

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
