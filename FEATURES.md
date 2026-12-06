# Fitur Kebell Download

**Total: 224 fitur** — semuanya sudah diimplementasikan di kode
(`index.html`, `css/style.css`, `js/app.js`, `js/admin.js`,
`js/security.js`, `php/`, `database/`, `install/`), bukan janji. Nomor di bawah
berurutan 1–224.

## A. Publik — Pencarian dan Penemuan (1–25)

1. Pencarian live — hasil berubah sambil mengetik, tanpa tombol cari.
2. Filter kategori lewat chip (Semua, Game, Tools, Sosial, Musik, Foto, Edukasi, Video, Produktivitas).
3. Filter rating minimal (Semua, 4★ ke atas, 4.5★ ke atas, 4.8★ ke atas).
4. Filter ukuran maksimal (≤ 50 MB, ≤ 100 MB, ≤ 200 MB).
5. Sortir Terpopuler berdasarkan jumlah unduhan.
6. Sortir Paling Banyak Dikunjungi berdasarkan jumlah dilihat.
7. Sortir Terbaru berdasarkan tanggal update.
8. Sortir Rating Tertinggi.
9. Sortir Nama A–Z.
10. Sortir Ukuran Terkecil.
11. Tampilan grid kartu APK.
12. Tampilan list (satu kolom, kartu memanjang).
13. Pagination lewat tombol Muat Lebih Banyak (12 APK per halaman).
14. Section Trending Hari Ini (APK Hot dan Unggulan).
15. Section Terpopuler (4 APK unduhan terbanyak).
16. Section Terbaru (4 APK update terbaru).
17. Section Paling Banyak Dikunjungi (4 APK dilihat terbanyak).
18. Badge Baru pada APK yang ditandai baru.
19. Badge Hot pada APK yang ditandai hot.
20. Badge Unggulan pada APK yang ditandai featured.
21. Rating bintang (★/☆) untuk setiap APK.
22. Jumlah ulasan di samping rating.
23. Statistik total APK di hero.
24. Statistik total unduhan di hero.
25. Statistik total dilihat dan total kategori di hero.

## B. Publik — Detail dan Unduh (26–50)

26. Modal detail APK (klik Detail / kartu).
27. Tombol Unduh utama yang membuka link unduh yang diatur admin.
28. Tombol Mirror sebagai link unduh cadangan.
29. Penghitung unduhan: setiap klik unduh menambah 1 dan tersimpan.
30. Penghitung kunjungan: setiap buka detail menambah 1 dan tersimpan.
31. Progress unduhan simulasi (bar 0–100%) sebelum link terbuka.
32. Link unduh dibuka di tab baru dengan `noopener`.
33. Tombol Salin Link (clipboard, dengan fallback manual).
34. Tombol Bagikan memakai Web Share, fallback ke Salin Link.
35. Kode QR link unduh di modal detail (pindai dari HP lain).
36. Favorit dengan tombol bintang di kartu dan di detail.
37. Daftar favorit pengunjung (tersimpan di browser).
38. Riwayat Unduhan Saya (nama, jenis link, waktu).
39. Ekspor riwayat unduhan ke file JSON.
40. Hapus riwayat unduhan.
41. Perbandingan APK — pilih sampai 3 APK dari kartu.
42. Tabel perbandingan (nama, versi, ukuran, rating, unduhan, dilihat, update).
43. Breadcrumb Beranda › nama APK di halaman detail.
44. Tag APK ditampilkan di modal detail.
45. Info versi, ukuran, Android minimal, dan tanggal update.
46. Nama developer setiap APK.
47. Deskripsi lengkap setiap APK.
48. Tutup modal dengan tombol ✕ dan tombol Escape.
49. Klik area gelap di luar modal menutup modal.
50. Toast notifikasi untuk setiap aksi (favorit, salin, unduh, dan lain-lain).

## C. Publik — Personalisasi dan Tampilan (51–70)

51. Mode gelap (tema gelap penuh).
52. Mode terang (tema terang penuh).
53. Pilihan tema tersimpan di browser dan dipakai lagi saat kembali.
54. Warna tema (aksen) bisa diubah admin dan langsung diterapkan.
55. Nama web dan tagline bisa diubah admin dan langsung tampil.
56. Banner pengumuman di atas halaman (diatur admin).
57. Mode Hemat Data: mematikan gradien dan gambar berat.
58. Cetak halaman (tombol Cetak + CSS khusus cetak).
59. Tampilan responsif untuk HP, tablet, dan desktop.
60. Skip link "Lewati ke daftar APK" untuk keyboard.
61. Atribut aksesibilitas (aria-label, role, aria-pressed, aria-live).
62. Garis fokus keyboard yang jelas di semua tombol dan input.
63. Hero gradien gelap dengan aksen hijau/neon.
64. Ikon emoji + gradien warna berbeda untuk setiap APK.
65. Footer lengkap (tentang, kategori, bantuan, keamanan).
66. Breadcrumb kembali ke beranda dengan gulir halus.
67. Jumlah favorit saya tampil di statistik hero.
68. Filter Hanya Favorit (tombol ★ Favorit di header).
69. Kartu APK dengan bayangan dan sudut membulat.
70. Deskripsi kartu dipotong rapi maksimal 3 baris.

## D. Publik — Kinerja, SEO, dan Data (71–85)

