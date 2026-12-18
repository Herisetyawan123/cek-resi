<?php

declare(strict_types=1);

require __DIR__ . '/../src/TrackingEvent.php';
require __DIR__ . '/../src/Tracking.php';
require __DIR__ . '/../src/Tracker.php';

use CekResi\Tracker;

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$html = <<<'HTML'
<div class="alert alert-success"><strong>Found</strong> <strong>JNE Express</strong> <strong>CGK123456789</strong></div>
<table>
  <tr><td>Dikirim tanggal</td><td>:</td><td>12-12-2026 15:02</td></tr>
  <tr><td>Dikirim oleh</td><td>:</td><td>SAMPLE SHOP</td></tr>
  <tr><td>Dikirim ke</td><td>:</td><td>SURABAYA
      JAWA TIMUR</td></tr>
</table>
<span id="status_resi">ON PROCESS</span><span id="last_position">Warehouse Surabaya</span>
<div id="collapseTwo"><table class="table">
  <tr><td>Tanggal</td><td>Keterangan</td></tr>
  <tr><td>12-12-2026 15:02</td><td>Received at counter</td></tr>
</table></div>
HTML;

$result = Tracker::parseResult($html);
$assert($result?->courier === 'JNE Express', 'Parser should read the courier.');
$assert($result?->trackingNumber === 'CGK123456789', 'Parser should read the tracking number.');
$assert($result?->destination === 'SURABAYA JAWA TIMUR', 'Parser should normalize whitespace.');
$assert(
    json_encode($result?->history, JSON_THROW_ON_ERROR) ===
        '[{"time":"12-12-2026 15:02","description":"Received at counter"}]',
    'Parser should return tracking events.',
);
$assert(
    Tracker::signNumber('CGK123456789') === '8kCS0L0QjsV7Nr5kdJWQTA%3D%3D',
    'PHP signature should match ts-resi.',
);
$assert(Tracker::parseResult('<html></html>') === null, 'Parser should return null for an empty result.');

$tracker = new Tracker(demoMode: true);
$assert($tracker->isDemo(), 'Explicit demo mode should be enabled.');
$assert($tracker->sampleNumbers() === ['JP0000000001', 'CGK0000000002'], 'Samples should list demo numbers.');
$assert(count(Tracker::courierOptions()) === 14, 'Courier options should include common standard endpoint codes.');
$assert($tracker->track('jp0000000001', 'ALL')?->courier === 'J&T Express', 'All mode should remain safe in demo mode.');
$assert($tracker->track('jp0000000001')?->courier === 'J&T Express', 'Demo tracking should normalize the number.');
$assert(
    $tracker->track('jp0000000001', 'JTCARGO')?->courier === 'J&T Express',
    'Demo samples should remain available with an explicit courier code.',
);
$assert($tracker->track('XX9999999999') === null, 'Unknown demo numbers should return null.');

$invalidNumberRejected = false;
try {
    $tracker->track('bad!');
} catch (InvalidArgumentException) {
    $invalidNumberRejected = true;
}
$assert($invalidNumberRejected, 'Malformed tracking numbers should be rejected.');

$invalidCourierRejected = false;
try {
    $tracker->track('jp0000000001', 'UNKNOWN');
} catch (InvalidArgumentException) {
    $invalidCourierRejected = true;
}
$assert($invalidCourierRejected, 'Unsupported courier codes should be rejected.');

$jnePhoneRequired = false;
try {
    $tracker->track('CGK0000000002', 'JNE');
} catch (InvalidArgumentException $exception) {
    $jnePhoneRequired = str_contains($exception->getMessage(), 'phone');
}
$assert($jnePhoneRequired, 'JNE should require recipient phone digits.');
$assert(
    $tracker->track('CGK0000000002', 'JNE', '08123456789')?->courier === 'JNE Express',
    'JNE should accept a recipient phone number.',
);
echo "OK ({$checks} checks)\n";
