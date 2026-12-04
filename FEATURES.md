# Fitur Kebell Download

**Total: 172 fitur** — semuanya sudah diimplementasikan di kode
(`index.html`, `css/style.css`, `js/app.js`, `js/admin.js`,
`js/security.js`, `php/`, `database/`, `install/`), bukan janji. Nomor di bawah
berurutan 1–172.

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

151. Skema MySQL/MariaDB (`database/schema.sql`, 10 tabel, InnoDB, utf8mb4).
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

163. Wizard instalasi 6 langkah berbahasa Indonesia (`install/index.php`): Syarat → Database → Import → Admin → Pengaturan → Selesai, tampilan gelap + aksen hijau senada situs.
164. Cek persyaratan otomatis di langkah 1: PHP >= 8.0, ekstensi PDO MySQL, mysqli, mbstring, JSON, folder php/ dan install/ bisa ditulis, file schema.sql dan seed.sql ditemukan.
165. Tes koneksi database lewat AJAX (`install/test-db.php`): cek server dulu lalu database, pesan error jelas per kasus (database belum dibuat, user/password salah, host tidak terjangkau).
166. Import otomatis `database/schema.sql` + `database/seed.sql` dari server (10 tabel, 12 APK, 8 kategori, 24 link) dengan laporan per tabel: jumlah tabel dibuat dan baris disisipkan.
167. Upload file .sql sendiri di installer: validasi ekstensi .sql, ukuran maks 10 MB, hanya pernyataan CREATE / INSERT / ALTER / SET / USE yang diizinkan; DROP DATABASE, GRANT, DELETE, dan TRUNCATE ditolak sebelum dieksekusi; file upload dihapus setelah import.
168. Buat akun admin pertama di wizard (langkah 4): username, password minimal 8 karakter (huruf + angka) + konfirmasi, email admin, nama situs; password disimpan dengan password_hash() PHP, bukan plaintext.
169. Pengaturan situs di wizard (langkah 5): nama web, tagline, URL situs, email kontak, dan pilihan izinkan pendaftaran — tersimpan ke tabel settings.
170. Installer terkunci setelah selesai: `install.lock` dibuat, `php/config.php` ditulis otomatis dari template (kredensial dari environment, tanpa hardcode), folder `install/` dikunci `.htaccess` (Require all denied), dan ada tombol "Kunci Installer" di halaman selesai.
171. Keamanan installer: CSRF token per langkah (diganti tiap langkah), sanitasi semua input, rate limit tes koneksi (maks 10 percobaan per 10 menit), password/kredensial tidak pernah ditulis ke log atau ditampilkan di halaman hasil, dan installer diblokir total bila sudah terinstal.
172. Redirect otomatis ke installer: `php/api.php?action=status` melaporkan `installed: false` bila database belum terhubung, dan `js/app.js` mengarahkan pengunjung ke `install/`; bila hosting statis tanpa PHP, situs tetap jalan dengan fallback `data/apps.json` + localStorage.