71. Meta SEO: description dan keywords Bahasa Indonesia.
72. Open Graph (judul dan deskripsi saat dibagikan).
73. Meta theme-color untuk bilah browser HP.
74. Favicon emoji 📦 (tanpa file gambar tambahan).
75. Sitemap XML (`sitemap.xml`).
76. Meta robots `index, follow`.
77. Fallback berlapis: API server → `data/apps.json` → localStorage.
78. Data awal (seed) dari `data/apps.json` saat pertama dibuka.
79. Semua data publik tersimpan di localStorage (`kebell_download_v1`).
80. Penanda sumber data (server / JSON) di dalam kode.
81. Tidak ada skrip eksternal, kecuali gambar kode QR.
82. Pesan `<noscript>` bila JavaScript dimatikan.
83. Timeout 2,5 detik saat mencoba API server sebelum fallback.
84. Format angka ringkas (1,2 rb / 3,4 jt) untuk unduhan dan dilihat.
85. Format tanggal Indonesia (misal 28 Nov 2026).

## E. Admin — Akses dan Keamanan (86–100)

86. Panel admin tersembunyi — tidak ada link admin di halaman publik.
87. Buka admin dengan Ctrl+Shift+A.
88. Buka admin lewat URL `#kebell-admin`.
89. Buka admin dengan klik logo 5 kali berturut-turut.
90. Login admin (username + password).
91. Password admin baru disimpan sebagai password_hash() PHP; akun lama dari seed (hash SHA-256) tetap bisa login dan otomatis dimigrasikan ke password_hash() saat login pertama yang berhasil.
92. Lockout: 5x login gagal mengunci akun selama 5 menit.
93. Sesi admin berakhir otomatis setelah 30 menit.
94. Token sesi acak 32 byte setiap login berhasil.
95. Tombol Keluar (logout) yang menghapus token sesi.
96. Menutup panel membersihkan `#kebell-admin` dari URL.
97. Pesan lockout menampilkan sisa detik terkunci.
98. Ganti password admin dari panel Pengaturan.
99. Validasi password baru (minimal 6 karakter + konfirmasi harus cocok).
100. Login gagal dan berhasil dicatat di Log Aktivitas.

## F. Admin — Manajemen APK dan Kategori (101–125)

101. Dashboard statistik (total APK, unduhan, dilihat, kategori, aktif).
102. Grafik canvas Top 6 APK berdasarkan unduhan.
103. Daftar Top 5 APK di dashboard.
104. Tambah APK baru lewat form.
105. Edit APK yang sudah ada.
106. Hapus APK (selalu minta konfirmasi dulu).
107. Duplikat APK (salinan dengan unduhan/dilihat direset 0).
108. Moderasi: aktifkan / nonaktifkan APK (yang nonaktif hilang dari publik).
109. Tambah kategori baru lewat form.
110. Hapus kategori (APK di dalamnya tidak ikut terhapus).
111. Atur link download per APK (di form APK).
112. Atur link mirror per APK (di form APK).
113. Atur versi, ukuran, rating, ikon, deskripsi, dan tag per APK.
114. Centang Unggulan / Baru / Hot / Aktif per APK.
115. Pencarian APK di dalam panel admin.
116. Sortir APK di admin (unduhan, nama, terbaru, rating).
117. Hapus massal (bulk delete) APK terpilih.
118. Checkbox pilih banyak APK di tabel admin.
119. Penghitung "N dipilih" untuk hapus massal.
120. Validasi form admin (nama wajib, versi, ukuran, rating, link).
121. Slug APK dibuat otomatis dari nama.
122. Tanggal update APK diisi otomatis saat disimpan.
123. Perubahan admin langsung terlihat di halaman publik.
124. Ubah nama web, tagline, dan warna tema dari Pengaturan.
125. Ubah banner pengumuman dari Pengaturan.

## G. Admin — Data, Statistik, dan Log (126–140)

126. Statistik per APK di tabel admin (unduhan dan dilihat tiap APK).
127. Log Aktivitas Admin (login, tambah, edit, hapus, import, export).
128. Log dibatasi 200 entri terbaru.
129. Import data dari file JSON.
130. Export data ke file JSON.
131. Export SQL (INSERT untuk categories, apps, dan app_links).
132. Pratinjau SQL sebelum mengunduh file SQL.
133. Backup data + log ke file JSON.
134. Restore data dari file backup.
135. Reset data ke 12 APK contoh (dengan konfirmasi).
136. Menu Database di sidebar admin.
137. Info database di menu Database (jumlah APK/kategori, kunci localStorage).
138. Klik unduh dan kunjungan dicatat ke server bila MySQL tersedia.
139. Endpoint favorit server (`php/api.php?action=favorite`).
140. Penghitung unduhan server (kolom `downloads` bertambah di MySQL).

## H. Keamanan di Script (141–150)

141. `escapeHTML()` untuk semua teks yang dirender ke halaman.
142. Render aman: tidak ada `innerHTML` dengan data mentah tanpa escape.
143. Tanpa `eval()` di semua file JavaScript.
144. Validasi URL: blokir `javascript:`, `data:`, `vbscript:`, `file:`.
145. Validasi input (panjang maksimum, tipe angka, pola slug, pola versi).
146. CSP meta di `index.html` dan header CSP di `.htaccess`.
147. Anti-clickjacking: `X-Frame-Options: SAMEORIGIN` + `frame-ancestors 'self'`.
148. Rate limit unduh: maksimal 10 klik unduh per menit per browser.
149. Sanitasi nama file saat ekspor (karakter berbahaya diganti `_`).
150. Konfirmasi sebelum hapus APK, hapus kategori, hapus massal, dan reset.

## I. Database dan cPanel (151–162)

