-- ============================================================
-- Menambah tabel percobaan_login pada database yang dibuat sebelum tabel ini ada.
-- Hanya MENAMBAH satu tabel; tidak mengubah atau menghapus data yang sudah ada.
-- Jalankan di phpMyAdmin sebagai root: pilih database spk_ev_db, tab SQL, tempel, Go.
-- Diperlukan karena pengguna database aplikasi (spkev_app) tidak berhak CREATE.
-- ============================================================
CREATE TABLE IF NOT EXISTS percobaan_login (
    id    INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    ip    VARCHAR(45)  NOT NULL,
    waktu TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email_waktu (email, waktu),
    INDEX idx_ip_waktu (ip, waktu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
