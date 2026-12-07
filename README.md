# Sistem Monitoring Pemakaian Air Pelanggan PDAM Tirta Keumueneng Kota Langsa

> **Rancang Bangun Sistem Monitoring Pemakaian Air Pelanggan Berbasis Web pada PDAM Tirta Keumueneng Kota Langsa**

---

## ⚠️ Perhatian Penting

> Data pelanggan, tarif, dan seluruh data dalam aplikasi ini adalah **DATA SIMULASI** untuk keperluan demonstrasi dan pengujian penelitian. **Bukan data pelanggan asli PDAM Tirta Keumueneng.**
>
> Tarif yang digunakan adalah tarif simulasi. Untuk tarif resmi, hubungi PDAM Tirta Keumueneng Kota Langsa secara langsung.

---

## 📋 Deskripsi Proyek

Sistem informasi berbasis web untuk memonitoring pemakaian air pelanggan PDAM Tirta Keumueneng Kota Langsa. Dibangun sebagai prototipe penelitian tugas akhir menggunakan PHP native, MySQL, dan Bootstrap 5.

### Fitur Utama
- ✅ Manajemen data pelanggan (CRUD)
- ✅ Pencatatan meter air bulanan
- ✅ Monitoring pemakaian dengan deteksi kenaikan otomatis
- ✅ Pengelolaan golongan dan tarif air (struktur blok bertingkat)
- ✅ Pengelolaan tagihan dan pencatatan pembayaran
- ✅ Laporan dengan filter dan ekspor CSV
- ✅ Manajemen pengguna multi-level (Super Admin, Admin, Petugas, Masyarakat)
- ✅ Dashboard dengan grafik Chart.js
- ✅ Autentikasi dengan session PHP dan bcrypt

---

## 🛠️ Teknologi

| Komponen | Teknologi |
|---|---|
| Backend | PHP 8.x |
| Database | MySQL / MariaDB (via XAMPP) |
| Frontend | HTML5, CSS3, JavaScript |
| Framework CSS | Bootstrap 5.3 |
| Grafik | Chart.js 4.4 |
| Ikon | Bootstrap Icons 1.11 |
| Server Lokal | XAMPP (Apache + MySQL) |

---

## 📁 Struktur Folder

```
PDAM_Langsa/
├── index.php               → Entry point (redirect)
├── login.php               → Halaman login
├── logout.php              → Proses logout
├── dashboard.php           → Dashboard utama
├── README.md               → Dokumentasi ini
│
├── config/
│   ├── config.php          → Konstanta & konfigurasi aplikasi
│   └── database.php        → Koneksi PDO MySQL
│
├── includes/
│   ├── auth.php            → Fungsi autentikasi
│   ├── functions.php       → Fungsi utilitas
│   ├── header.php          → Navbar + struktur HTML
│   ├── sidebar.php         → Sidebar navigasi
│   └── footer.php          → Footer + script JS
│
├── assets/
│   ├── css/style.css       → Custom stylesheet
│   └── js/main.js          → Custom JavaScript
│
├── pelanggan/              → Modul manajemen pelanggan
├── meter/                  → Modul pencatatan meter
├── monitoring/             → Modul monitoring pemakaian
├── golongan/               → Modul golongan & tarif
├── tagihan/                → Modul tagihan & pembayaran
├── laporan/                → Modul laporan
├── pengguna/               → Modul manajemen pengguna
│
└── database/
    ├── pdam_langsa.sql     → SQL struktur + data simulasi
    └── install.php         → Installer otomatis
```

---

## 🚀 Panduan Instalasi di XAMPP

### Prasyarat
- XAMPP terinstal (versi PHP 8.0+)
- Server Apache dan MySQL sudah berjalan

### Langkah 1 — Salin Proyek
Pastikan folder proyek ada di:
```
C:\xampp\htdocs\PDAM_Langsa\
```

### Langkah 2 — Jalankan XAMPP
1. Buka **XAMPP Control Panel**
2. Klik **Start** pada **Apache** dan **MySQL**

### Langkah 3 — Instalasi Database

#### Cara A: Menggunakan Installer (Direkomendasikan)
1. Buka browser
2. Akses URL: `http://localhost/PDAM_Langsa/database/install.php`
3. Tunggu proses instalasi selesai
4. Klik **Masuk ke Aplikasi**

> ✅ **Installer otomatis** membuat database, tabel, data simulasi, dan akun awal dengan password yang di-hash dengan benar.

#### Cara B: Menggunakan phpMyAdmin
1. Buka `http://localhost/phpmyadmin`
2. Klik **Baru** untuk membuat database baru
3. Nama database: `pdam_langsa`
4. Pilih Collation: `utf8mb4_unicode_ci`
5. Klik **Buat**
6. Pilih database `pdam_langsa`
7. Klik tab **Import**
8. Pilih file: `database/pdam_langsa.sql`
9. Klik **Kirim**
10. **Penting:** Setelah import, jalankan `install.php` agar password di-hash dengan benar!

### Langkah 4 — Konfigurasi Database (Opsional)
Jika username/password MySQL Anda bukan default (`root`/kosong), edit file `config/database.php`:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'pdam_langsa');
define('DB_USER', 'root');       // Ganti sesuai MySQL Anda
define('DB_PASS', '');           // Ganti sesuai MySQL Anda
```

### Langkah 5 — Akses Aplikasi
Buka browser dan akses: **`http://localhost/PDAM_Langsa`**

---

## 🔐 Akun Awal