151. Skema MySQL/MariaDB (`database/schema.sql`, 12 tabel, InnoDB, utf8mb4).
152. Skema SQLite setara (`database/schema.sqlite.sql`).
153. Data awal SQL (`database/seed.sql`: 12 APK, 8 kategori, 24 link).
154. Foreign key dan index (category_id, downloads, views, created_at, slug unik).
155. Admin default di seed hanya sebagai hash SHA-256 lama dari `admin123` (otomatis dimigrasikan ke password_hash() saat login pertama); admin dari installer langsung memakai password_hash().
156. `database/README-database.md` (cara import MySQL/SQLite + contoh PHP/Node).
157. Endpoint PHP publik: list, detail, categories, settings (`php/api.php`).
158. Endpoint PHP increment download/view (`php/api.php?action=download|view`).
159. Endpoint admin PHP: login, stats, logs, simpan/hapus APK, ganti password (`php/admin-api.php`).
160. Semua query PHP memakai PDO prepared statement (anti SQL injection).
161. `.htaccess` cPanel: blokir folder sensitif, gzip, cache, blokir hotlink, proteksi direktori, Force HTTPS (dikomentari).
162. Deploy cPanel lengkap: `CPANEL.md` langkah demi langkah + `.cpanel.yml` opsional + fallback statis bila MySQL belum tersedia (tidak butuh Node.js).

## J. Installer Pertama Kali — cPanel Murni (163–172)

163. Wizard instalasi 7 langkah berbahasa Indonesia (`install/index.php`): Syarat → Database → Import → Admin → Lisensi (opsional) → Pengaturan → Selesai, tampilan gelap + aksen hijau senada situs.
164. Cek persyaratan otomatis di langkah 1: PHP >= 8.0, ekstensi PDO MySQL, mysqli, mbstring, JSON, folder php/ dan install/ bisa ditulis, file schema.sql dan seed.sql ditemukan.
165. Tes koneksi database lewat AJAX (`install/test-db.php`): cek server dulu lalu database, pesan error jelas per kasus (database belum dibuat, user/password salah, host tidak terjangkau).
166. Import otomatis `database/schema.sql` + `database/seed.sql` dari server (12 tabel termasuk `licenses` dan `license_verifications`, 12 APK, 8 kategori, 24 link) dengan laporan per tabel: jumlah tabel dibuat dan baris disisipkan.
167. Upload file .sql sendiri di installer: validasi ekstensi .sql, ukuran maks 10 MB, hanya pernyataan CREATE / INSERT / ALTER / SET / USE yang diizinkan; DROP DATABASE, GRANT, DELETE, dan TRUNCATE ditolak sebelum dieksekusi; file upload dihapus setelah import.
168. Buat akun admin pertama di wizard (langkah 4): username, password minimal 8 karakter (huruf + angka) + konfirmasi, email admin, nama situs; password disimpan dengan password_hash() PHP, bukan plaintext.
169. Pengaturan situs di wizard (langkah 6): nama web, tagline, URL situs, email kontak, dan pilihan izinkan pendaftaran — tersimpan ke tabel settings.
170. Installer terkunci setelah selesai: `install.lock` dibuat, `php/config.php` ditulis otomatis dari template (kredensial dari environment, tanpa hardcode), folder `install/` dikunci `.htaccess` (Require all denied), dan ada tombol "Kunci Installer" di halaman selesai.
171. Keamanan installer: CSRF token per langkah (diganti tiap langkah), sanitasi semua input, rate limit tes koneksi (maks 10 percobaan per 10 menit), password/kredensial tidak pernah ditulis ke log atau ditampilkan di halaman hasil, dan installer diblokir total bila sudah terinstal.
172. Redirect otomatis ke installer: `php/api.php?action=status` melaporkan `installed: false` bila database belum terhubung, dan `js/app.js` mengarahkan pengunjung ke `install/`; bila hosting statis tanpa PHP, situs tetap jalan dengan fallback `data/apps.json` + localStorage.

## K. Lisensi, Backup, dan Statistik Baru (173–190)

173. Tabel `licenses` di `database/schema.sql` dan `database/schema.sqlite.sql` (license_key unik, product_slug, domain, expires_at, status, last_verified_at) + seed lisensi trial 14 hari.
174. Klien lisensi `php/license.php`: verifikasi kunci resmi format `KD.<data>.<tanda>` (KB1 lama tetap diterima) — HMAC-SHA256 (secret) atau Ed25519/RSA (`openssl_verify`) dengan public key dari config/settings — lalu cek domain `$_SERVER['HTTP_HOST']` dan masa berlaku.
175. Cache hasil verifikasi lisensi 6 jam (settings `license_cache_until` / `license_cache_status` + `licenses.last_verified_at`), supaya tidak verifikasi tiap request.
176. Halaman aktivasi lisensi (`php/license.php`): form masukkan kunci + tombol aktivasi online ke URL generator dari settings (`license_generator_url`), fallback verifikasi offline dengan public key bila generator tidak bisa dihubungi.
177. Panel admin diblokir bila lisensi tidak valid (HTTP 403 dari `php/admin-api.php`, kecuali aksi `license_status` dan `activate_license` supaya admin bisa memperbaiki lisensinya); situs publik tetap tampil dengan banner "Lisensi tidak valid".
178. Installer langkah 5 "Lisensi" (opsional): boleh dilewati dengan lisensi trial 14 hari — kunci trial dibuat lokal di server dan hanya dicek masa berlakunya; kunci resmi ditempel di langkah yang sama.
179. Backup database `php/backup.php`: ekspor semua tabel ke SQL lewat PDO (CREATE TABLE + INSERT, tanpa butuh akses shell/mysqldump) + `data/apps.json` ke dalam satu file ZIP; `php/config.php` tidak ikut backup.
180. Unduh backup server lewat panel admin (tombol "Backup Server (ZIP)") — butuh sesi admin PHP + token CSRF (`php/admin-api.php?action=csrf_token`).
181. Retensi backup otomatis: file lebih tua dari 7 hari dihapus, maksimal 5 file terbaru disimpan di `storage/backups/` (folder diproteksi `.htaccess` deny).
182. Notifikasi update versi APK (`js/app.js`): versi di data dibandingkan dengan versi terakhir yang dilihat (localStorage) — ada update: toast + badge "N update" di samping tombol Riwayat; kunjungan pertama hanya merekam versi tanpa notifikasi.
183. Ekspor riwayat unduhan ke CSV (selain JSON yang sudah ada): kolom nama, jenis_link, waktu, dikutip ganda (RFC 4180), file `riwayat-unduhan-kebell.csv`.
184. Statistik pengunjung harian di admin (`js/admin.js`): grafik canvas 7 hari terakhir (unduhan hijau, dilihat biru) + daftar per hari, sumber `php/admin-api.php?action=daily_stats` (tabel `views` + `downloads`); fallback mode statis dari riwayat browser.
185. Endpoint statistik harian `php/admin-api.php?action=daily_stats`: jumlah unduhan dan dilihat per hari selama 7 hari terakhir.
186. Perbaikan bug HY093 di semua tempat: `ON DUPLICATE KEY UPDATE` memakai pola `VALUES()` (`value = VALUES(`value`)`, `url = VALUES(url)`) sehingga placeholder bernama hanya muncul sekali — PDO native tidak lagi menolak (lihat `SECURITY.md`).
187. Langkah 4 installer idempotent dan email opsional: admin yang sama di-retry di-UPDATE (bukan duplikat), dan bila simpan `admin_email` gagal, admin tetap tersimpan lalu lanjut dengan peringatan — langkah 4 tidak lagi gagal total.
188. Pesan error HY093 khusus (`kb_pdo_error_message()` di installer, `kebell_admin_pdo_message()` di admin-api): menjelaskan penyebab (placeholder dipakai dua kali + PDO native) dan perbaikannya.
189. `UNIQUE KEY uk_app_links_app_kind (app_id, kind)` di skema MySQL dan SQLite: upsert link unduh utama di `php/admin-api.php` benar-benar memperbarui baris lama, bukan menyisipkan duplikat.
190. Status lisensi tampil di dashboard admin (`js/admin.js` → `php/admin-api.php?action=license_status`) dengan tautan ke halaman aktivasi; aktivasi lisensi dari panel admin lewat `activate_license`.

