SCconnect - Explore Club (3 halaman terhubung)

File:
- explore_club.php       = halaman Explore Club
- detail_club.php        = halaman detail club
- pendaftaran_club.php   = halaman pendaftaran
- common.php             = data club + header/sidebar
- style_explore.php      = CSS untuk ketiga halaman

Cara pasang:
1. Salin semua file PHP ke folder project SCconnect yang sama dengan home.php.
2. Buat folder assets/clubs/ di project.
3. Tambahkan foto dengan nama file yang dipakai pada common.php:
   satu-layar.jpg, volly.jpg, esport.jpg, iot-networking.jpg,
   shorinji-kempo.jpeg, seni-desain.jpg, modern-dance.jpg.
4. Logo club opsional: nama file berakhiran -logo.png.
5. Foto galeri detail opsional: [slug]-1.jpg sampai [slug]-4.jpg.
6. Pastikan assets/logo.jpeg adalah logo SCconnect yang sudah dipakai home.php.
7. Buka: http://localhost/nama-folder-project/explore_club.php

Alur:
Explore Club -> klik kartu club -> Detail Club -> Daftar Sekarang -> Pendaftaran Club.

Catatan:
- Data pendaftaran pada versi ini baru divalidasi dan menampilkan konfirmasi demo.
- Belum disimpan ke MySQL. Nanti bisa disambungkan ke database SCconnect.
- Nama club, deskripsi, kategori, jumlah anggota, jadwal, dan lokasi bisa diedit di common.php.
