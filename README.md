# php-resi

Library PHP untuk melacak kiriman Indonesia melalui cekresi.com. Bentuk data hasil tracking disamakan dengan `ts-resi`.

## Persyaratan

- PHP 8.1+
- Ekstensi `curl`, `dom`, dan `openssl`
- Composer

## Instalasi

Di dalam project PHP:

```bash
composer require hstywn/php-resi
```

Selama package belum diterbitkan ke Packagist, tambahkan folder ini sebagai repository lokal di `composer.json` project:

```json
{
  "repositories": [
    {
      "type": "path",
      "url": "../php-resi"
    }
  ],
  "require": {
    "hstywn/php-resi": "*"
  }
}
```

Lalu jalankan `composer install`.

## Penggunaan

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use CekResi\Tracker;

$tracker = new Tracker();
$result = $tracker->track('JP0000000001'); // defaults to trying all supported couriers

// Search one carrier only:
$cargo = $tracker->track('570776389672', 'JTCARGO');

// JNE may require the recipient's phone number (full number or last 5 digits):
$jne = $tracker->track('AB123456789', 'JNE', '08123456789');

if ($result === null) {
    echo "Nomor resi tidak ditemukan.";
} else {
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
```

Hasil `track()` adalah satu `CekResi\Tracking` atau `null` bila tidak ditemukan. Mode `ALL` berhenti pada hasil pertama; nomor 12 digit numerik diprioritaskan ke J&T Cargo. Nomor yang tidak valid melempar `InvalidArgumentException`; kegagalan request atau perubahan form sumber melempar `RuntimeException`.
Tanpa kode kurir, package mencoba 14 kode kurir umum dari `Tracker::courierOptions()` satu per satu sampai hasil pertama ditemukan. Nomor 12 digit numerik dicoba ke J&T Cargo lebih dulu. Pemilihan otomatis berbasis format adalah heuristik; untuk kepastian, pilih kode kurir secara langsung. Kode `JNE` memerlukan nomor HP penerima; pencarian `ALL` melewati varian JNE tersebut jika nomor HP tidak diberikan. Opsi FedEx/Sajira yang hanya mengarah ke situs lain dan jalur LWE kedua yang memakai CAPTCHA tidak disertakan.

## Demo mode

Mode demo hanya mengembalikan sampel lokal dan tidak melakukan request jaringan:

```php
$tracker = new Tracker(demoMode: true);
$numbers = $tracker->sampleNumbers();
$result = $tracker->track('JP0000000001');
```

Tanpa argumen, mode mengikuti variabel lingkungan yang juga dipakai `ts-resi`: `DEMO_MODE=true` mengaktifkan demo; pada Vercel demo aktif secara default kecuali `DEMO_MODE=false`.

## Development

```bash
composer test
```

Live lookup mengambil data dari cekresi.com. Gunakan untuk project pribadi dan hormati layanan sumbernya.

## License

MIT