## L. Pengerasan Anti-Crack Lisensi (191–201)

191. Token kapabilitas berumur pendek (format `KD2.<data>.<tanda>`, KB2 lama tetap diterima, 6 jam, terikat domain + product_slug + scope) dari server lisensi (`php/license.php`): fitur penting tidak lagi cukup dengan cek kunci sekali — mutasi admin, export server, dan unduhan butuh token yang masih berlaku.
192. Link unduh ditokenisasi: URL asli tidak pernah dikirim ke browser — `php/api.php` hanya mengirim gateway `php/download.php?app=…&link=…&exp=…&sig=…` (HMAC per-link + masa berlaku 15 menit, terikat token lisensi); gateway memeriksa token lalu 302 ke URL asli dan mencatat unduhan. Tanpa token valid, link tidak bisa dipakai.
193. Endpoint export server `php/admin-api.php?action=export_data` (apps + categories + app_links + settings dari MySQL) — butuh sesi admin + token kapabilitas scope `export`; tombol "Export Server (JSON)" di panel admin → Database.
194. Cek lisensi tersebar di banyak jalur, bukan satu titik: `php/api.php` (unduh butuh token, lihat/favorit butuh lisensi valid, detail hanya memberi link bertoken), `php/admin-api.php` (semua aksi butuh lisensi valid + mutasi/export butuh token), `install/index.php` langkah 1 (cek integritas file inti), dan halaman admin (status lisensi + token + integritas di dashboard).
195. Cek integritas file inti: `php/integrity.json` berisi hash SHA-256 file inti (`php/license.php`, `php/admin-api.php`, `php/api.php`, `php/db.php`, `php/backup.php`, `php/download.php`, `install/index.php`) — dicek di admin-api, gateway unduh, dan installer; bila hash tidak cocok / tanda tangan manifest tidak cocok, admin dan unduhan diblokir. Manifest idealnya ditandatangani server lisensi (diambil saat aktivasi online).
196. Deteksi encoding: `php/license.php` mendeteksi apakah file ter-encode ionCube / SourceGuardian; config `license_require_encoded` bisa memaksa file wajib ter-encode (bila masih source polos, admin diblokir).
197. Panduan encoding di `SECURITY.md`: cara meng-encode file inti dengan ionCube Encoder / SourceGuardian sebelum distribusi (termasuk urutan: encode dulu, baru buat manifest integritas; loader wajib aktif di server).
198. Binding kunci diperketat: HMAC-SHA256 + Ed25519, terikat domain + product_slug + versi produk (`ver` di payload, harus sama dengan versi yang berjalan) + tanggal kedaluwarsa.
199. Pencatatan verifikasi + deteksi anomali: setiap verifikasi dicatat di tabel `license_verifications` (hash SHA-256 kunci — bukan kunci mentah — domain, IP, waktu); 1 kunci dipakai di lebih dari 3 domain berbeda dalam 24 jam → lisensi ditangguhkan otomatis (`suspended`) dan admin diblokir.
200. Klien mengirim domain + versi produk saat verifikasi/aktivasi online ke server lisensi (payload `domain`, `product`, `version`, `action`).
201. Hanya public key di repo: `php/config.example.php` hanya berisi placeholder public key / URL generator (kosong secara default); tidak ada private key atau secret apa pun di repo — secret hanya ada di server generator lisensi.

## M. Server Lisensi Bridge + Installer Baru (202–207)

