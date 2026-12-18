# Demo PHP Resi

Aplikasi contoh kecil yang memakai package `hstywn/php-resi` dari direktori induk.

## Menjalankan

Pastikan PHP 8.1+ dengan ekstensi `curl`, `dom`, `openssl`, dan Composer tersedia. Dari direktori ini:

```bash
composer install
php -S localhost:8000
```

Buka <http://localhost:8000>. Demo memakai data sampel secara default sehingga tidak mengirim request ke cekresi.com. Klik salah satu nomor sampel untuk melihat hasil dan timeline. Mode live menyediakan pilihan Semua (mencoba 14 kode kurir umum sampai hasil pertama) atau kurir tertentu. Resi 12 digit numerik dicoba ke J&T Cargo lebih dulu. Untuk JNE, isi nomor HP penerima atau minimal 5 digit terakhirnya.

Untuk mengaktifkan live tracking:

```bash
DEMO_MODE=false php -S localhost:8000
```

Live tracking akan mengakses cekresi.com dan bergantung pada ketersediaan layanannya.
