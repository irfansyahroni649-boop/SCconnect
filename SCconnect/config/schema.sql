-- SCconnect Database Schema
CREATE DATABASE IF NOT EXISTS `scconnect` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `scconnect`;

CREATE TABLE IF NOT EXISTS `admins` (
    `id_admin` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nama_admin` VARCHAR(100) NOT NULL,
    `email` VARCHAR(120) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `jabatan` VARCHAR(80) NOT NULL DEFAULT 'Administrator',
    `id_club` INT UNSIGNED NULL,
    `foto` VARCHAR(255) NULL DEFAULT 'assets/galeri/foto_profil.jpg',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `users` (
    `id_user` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nama` VARCHAR(100) NOT NULL,
    `email` VARCHAR(120) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `nim` VARCHAR(40) NOT NULL UNIQUE,
    `no_hp` VARCHAR(30) NULL,
    `prodi` VARCHAR(100) NULL DEFAULT 'Teknik informatika',
    `fakultas` VARCHAR(100) NULL DEFAULT 'Fakultas Teknologi Informasi',
    `bio` TEXT NULL,
    `foto` VARCHAR(255) NULL DEFAULT 'assets/galeri/foto_profil.jpg',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `categories` (
    `id_category` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nama_category` VARCHAR(80) NOT NULL UNIQUE,
    `deskripsi` TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `clubs` (
    `id_club` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_category` INT UNSIGNED NULL,
    `id_admin` INT UNSIGNED NULL,
    `nama_club` VARCHAR(120) NOT NULL,
    `deskripsi` TEXT NULL,
    `logo` VARCHAR(255) NULL,
    `gambar` VARCHAR(255) NULL,
    `bendera` VARCHAR(255) NULL,
    `lokasi` VARCHAR(150) NULL,
    `jadwal_rutin` VARCHAR(120) NULL DEFAULT 'Senin & Kamis, 16:00 - 18:00',
    `ketua_club` VARCHAR(100) NULL,
    `jumlah_anggota_base` INT UNSIGNED NOT NULL DEFAULT 0,
    `status` ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_clubs_category` FOREIGN KEY (`id_category`) REFERENCES `categories`(`id_category`) ON DELETE SET NULL,
    CONSTRAINT `fk_clubs_admin` FOREIGN KEY (`id_admin`) REFERENCES `admins`(`id_admin`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `club_members` (
    `id_member` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_user` INT UNSIGNED NOT NULL,
    `id_club` INT UNSIGNED NOT NULL,
    `tanggal_gabung` DATE NULL,
    `prodi` VARCHAR(100) NULL,
    `alasan` TEXT NULL,
    `status` ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_cm_user` FOREIGN KEY (`id_user`) REFERENCES `users`(`id_user`) ON DELETE CASCADE,
    CONSTRAINT `fk_cm_club` FOREIGN KEY (`id_club`) REFERENCES `clubs`(`id_club`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `events` (
    `id_event` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_club` INT UNSIGNED NOT NULL,
    `nama_event` VARCHAR(180) NOT NULL,
    `kategori_event` VARCHAR(50) NULL DEFAULT 'latihan',
    `deskripsi` TEXT NULL,
    `tanggal` DATE NOT NULL,
    `waktu` TIME NULL DEFAULT '16:00:00',
    `lokasi` VARCHAR(180) NULL,
    `gambar` VARCHAR(255) NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_events_club` FOREIGN KEY (`id_club`) REFERENCES `clubs`(`id_club`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `event_registrations` (
    `id_registration` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_user` INT UNSIGNED NOT NULL,
    `id_event` INT UNSIGNED NOT NULL,
    `tanggal_daftar` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `status` ENUM('Registered', 'Cancelled', 'Attended') NOT NULL DEFAULT 'Registered',
    CONSTRAINT `fk_er_user` FOREIGN KEY (`id_user`) REFERENCES `users`(`id_user`) ON DELETE CASCADE,
    CONSTRAINT `fk_er_event` FOREIGN KEY (`id_event`) REFERENCES `events`(`id_event`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `announcements` (
    `id_announcement` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_admin` INT UNSIGNED NULL,
    `id_club` INT UNSIGNED NULL,
    `judul` VARCHAR(180) NOT NULL,
    `isi` TEXT NOT NULL,
    `tanggal` DATETIME DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ann_admin` FOREIGN KEY (`id_admin`) REFERENCES `admins`(`id_admin`) ON DELETE SET NULL,
    CONSTRAINT `fk_ann_club` FOREIGN KEY (`id_club`) REFERENCES `clubs`(`id_club`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `notifications` (
    `id_notification` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_user` INT UNSIGNED NOT NULL,
    `judul` VARCHAR(150) NOT NULL,
    `pesan` TEXT NOT NULL,
    `status` ENUM('Unread', 'Read') NOT NULL DEFAULT 'Unread',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_notif_user` FOREIGN KEY (`id_user`) REFERENCES `users`(`id_user`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `reviews` (
    `id_review` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_user` INT UNSIGNED NOT NULL,
    `id_club` INT UNSIGNED NOT NULL,
    `rating` TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `komentar` TEXT NOT NULL,
    `review_period` VARCHAR(16) NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_rev_user` FOREIGN KEY (`id_user`) REFERENCES `users`(`id_user`) ON DELETE CASCADE,
    CONSTRAINT `fk_rev_club` FOREIGN KEY (`id_club`) REFERENCES `clubs`(`id_club`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `saved_clubs` (
    `id_saved` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_user` INT UNSIGNED NOT NULL,
    `id_club` INT UNSIGNED NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_user_club` (`id_user`, `id_club`),
    CONSTRAINT `fk_saved_user` FOREIGN KEY (`id_user`) REFERENCES `users`(`id_user`) ON DELETE CASCADE,
    CONSTRAINT `fk_saved_club` FOREIGN KEY (`id_club`) REFERENCES `clubs`(`id_club`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `attendance_sessions` (
    `id_session` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_club` INT UNSIGNED NOT NULL,
    `id_event` INT UNSIGNED NULL,
    `judul_sesi` VARCHAR(180) NOT NULL,
    `tanggal` DATE NOT NULL,
    `waktu_mulai` TIME NULL DEFAULT '16:00:00',
    `waktu_selesai` TIME NULL DEFAULT '18:00:00',
    `lokasi` VARCHAR(150) NULL,
    `kode_absen` VARCHAR(24) NOT NULL,
    `status` ENUM('Dibuka', 'Ditutup') NOT NULL DEFAULT 'Dibuka',
    `created_by` INT UNSIGNED NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_att_sess_club` FOREIGN KEY (`id_club`) REFERENCES `clubs`(`id_club`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `attendance_records` (
    `id_attendance` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_session` INT UNSIGNED NOT NULL,
    `id_user` INT UNSIGNED NOT NULL,
    `id_club` INT UNSIGNED NOT NULL,
    `status_kehadiran` ENUM('Hadir', 'Izin', 'Sakit', 'Alpa') NOT NULL DEFAULT 'Hadir',
    `catatan` VARCHAR(255) NULL,
    `waktu_absen` DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_session_user` (`id_session`, `id_user`),
    CONSTRAINT `fk_att_rec_session` FOREIGN KEY (`id_session`) REFERENCES `attendance_sessions`(`id_session`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_rec_user` FOREIGN KEY (`id_user`) REFERENCES `users`(`id_user`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_rec_club` FOREIGN KEY (`id_club`) REFERENCES `clubs`(`id_club`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