202. URL server lisensi default: **https://bridge.bayarkuy.web.id** — kunci baru `license_server_url` di `php/config.example.php` (env `KEBELL_LICENSE_SERVER_URL`, settings `license_server_url`); bila kosong/tidak valid, kembali ke default bridge.
203. Semua panggilan lisensi memakai server itu lewat helper `kebell_license_server_url()` + `kebell_license_endpoint()` di `php/license.php`: token ke `/issue-token.php`, aktivasi ke `/activate.php` (payload `license_key`, `product_slug`, `domain` sesuai API the-lisensi) — bukan hardcode domain lain.
204. Aktivasi online diperbaiki: `activate.php` membalas `{ok:true, code:'activated'|'already_covered'|'already_active'}` tanpa `license_key` — balasan `ok:true` kini diterima sebagai sukses (sebelumnya ditolak sebagai "generator tidak membalas kunci yang valid").
205. Installer langkah 5 menyimpan `license_server_url` (default `https://bridge.bayarkuy.web.id`, field lama `license_generator_url` tetap dibaca sebagai fallback) ke settings; `license_generator_url` lama disimpan sebagai endpoint `/issue-token.php` untuk kompatibilitas.
206. Installer baru: tampilan modern (gradient gelap + aksen neon hijau, kartu glass, progress bar langkah, ikon ✓ di langkah selesai, tombol besar, responsif di HP) dan teks dipersingkat drastis (judul langkah maks 3 kata, deskripsi maks 1 kalimat pendek) — fungsi 7 langkah, tes koneksi, import/upload SQL, buat admin, lisensi opsional, kunci installer, CSRF, dan validasi tidak berubah.
207. Pesan error URL situs di installer dipersingkat jadi satu kalimat ("URL situs tidak valid.") tanpa contoh domain placeholder.

## N. Perbaikan v4.3 — ID KD, Installer, Tampilan, Mode Malam (208–213)

208. Semua lisensi baru ber-ID **KD**: kunci terdaftar generator `KD-XXXX-XXXX-XXXX-XXXX` diterima installer/admin dan diverifikasi online ke `/verify.php`; kunci bertanda tangan baru `KD.<data>.<tanda>`; trial baru `KD-TRIAL-…`; masking/pesan error menampilkan KD. Kunci lama `KB1.…` dan `TRIAL-…` tetap diterima agar lisensi terpasang tidak mati.
209. Token kapabilitas baru `KD2.<data>.<tanda>`; token mentah the-lisensi (`<payload>.<tanda>`, product_slug/domain/resource/exp) dikenali dan disimpan ulang sebagai KD2 lokal setelah diterima dari server, token lama `KB2.…` tetap diterima.
210. Habis install langsung buka web: respons API/status memakai `Cache-Control: no-store` + fetch status `cache: 'no-store'` (akar masalah: status `installed:false` lama ter-cache 1 jam), penanda ganda `install.lock` + `php/installed.lock`, OPcache config di-invalidate, dan `.cpanel.yml` tidak lagi menimpa config hasil installer/penanda saat deploy.
211. Installer langkah terakhir memverifikasi `php/config.php` berisi `'installed' => true` dan minimal satu penanda instalasi benar-benar tertulis sebelum menampilkan halaman selesai; membuka `/install/` setelah terinstal menampilkan halaman terkunci dengan tombol Buka Website/Admin.
212. Perbaikan tampilan offside/overflow: grid/kartu/statistik/footer memakai `minmax(min(…,100%),1fr)`, `min-width:0` + `overflow-wrap:anywhere` untuk teks panjang, header/search/actions membungkus rapi di HP, modal dibatasi viewport dan bisa di-scroll, tabel admin/perbandingan di-scroll horizontal di dalam wadahnya, canvas/QR/toast tidak melebihi layar.
213. Mode malam/terang penuh lewat `data-theme` pada `<html>` (`js/theme.js` dimuat sebelum CSS agar tanpa kedip): toggle ikon SVG bulan/matahari + label Indonesia di header situs dan panel admin, pilihan tersimpan di localStorage, default mengikuti `prefers-color-scheme` dan berubah mengikuti sistem bila pengguna belum memilih.

## O. Tampilan Modern v4.4 — Indigo-Violet + Slate (214–224)

214. Palet visual baru tanpa aksen mencolok: indigo-violet (`#6366f1`/`#8b5cf6`) + slate di seluruh situs dan panel admin — mode terang putih/slate bersih, mode malam slate gelap elegan; mode malam/terang (`data-theme`, localStorage, `prefers-color-scheme`, toggle header + admin, tanpa kedip) tetap bekerja persis seperti sebelumnya.
215. Hero dan header modern: judul dengan teks gradien indigo-violet, kartu statistik kaca (translusen + blur), header sticky kaca, kotak pencarian membulat dengan cincin fokus lembut, logo gradien indigo-violet.
216. Kartu APK diperhalus: sudut membulat besar (20px), bayangan lembut berlapis, efek angkat saat hover, tombol Unduh gradien indigo-violet, badge lembut per tema, chip kategori aktif indigo penuh.
217. Skeleton loading berdenyut halus di semua grid (Trending, Terpopuler, Terbaru, Paling Banyak Dikunjungi, Semua APK) selama data dimuat, plus teks "Memuat daftar APK…" — diganti data asli begitu selesai, mati di mode hemat data dan `prefers-reduced-motion`.
218. Empty state rapi berikon untuk pencarian/filter kosong, kategori kosong, bagian kosong, favorit kosong, dan riwayat kosong; empty state daftar APK dilengkapi tombol "Reset Pencarian & Filter" yang membersihkan kata kunci, kategori, rating, ukuran, dan filter favorit sekaligus.
219. Modal, toast, banner lisensi, dan badge update versi memakai gaya kelas CSS per tema (bukan inline style): modal beranimasi masuk + latar blur, latar belakang terkunci saat modal/panel admin terbuka, toast beraksen indigo dan aman dari area bawah HP (safe-area), kode QR berlatar putih agar tetap terpindai di mode malam.
220. Panel admin modern: navigasi samping sticky dengan item aktif gradien indigo-violet, kartu/form/tabel slate bersih, tabel tetap di-scroll horizontal hanya di dalam wadahnya, grafik canvas dibatasi lebar maksimum (tidak melar di layar lebar) dengan batang indigo/violet dan judul legenda yang tidak terpotong, daftar kategori/log/top APK berbaris rapi.
221. Aksesibilitas dan sentuhan: `focus-visible` jelas, target sentuh minimal ±42px, utilitas `sr-only` yang benar, transisi hover/fokus halus, scrollbar ramping mengikuti tema, dan `prefers-reduced-motion` mematikan animasi.
222. Migrasi aksen tersimpan: warna aksen hijau lama dari pengaturan admin/localStorage otomatis dipetakan ke indigo-violet saat situs dimuat dan saat form Pengaturan dibuka, supaya tampilan tidak kembali ke palet lama; warna pilihan admin selain palet lama tetap dihormati.
223. Audit responsif HP 360px lanjutan: toolbar filter berkelompok (label + select tidak terpisah saat membungkus), cari/urut admin dan kelompok tombol admin membungkus rapi, checkbox form sebaris membungkus, input 16px di HP (tanpa zoom otomatis), pengumuman kosong tidak menyisakan bar kosong, dan tidak ada elemen keluar layar (grid `minmax(min(…,100%),1fr)`, `min-width:0`, `overflow-wrap:anywhere`).
224. Status aktif visual + `aria-pressed` pada toggle Grid/List dan tombol Favorit di header, mengikuti pilihan tampilan/filter yang sedang aktif.

