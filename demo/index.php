<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use CekResi\Tracker;
use CekResi\Tracking;

$tracker = new Tracker(demoMode: getenv('DEMO_MODE') !== 'false');
$number = isset($_GET['number']) && is_string($_GET['number']) ? trim($_GET['number']) : '';
$courierCode = isset($_GET['courier']) && is_string($_GET['courier'])
    ? strtoupper(trim($_GET['courier']))
    : 'ALL';
$phone = isset($_GET['phone']) && is_string($_GET['phone']) ? trim($_GET['phone']) : null;
$searched = array_key_exists('number', $_GET);
$tracking = null;
$error = null;

if ($searched) {
    try {
        $tracking = $tracker->track($number, $courierCode, $phone);
        if ($tracking === null) {
            $error = $tracker->isDemo()
                ? 'Nomor tidak ditemukan di data demo. Coba salah satu nomor sampel di bawah.'
                : 'Data resi tidak ditemukan.';
        }
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$escape = static fn (string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8',
);

/**
 * @param list<\CekResi\TrackingEvent> $events
 */
$renderHistory = static function (array $events) use ($escape): string {
    $items = '';
    foreach ($events as $event) {
        $items .= '<li><time>' . $escape($event->time) . '</time><p>' .
            $escape($event->description) . '</p></li>';
    }

    return $items;
};

$samples = $tracker->sampleNumbers();
$modeLabel = $tracker->isDemo() ? 'Demo · data sampel' : 'Live · cekresi.com';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Demo PHP Resi</title>
  <style>
    :root { color-scheme: light; font-family: Inter, ui-sans-serif, system-ui, sans-serif; color: #17211b; background: #f3f6f2; }
    * { box-sizing: border-box; }
    body { margin: 0; padding: 48px 20px; }
    main { max-width: 760px; margin: auto; }
    .panel { background: white; border: 1px solid #e1e9e1; border-radius: 18px; padding: 28px; box-shadow: 0 12px 36px #213c2410; }
    header { display: flex; justify-content: space-between; align-items: center; gap: 16px; }
    h1 { margin: 0; font-size: clamp(1.7rem, 5vw, 2.3rem); letter-spacing: -.04em; }
    .mode, .status { border-radius: 999px; padding: 7px 12px; background: #eaf5ec; color: #246538; font-size: .82rem; font-weight: 700; }
    .intro { color: #627068; margin: 10px 0 26px; }
    form { display: flex; gap: 10px; }
    input, select { min-width: 0; border: 1px solid #ccd7ce; border-radius: 10px; padding: 13px 14px; font: inherit; background: white; }
    input { flex: 1; }
    button, .sample { border: 0; border-radius: 10px; padding: 12px 17px; background: #237342; color: white; font: inherit; font-weight: 700; cursor: pointer; text-decoration: none; }
    button:hover, .sample:hover { background: #195b33; }
    .samples { margin-top: 15px; color: #68756c; font-size: .9rem; }
    .samples a { color: #237342; font-weight: 650; text-decoration: none; margin-left: 8px; }
    .error { margin-top: 22px; background: #fff0ed; color: #9c3023; border-radius: 10px; padding: 13px 15px; }
    .result { margin-top: 26px; }
    .result-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
    .result-head h2 { margin: 0; font-size: 1.2rem; }
    dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin: 20px 0; }
    dl div { background: #f6f8f6; border-radius: 10px; padding: 13px; min-width: 0; }
    dt { color: #68756c; font-size: .8rem; margin-bottom: 5px; }
    dd { margin: 0; font-weight: 650; overflow-wrap: anywhere; }
    h3 { font-size: 1rem; margin: 24px 0 12px; }
    ol { list-style: none; padding: 0; margin: 0; }
    li { border-left: 2px solid #cce2d0; padding: 0 0 18px 17px; margin-left: 5px; position: relative; }
    li::before { content: ""; position: absolute; left: -6px; top: 3px; width: 10px; height: 10px; border-radius: 50%; background: #379255; }
    li:last-child { padding-bottom: 0; }
    time { color: #68756c; font-size: .82rem; }
    li p { margin: 4px 0 0; }
    footer { color: #768178; font-size: .82rem; margin: 18px 4px; text-align: center; }
    @media (max-width: 520px) { body { padding: 22px 12px; } .panel { padding: 20px; } header { align-items: flex-start; flex-direction: column; } form { flex-direction: column; } dl { grid-template-columns: 1fr; } }
  </style>
</head>
<body>
<main>
  <section class="panel">
    <header>
      <h1>Demo cek resi</h1>
      <span class="mode"><?= $escape($modeLabel) ?></span>
    </header>
    <p class="intro">Contoh aplikasi PHP yang menggunakan package <code>hstywn/php-resi</code>.</p>

    <form method="get">
      <select name="courier" aria-label="Kurir">
        <option value="ALL" <?= $courierCode === 'ALL' ? 'selected' : '' ?>>Semua kurir</option>
        <?php foreach (Tracker::courierOptions() as $code => $label): ?>
          <option value="<?= $escape($code) ?>" <?= $courierCode === strtoupper($code) ? 'selected' : '' ?>>
            <?= $escape($label) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <input
        type="text"
        name="number"
        value="<?= $escape($number) ?>"
        placeholder="Masukkan nomor resi"
        minlength="8"
        maxlength="30"
        pattern="[A-Za-z0-9]{8,30}"
        aria-label="Nomor resi"
        required
      >
      <input
        type="tel"
        name="phone"
        value="<?= $escape($phone ?? '') ?>"
        placeholder="HP penerima (opsional)"
        minlength="5"
        maxlength="15"
        pattern="[0-9]{5,15}"
        aria-label="Nomor HP penerima, untuk JNE"
      >
      <button type="submit">Lacak resi</button>
    </form>
    <p class="samples">Untuk JNE, isi nomor HP penerima (minimal 5 digit terakhir). Pada pilihan Semua, nomor HP dipakai saat mencoba JNE.</p>

    <div class="samples">
      Nomor sampel:
      <?php foreach ($samples as $sample): ?>
        <a href="?number=<?= rawurlencode($sample) ?>"><?= $escape($sample) ?></a>
      <?php endforeach; ?>
    </div>

    <?php if ($error !== null): ?>
      <div class="error" role="alert"><?= $escape($error) ?></div>
    <?php endif; ?>

    <?php if ($tracking instanceof Tracking): ?>
      <section class="result" aria-live="polite">
        <div class="result-head">
          <h2><?= $escape($tracking->trackingNumber) ?></h2>
          <span class="status"><?= $escape($tracking->status ?: 'Status belum tersedia') ?></span>
        </div>
        <dl>
          <div><dt>Kurir</dt><dd><?= $escape($tracking->courier ?: '—') ?></dd></div>
          <div><dt>Tanggal kirim</dt><dd><?= $escape($tracking->shippedAt ?: '—') ?></dd></div>
          <div><dt>Pengirim</dt><dd><?= $escape($tracking->sender ?: '—') ?></dd></div>
          <div><dt>Tujuan</dt><dd><?= $escape($tracking->destination ?: '—') ?></dd></div>
          <div><dt>Update terakhir</dt><dd><?= $escape($tracking->lastUpdate ?: '—') ?></dd></div>
        </dl>
        <h3>Riwayat pengiriman</h3>
        <?php if ($tracking->history === []): ?>
          <p>Belum ada riwayat pengiriman.</p>
        <?php else: ?>
          <ol><?= $renderHistory($tracking->history) ?></ol>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </section>
  <footer>Live tracking bergantung pada ketersediaan cekresi.com.</footer>
</main>
</body>
</html>