| Username | Password | Peran | Keterangan |
|---|---|---|---|
| `superadmin` | `superadmin123` | Super Admin | Akses tertinggi & kontrol penuh seluruh sistem & pengguna |
| `admin` | `admin123` | Administrator | Akses operasional, tarif, tagihan, dan kelola akun |
| `petugas` | `petugas123` | Petugas | Akses terbatas (pelanggan & pencatatan meter) |

> **⚠️ Wajib:** Ganti password default segera setelah login pertama melalui menu **Profil Saya**.

---

## 📖 Panduan Penggunaan

### 1. Login
- Akses `http://localhost/PDAM_Langsa/login.php`
- Masukkan username dan password

### 2. Dashboard
- Menampilkan statistik real-time dari database
- Grafik pemakaian 6 bulan terakhir
- Peringatan pelanggan dengan kenaikan pemakaian signifikan

### 3. Data Pelanggan
- Menu: **Data Pelanggan**
- Tambah, edit, lihat detail, hapus pelanggan
- Filter berdasarkan status dan golongan
- Nomor pelanggan format: `LGS-00001`

### 4. Pencatatan Meter
- Menu: **Pencatatan Meter**
- Catat angka meter per bulan per pelanggan
- Angka meter sebelumnya otomatis terisi
- Validasi: meter kini ≥ meter lalu, tidak boleh duplikat periode

### 5. Monitoring
- Menu: **Monitoring**
- Lihat pemakaian semua pelanggan per periode
- Kenaikan ≥ 30% dari bulan lalu → peringatan otomatis
- Detail grafik per pelanggan
- **Penting:** Hasil monitoring perlu diverifikasi petugas lapangan

### 6. Golongan & Tarif
- Menu: **Golongan & Tarif** (Admin only)
- Kelola struktur tarif blok bertingkat
- Tarif baru tidak mengubah tagihan lama

### 7. Tagihan
- Menu: **Tagihan**
- Buat tagihan dari data pencatatan meter
- Konfirmasi pembayaran manual
- Cetak rincian tagihan

### 8. Laporan
- Menu: **Laporan**
- 5 jenis laporan dengan filter periode
- Print via browser dan ekspor CSV

### 9. Manajemen Pengguna (Admin)
- Menu: **Pengguna**
- Kelola akun petugas dan administrator

---

## 🔒 Keamanan

| Fitur | Implementasi |
|---|---|
| Password | `password_hash()` + `password_verify()` dengan BCRYPT |
| Query DB | PDO Prepared Statements (tidak ada SQL injection) |
| CSRF | Token tersimpan di session, divalidasi di setiap form POST |
| XSS | `htmlspecialchars()` pada semua output (`e()` function) |
| Session | `session_regenerate_id()` saat login, HTTPOnly cookie |
| Hak Akses | Dicek server-side di setiap halaman |

---

## 📊 Skema Database

| Tabel | Keterangan |
|---|---|
| `users` | Akun pengguna sistem |
| `golongan_tarif` | Golongan dan struktur tarif air |
| `pelanggan` | Data pelanggan PDAM |
| `pencatatan_meter` | Catatan angka meter bulanan |
| `tagihan` | Tagihan pelanggan per periode |
| `pembayaran` | Riwayat pembayaran tagihan |
| `aktivitas_pengguna` | Log aktivitas pengguna |

### Aturan Bisnis Database
- Satu pelanggan hanya boleh memiliki **satu pencatatan per periode** (bulan+tahun)
- Satu pencatatan meter hanya boleh menghasilkan **satu tagihan**
- Tarif disimpan sebagai **snapshot JSON** di tagihan agar tagihan lama tidak berubah

---

## 🧪 Data Simulasi

Sistem menyertakan data simulasi untuk 20 pelanggan fiktif:
- 18 pelanggan aktif, 2 nonaktif
- Riwayat 6 bulan (Mei–Oktober 2025)
- **Pelanggan LGS-00015** (Khairul Anwar) memiliki kenaikan pemakaian signifikan di Agustus 2025 untuk demonstrasi fitur monitoring

---

## ⚙️ Konfigurasi Monitoring

Edit konstanta di `config/config.php`:

```php
// Persentase kenaikan yang memicu peringatan
define('THRESHOLD_KENAIKAN', 30); // default: 30%

// Pemakaian minimum sebelumnya agar peringatan aktif
define('MIN_PEMAKAIAN_SEBELUMNYA', 1); // m³

// Hari jatuh tempo setelah tanggal tagihan
define('HARI_JATUH_TEMPO', 10); // hari
```

---

## 🐛 Troubleshooting

| Masalah | Solusi |
|---|---|
| Halaman putih | Periksa error log Apache di XAMPP |
| Gagal koneksi DB | Pastikan MySQL berjalan, cek `config/database.php` |
| Login gagal | Jalankan `install.php` untuk set hash password yang benar |
| CSS tidak muncul | Pastikan BASE_URL di `config/config.php` sesuai |
| Grafik tidak muncul | Pastikan koneksi internet untuk CDN Chart.js |

---

## 📝 Catatan Pengembangan

- Aplikasi ini adalah **prototipe penelitian**, bukan sistem produksi
- Tarif air adalah **data simulasi** dan perlu dikonfirmasi ke PDAM
- Untuk implementasi produksi, tambahkan HTTPS dan backup database rutin
- Password akun demo **wajib diubah** sebelum digunakan di lingkungan nyata

---

## 👨‍💻 Informasi

**Judul Penelitian:** Rancang Bangun Sistem Monitoring Pemakaian Air Pelanggan Berbasis Web pada PDAM Tirta Keumueneng Kota Langsa

**Platform:** PHP 8 + MySQL + Bootstrap 5 (XAMPP)

**Tahun:** 2025