## P. Rombak Total Tampilan Premium v4.5 (225–236)

225. Sistem desain satu token: CSS variables warna terang/malam, spasi 4/8px, radius bertingkat, bayangan berlapis, skala tipografi system stack dengan judul letter-spacing rapat; mode terang putih/slate bersih, mode malam slate pekat elegan, aksen gradasi indigo-violet hanya di aksen kecil, tanpa neon.
226. Semua emoji ikon diganti pustaka 31 simbol SVG inline `currentColor` (logo gradasi berglyph unduh, cari, hati, api, trofi, mata, perisai, bintang, dll) termasuk favicon; ikon APK berupa gambar memakai `<img loading="lazy">`, data ikon emoji lama tampil sebagai monogram huruf di tile gradien.
227. Header sticky kaca blur+saturasi, pencarian menonjol radius besar berikon dengan focus ring; di HP logo baris penuh, aksi scroll horizontal, pencarian turun baris penuh tanpa offside.
228. Hero premium: mesh gradient lembut + pola titik memudar, pill eyebrow, judul besar, CTA gradasi + sekunder kaca, baris kepercayaan bercentang, statistik kartu kaca berikon dengan angka besar tabular.
229. Judul seksi bertile ikon berwarna lembut + garis aksen memudar; chip kategori pill ikon+label+jumlah APK nyata, aktif gradasi penuh, scroll horizontal edge-to-edge di HP; toolbar kartu rapi dengan toggle Grid/List model segmented control.
230. Kartu APK premium: ikon 72px rounded berbayang, badge pill berikon, rating 5 bintang SVG + angka + jumlah ulasan, meta berikon (developer/versi/ukuran), statistik unduhan/dilihat, tombol Unduh gradasi dominan, hover terangkat dengan garis aksen gradasi, animasi masuk bertahap, skeleton shimmer se-bentuk kartu, empty state berikon SVG + tombol reset.
231. Modal detail APK: header band gradasi lembut, ikon besar, meta grid berikon, baris statistik, chip tag, kartu QR, tombol unduh besar gradasi; tabel perbandingan semantik (caption, thead/tbody, th scope) header lengket; riwayat berikon; toast berikon status sukses/gagal/info.
232. Dashboard admin ala KPI-first: 4 kartu KPI (Total APK, Total unduhan, Total dilihat, Lisensi) angka besar + sparkline SVG dari data nyata, grafik SVG ringan tanpa library (Top 6 APK gradien + tren harian unduhan vs dilihat + legenda), Top 5 berperingkat dengan bar proporsi, pill status lisensi, tabel APK berikon monogram + badge Aktif/Nonaktif + aksi berikon, nav sidebar berikon SVG.
233. Footer gelap elegan gradasi slate 4 kolom berlogo dengan garis atas gradasi; toast melayang gelap berikon; compare-bar lengket; login admin berkartu gradasi berikon perisai.
234. Mikro-interaksi menyeluruh: transisi 150–250ms, tombol tekan scale .98, kartu terangkat, state aktif favorit/bandingkan/chip/hemat data dengan `aria-pressed`, `prefers-reduced-motion` mematikan animasi, target sentuh ≥42px, input 16px anti-zoom, focus-visible ring jelas.
235. Installer dirombak seirama: latar mesh gradient + pola titik, logo gradasi berikon unduh, stepper bernomor garis progres gradasi + centang SVG, kartu radius besar beraksen gradasi, form focus-ring indigo, kartu pilihan radio/checkbox menyala saat dipilih, badge pill status syarat berikon, halaman selesai/terkunci berikon status besar — logika backend terbukti identik byte-per-byte di handler dan multiset field/SQL/redirect.
236. Teks antarmuka ditulis ulang natural dan spesifik Bahasa Indonesia (hero, empty state, toast, installer) tanpa frasa generik; nol offside/overflow 360px di situs, admin, modal, dan installer; mode malam/terang, lisensi KD, download bertoken, admin tersembunyi, dan mode statis tidak berubah perilakunya.

## Q. Perbaikan Ikon Raksasa + Redesain Hijau Gelap v4.6 (237–253)

