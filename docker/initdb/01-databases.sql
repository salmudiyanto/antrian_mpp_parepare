-- Dijalankan MariaDB hanya saat volume data masih kosong (pertama kali).
CREATE DATABASE IF NOT EXISTS antrian_mpp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS antrian_mpp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