237. Akar ikon raksasa diperbaiki: semua 63 `<svg class="icon">` di `index.html` kini membawa atribut `width`+`height` eksplisit sesuai konteks (18 standar, 24 logo/judul modal, 23 ikon seksi, 44 ikon detail, 36 hero modal, 30 login admin, 19 cari/tutup, 16/17 hero), begitu pula generator ikon JS (`icon()` 18px, bintang 16px di `js/app.js` dan `js/admin.js`; ikon empty state 34px lewat CSS) dan 24 SVG installer — tanpa CSS pun ikon tidak lagi jatuh ke ukuran bawaan 300x150.
238. Penahan CSS keras: `svg:not([width]):not(.chart-svg):not(.spark-svg){width:18px;height:18px}` di `css/style.css` — ikon tanpa atribut ukuran mustahil membesar, sementara grafik SVG lebar penuh (`.chart-svg`/`.spark-svg`, `width:100%`) dikecualikan secara eksplisit dan `.icon-defs` tetap 0x0.
239. Cache-busting `?v=4.6` di semua referensi aset (`css/style.css`, `js/theme.js`, `js/app.js`, `js/admin.js`, `js/security.js`) — CSS/JS lama yang ter-cache 7 hari di `.htaccess` tidak bisa lagi dipakai browser/HP; aturan cache `.htaccess` sendiri tidak diubah.
240. Banner pengumuman diperbaiki: `line-height: 1.5`, padding 10px 16px, tanpa tinggi tetap atau `max-height`/`overflow:hidden` — teks panjang membungkus rapi di layar HP.
241. Tema gelap elegan sebagai utama: latar `#0a0f0c`, permukaan `#111815`/`#151d19`, aksen hijau terang `#22c55e` → `#4ade80` untuk tombol utama/highlight/badge, teks `#eef6f0`/`#c9d6cd`, border `#223129`; mode terang tetap rapi (putih bersih `#f3f7f4`, aksen hijau tua `#15803d`); `data-theme` + localStorage + `prefers-color-scheme` + toggle header/admin tetap bekerja, `meta theme-color` gelap `#0a0f0c` / terang `#ffffff`, favicon gradasi hijau.
242. Migrasi aksen dibalik: nilai indigo-violet lama dari pengaturan tersimpan (`#6366f1`/`#8b5cf6`/`#4f46e5`) kini dipetakan ke hijau v4.6 di `js/app.js` dan `js/admin.js` (sebelumnya hijau dipetakan ke indigo — itu sebabnya situs tetap indigo walau pengaturan hijau); default tema baru `#16a34a`/`#22c55e`, gradasi grafik admin `#16a34a`→`#4ade80`, input warna admin default hijau.
243. Header sticky rapi: logo mark hijau + nama, nav singkat, pencarian pill berikon dengan focus ring jelas; di HP logo baris penuh, aksi scroll horizontal, pencarian baris penuh — tanpa offside; judul seksi besar tebal dengan garis aksen + tautan "Lihat semua →".
244. Hero: judul besar percaya diri, subjudul singkat, pencarian menonjol, statistik ringkas (Total APK, Unduhan, Dilihat, Kategori, Favorit) di kartu kaca berikon.
245. Kartu APK: grid 2 kolom di HP (≤720px, ikon menumpuk di atas isi), tile ikon 56px rounded berbayang (monogram gradasi hijau bila tanpa gambar), nama tebal, versi kecil, badge kecil (Baru/Hot/Unggulan/Terverifikasi), rating bintang SVG + angka, meta unduhan/ukuran, tombol Unduh hijau besar; hover terangkat halus; skeleton loading se-bentuk kartu; empty state berikon + tombol reset.
246. Halaman detail (modal): breadcrumb Beranda / Kategori / Nama (baru, `detailCrumb`), ikon/cover besar, chip tag kategori, badge Terverifikasi, judul besar, ringkasan versi + file, statistik unduhan/dilihat/rating, tombol Unduh besar, tombol Mirror/Salin/Bagikan/Favorit, kartu QR, galeri bila ada.
247. Kategori kini punya ubin sendiri: grid `cat-grid` berikon SVG + label + jumlah APK nyata (`categoryTiles`, dirender `js/app.js` dari data yang sama dengan chip); ketuk ubin memfilter daftar dan menggulir ke grid APK; chip filter lama tetap ada.
248. Panel admin: kartu KPI (Total APK, unduhan, dilihat, aktif) + sparkline SVG data nyata, grafik SVG (Top 6 + tren 7 hari) beraksen hijau, tabel modern rapi, nav sidebar berikon; semua tab dipoles seirama tema gelap/hijau; login admin berkartu hijau.
249. Footer lengkap 4 kolom di atas latar hijau-slate gelap; installer (install/index.php) diganti ke gelap elegan/hijau seirama (latar `#0a0f0c`, kartu `#111815`, tombol hijau teks gelap, stepper + badge + status seirama, nol offside 360px) — logika backend terbukti tidak berubah: diff vs v4.5 hanya menyentuh string CSS, pill versi v4.6, dan atribut ukuran SVG; tidak ada baris yang menyentuh `$_POST`/`$_GET`/`prepare`/SQL/redirect.
250. Mikro-interaksi halus 150–250ms, tekan scale .98, hormati `prefers-reduced-motion`, focus-visible jelas, target sentuh ≥42px, input 16px anti-zoom, aria benar (`aria-pressed` di ubin kategori, `aria-current="page"` di breadcrumb detail).
251. Audit ukuran ikon: semua ikon antarmuka yang dirender ≤44px (detail-icon 44px, modal-hero 36px, empty-icon 34px, sisanya ≤31px) — dibuktikan mock DOM + hitung manual atas semua `<svg>` di `index.html`, hasil render JS (kartu, modal, admin, toast), dan installer; tidak ada lagi yang 300px.
252. Teks UI Bahasa Indonesia natural, tanpa kata "AI" utuh di file web; nol emoji sebagai ikon di file web maupun data (nilai ikon lama yang tadinya emoji kini kosong dan tetap tampil sebagai monogram huruf nama APK); nol offside/overflow 360px di situs, admin, modal, dan installer.

253. Perbaikan pencarian server (ditemukan saat verifikasi v4.6): placeholder `:q` dipakai 3x dalam satu statement di `php/api.php` (cari di nama/deskripsi/developer) sementara PDO berjalan native (`ATTR_EMULATE_PREPARES=false` di `php/db.php`) — pencarian server melempar HY093; kini `:q1`/`:q2`/`:q3` dengan tiga binding, dipakai query daftar dan query hitung sekaligus.

## R. v4.7 — Header Dropdown, Data Realtime, Admin Dropdown + Perbaikan Baca Lisensi (254–268)

254. Header baru: hanya nama "Kebell Download" + logo dan satu menu dropdown (ikon hamburger) berisi Beranda, Kategori, Favorit, Riwayat, Mode Malam/Terang, Admin, plus Hemat Data dan Cetak; pencarian pindah ke bawah header sebagai baris sendiri yang rapi; sama di HP dan desktop.
255. Menu dropdown header: buka/tutup saat diklik, menutup otomatis saat klik di luar atau tekan Esc, `aria-expanded` benar, menu yang sedang aktif ditandai; badge update versi pindah ke dalam item Riwayat di menu.
256. Semua data realtime: polling `php/api.php?action=stats` tiap 15 detik (jeda saat tab tersembunyi, `AbortSignal.timeout(4000)`), statistik (total APK, unduhan, dilihat, kategori, online) dan angka unduhan/dilihat di kartu APK + halaman detail diperbarui otomatis tanpa reload halaman.
257. Angka unduhan bertambah langsung setelah unduhan berhasil (optimistic +1 di state, lalu disinkronkan polling berikutnya); indikator kecil "Live" berdenyut di dekat statistik dengan jam pembaruan terakhir; bila API tidak tersedia (mode statis) label berubah jadi "Lokal" dengan keterangan "Data lokal — bukan live".
258. Endpoint `stats` baru di `php/api.php`: total APK/unduhan/dilihat + kategori + angka per APK + pengunjung online; online dihitung dari heartbeat token pengunjung (tabel `visitors_online` dibuat otomatis bila belum ada, token yang tidak terlihat 5 menit dihapus); tanpa token valid statistik tetap dikembalikan dengan online saat ini.
259. Banner pengumuman dihapus total: teks "Selamat datang di Kebell Download — semua APK sudah dicek manual sebelum tampil di sini." beserta wadahnya hilang dari situs (HTML, CSS `.announce`, JS, API `settings`, admin); pengaturan "Banner pengumuman" di panel admin ikut dihapus; tidak ada lagi strip pengumuman di atas header.
260. "Cara Pakai" dan "Deploy cPanel" dihapus dari tampilan web dan panel admin (tautan footer, menu, kartu, teks bantuan); file `CPANEL.md` tetap ada di repo sebagai panduan repo saja, bukan bagian tampilan web.
261. Link website lisensi dihapus dari installer (`install/index.php`): tidak ada lagi URL/tautan/teks yang menampilkan alamat website lisensi di langkah lisensi, halaman selesai, footer, teks bantuan, dan placeholder; server lisensi default tetap dipakai di balik layar (env/config + default di `php/license.php`), dan halaman aktivasi publik `php/license.php` tidak lagi menampilkan URL default.
262. Dashboard admin baru: bagian atas hanya nama "Kebell Download — Admin" + SATU menu dropdown berisi Dashboard, APK, Kategori, Database, Lisensi, Pengaturan, Log Aktivitas; sidebar/tab navigasi lama dihapus (layout jadi satu kolom); dropdown bekerja di HP dan desktop, menutup saat klik di luar atau tekan Esc, dan menandai menu yang sedang aktif (gradien + centang).
263. Halaman Lisensi baru di panel admin: status lengkap dalam tabel rapi — kunci tersamar, produk, domain, masa berlaku, status aktif, token kapabilitas, integritas file inti, encoding — plus tombol "Periksa ulang" (melewati cache 6 jam, `?force=1`) dan form aktivasi kunci baru langsung dari admin.
264. Status lisensi kini mengembalikan produk dan domain: `kebell_license_check()` mengembalikan `domain` (disimpan ke settings `license_domain` saat verifikasi) dan `license_status` di `php/admin-api.php` + `php/license.php?action=status` mengembalikan `product` + `domain`.
265. Error baca lisensi tidak lagi disamarkan: `renderLicenseStatus()` memeriksa `r.ok` dan menampilkan pesan error asli server (HTTP 401 sesi habis / 503 database belum dikonfigurasi / 500 + `res.error`) beserta petunjuk per kasus; hanya bila fetch gagal total (server PHP tidak terjangkau) label "Mode statis" dipakai.
266. Jembatan login PHP tidak lagi gagal diam-diam: bila login lokal berhasil tapi login server (`php/admin-api.php?action=login`) gagal — mis. password admin di database berbeda dari password lokal — admin langsung diberi peringatan jelas bahwa status lisensi & statistik server tidak bisa dibaca sampai login server berhasil.
267. Perbaikan tagline: pengaturan Tagline kini tampil di teks hero (sebelumnya `js/app.js` menulis ke id `siteTagline` yang tidak ada di `index.html`, sehingga pengaturan tagline tidak pernah tampil di mana pun).
268. Cache-busting `?v=4.7` di 5 referensi aset (CSS + 3 JS + admin), supaya tampilan baru langsung terambil setelah upload.
