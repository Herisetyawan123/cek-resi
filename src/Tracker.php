<?php

declare(strict_types=1);

namespace CekResi;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;

final class Tracker
{
    private const BROWSER =
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';

    private const KEY = '79540e250fdb16afac03e19c46dbdeb3';
    private const IV = 'eb2bb9425e81ffa942522e4414e95bd0';
    private const COURIERS = [
        'JNE2ALT' => 'JNE (alternatif)',
        'JNE' => 'JNE (perlu 5 digit terakhir HP)',
        'JET' => 'J&T Express',
        'JTCARGO' => 'J&T Cargo',
        'SICEPAT' => 'SiCepat',
        'LIONPARCEL' => 'Lion Parcel',
        'ANTERAJA' => 'Anteraja',
        'TIKI' => 'TIKI',
        'JDL' => 'JDL Express',
        'JX' => 'JX/J-Express',
        'PAHALA' => 'Pahala Express',
        'INDAH' => 'Indah Logistik Cargo',
        'BEACUKAI' => 'Luar Negeri/Bea Cukai',
        'LWE' => 'Standard Express/LWE',
    ];

    private readonly bool $demoMode;

    public function __construct(?bool $demoMode = null, private readonly int $timeoutSeconds = 15)
    {
        if ($timeoutSeconds < 1) {
            throw new InvalidArgumentException('Timeout must be at least one second.');
        }

        $vercel = getenv('VERCEL');
        $override = getenv('DEMO_MODE');
        $this->demoMode = $demoMode
            ?? ($override === 'true' || ($vercel === '1' && $override !== 'false'));
    }

    public function isDemo(): bool
    {
        return $this->demoMode;
    }

    /** @return list<string> */
    public function sampleNumbers(): array
    {
        return array_keys(self::samples());
    }

    /** @return array<string, string> */
    public static function courierOptions(): array
    {
        return self::COURIERS;
    }

    /**
     * Returns null when no tracking result is found.
     *
     * @throws InvalidArgumentException when the tracking number is malformed
     * @throws RuntimeException when cekresi.com cannot be reached or changes its form
     */
    public function track(string $number, string $courierCode = 'ALL', ?string $phone = null): ?Tracking
    {
        $number = strtoupper(trim($number));
        if (!preg_match('/^[A-Za-z0-9]{8,30}$/', $number)) {
            throw new InvalidArgumentException('A tracking number is 8 to 30 letters or digits.');
        }

        $courierCode = trim($courierCode);
        $isAll = strtoupper($courierCode) === 'ALL';
        $courierCode = $isAll ? 'ALL' : self::normalizeCourierCode($courierCode);
        if ($courierCode === null) {
            throw new InvalidArgumentException('Unsupported courier code.');
        }

        $phoneSuffix = null;
        if ($phone !== null && $phone !== '') {
            if (!preg_match('/^\d{5,15}$/', $phone)) {
                throw new InvalidArgumentException('Phone must contain 5 to 15 digits.');
            }
            $phoneSuffix = substr($phone, -5);
        }
        if ($courierCode === 'JNE' && $phoneSuffix === null) {
            throw new InvalidArgumentException('JNE tracking requires the recipient phone number (at least its last 5 digits).');
        }

        if ($this->demoMode) {
            return self::samples()[$number] ?? null;
        }

        return $this->trackLive($number, $courierCode, $phoneSuffix);
    }

    /** Signs a tracking number as cekresi.com's browser page does. */
    public static function signNumber(string $number): string
    {
        $encrypted = openssl_encrypt(
            $number,
            'aes-128-cbc',
            hex2bin(self::KEY),
            OPENSSL_RAW_DATA,
            hex2bin(self::IV),
        );
        if ($encrypted === false) {
            throw new RuntimeException('Unable to sign the tracking number.');
        }

        return rawurlencode(base64_encode($encrypted));
    }

    public static function parseResult(string $html): ?Tracking
    {
        $xpath = self::xpath($html);
        $strongs = $xpath->query(
            '//*[contains(concat(" ", normalize-space(@class), " "), " alert-success ")]//strong',
        );
        $courier = self::nodeText($strongs?->item(1));
        $trackingNumber = self::nodeText($strongs?->item(2));

        $history = [];
        $rows = $xpath->query('//*[@id="collapseTwo"]//table//tr');
        if ($rows !== false) {
            foreach ($rows as $row) {
                $cells = self::childElementsByTag($row, 'td');
                $time = self::nodeText($cells[0] ?? null);
                $description = self::nodeText($cells[1] ?? null);
                if ($time !== '' && $description !== '' && $time !== 'Tanggal') {
                    $history[] = new TrackingEvent($time, $description);
                }
            }
        }

        $tracking = new Tracking(
            courier: $courier,
            trackingNumber: $trackingNumber,
            status: self::elementText($xpath, 'status_resi'),
            shippedAt: self::cellValue($xpath, 'Dikirim tanggal'),
            sender: self::cellValue($xpath, 'Dikirim oleh'),
            destination: self::cellValue($xpath, 'Dikirim ke'),
            lastUpdate: self::elementText($xpath, 'last_position'),
            history: $history,
        );

        return $tracking->trackingNumber !== '' || $history !== [] ? $tracking : null;
    }

    private function trackLive(string $number, string $courierCode, ?string $phoneSuffix): ?Tracking
    {
        $form = $this->request(
            'GET',
            'https://cekresi.com/?noresi=' . rawurlencode($number),
            ['User-Agent: ' . self::BROWSER],
        );
        $xpath = self::xpath($form);
        $viewstate = self::inputValue($xpath, 'viewstate');
        $secretKey = self::inputValue($xpath, 'secret_key');
        if ($viewstate === '' || $secretKey === '') {
            throw new RuntimeException('cekresi.com changed its page; form tokens not found.');
        }

        $allCouriers = $courierCode === 'ALL';
        $courierCodes = $allCouriers
            ? self::courierCodesForNumber($number)
            : [$courierCode];
        $errors = [];
        foreach ($courierCodes as $code) {
            if ($code === 'JNE' && $phoneSuffix === null) {
                continue;
            }

            try {
                $tracking = $this->trackWithCourier($number, $code, $phoneSuffix, $viewstate, $secretKey);
            } catch (RuntimeException $error) {
                $errors[] = $code . ': ' . $error->getMessage();
                continue;
            }
            if ($tracking !== null) {
                if ($errors !== []) {
                    error_log('cek-resi: some courier lookups failed: ' . implode('; ', $errors));
                }

                return $tracking;
            }
        }

        if ($errors !== []) {
            throw new RuntimeException(
                'No tracking result found; ' . count($errors) . ' courier lookup(s) failed. First error: ' . $errors[0],
            );
        }

        return null;
    }

    /** @return list<string> */
    private static function courierCodesForNumber(string $number): array
    {
        $codes = array_keys(self::COURIERS);
        if (preg_match('/^\d{12}$/', $number)) {
            $codes = array_values(array_filter($codes, static fn (string $code): bool => $code !== 'JTCARGO'));
            array_unshift($codes, 'JTCARGO');
        }

        return $codes;
    }

    private function trackWithCourier(
        string $number,
        string $courierCode,
        ?string $phoneSuffix,
        string $viewstate,
        string $secretKey,
    ): ?Tracking {
        $requestNumber = $courierCode === 'JNE' ? $number . '-' . $phoneSuffix : $number;
        $requestCode = $courierCode === 'JNE' ? 'jne' : $courierCode;
        $body = http_build_query([
            'viewstate' => $viewstate,
            'secret_key' => $secretKey,
            'e' => $requestCode,
            'noresi' => $requestNumber,
        ]);
        $body .= '&timers=' . self::signNumber($requestNumber);

        $result = $this->request(
            'POST',
            'https://apa2.cekresi.com/cekresi/resi/initialize.php?ui=663cd56a751faf5537f35215e64cb97d&p=1&w=octtje',
            [
                'User-Agent: ' . self::BROWSER,
                'Content-Type: application/x-www-form-urlencoded; charset=UTF-8',
                'Origin: https://cekresi.com',
                'Referer: https://cekresi.com/',
            ],
            $body,
        );

        return self::parseResult($result);
    }

    private static function normalizeCourierCode(string $courierCode): ?string
    {
        foreach (array_keys(self::COURIERS) as $supportedCode) {
            if (strcasecmp($courierCode, $supportedCode) === 0) {
                return $supportedCode;
            }
        }

        return null;
    }

    /**
     * @param list<string> $headers
     */
    private function request(string $method, string $url, array $headers, ?string $body = null): string
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Unable to initialize the HTTP request.');
        }

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => $this->timeoutSeconds,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);

        if ($response === false) {
            throw new RuntimeException('Tracking request failed: ' . $error);
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('cekresi.com answered HTTP ' . $status . '.');
        }

        return $response;
    }

    private static function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new DOMXPath($document);
    }

    private static function inputValue(DOMXPath $xpath, string $name): string
    {
        $nodes = $xpath->query('//input[@name="' . $name . '"]/@value');
        return trim($nodes?->item(0)?->nodeValue ?? '');
    }

    private static function elementText(DOMXPath $xpath, string $id): string
    {
        $nodes = $xpath->query('//*[@id="' . $id . '"]');
        return self::nodeText($nodes?->item(0));
    }

    private static function cellValue(DOMXPath $xpath, string $label): string
    {
        $cells = $xpath->query('//td');
        if ($cells === false) {
            return '';
        }

        foreach ($cells as $cell) {
            if (self::nodeText($cell) !== $label) {
                continue;
            }

            $followingCells = self::followingElementSiblings($cell, 'td');
            return self::nodeText($followingCells[1] ?? null);
        }

        return '';
    }

    /** @return list<DOMElement> */
    private static function childElementsByTag(DOMNode $node, string $tag): array
    {
        $elements = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->tagName) === $tag) {
                $elements[] = $child;
            }
        }

        return $elements;
    }

    /** @return list<DOMElement> */
    private static function followingElementSiblings(DOMNode $node, string $tag): array
    {
        $elements = [];
        for ($sibling = $node->nextSibling; $sibling !== null; $sibling = $sibling->nextSibling) {
            if ($sibling instanceof DOMElement && strtolower($sibling->tagName) === $tag) {
                $elements[] = $sibling;
            }
        }

        return $elements;
    }

    private static function nodeText(?DOMNode $node): string
    {
        return preg_replace('/\s+/u', ' ', trim($node?->textContent ?? '')) ?? '';
    }

    /** @return array<string, Tracking> */
    private static function samples(): array
    {
        return [
            'JP0000000001' => new Tracking(
                courier: 'J&T Express',
                trackingNumber: 'JP0000000001',
                status: 'DELIVERED',
                shippedAt: '02-12-2026 10:14',
                sender: 'SAMPLE STORE',
                destination: 'BANDUNG',
                lastUpdate: 'Delivered to [Budi | 04-12-2026 13:42 | Bandung]',
                history: [
                    new TrackingEvent('02-12-2026 10:14', 'Package picked up by courier [Jakarta Timur]'),
                    new TrackingEvent('02-12-2026 18:30', 'Arrived at sorting center [Jakarta Gateway]'),
                    new TrackingEvent('03-12-2026 02:05', 'Departed from sorting center [Jakarta Gateway]'),
                    new TrackingEvent('03-12-2026 16:48', 'Arrived at destination hub [Bandung]'),
                    new TrackingEvent('04-12-2026 08:20', 'Out for delivery [Bandung, Coblong]'),
                    new TrackingEvent('04-12-2026 13:42', 'Delivered to [Budi | Bandung]'),
                ],
            ),
            'CGK0000000002' => new Tracking(
                courier: 'JNE Express',
                trackingNumber: 'CGK0000000002',
                status: 'ON PROCESS',
                shippedAt: '12-12-2026 15:02',
                sender: 'SAMPLE SHOP',
                destination: 'SURABAYA',
                lastUpdate: 'Received at warehouse [Surabaya, Tebel Inbound]',
                history: [
                    new TrackingEvent('12-12-2026 15:02', 'Shipment received by JNE counter officer [Jakarta]'),
                    new TrackingEvent('12-12-2026 22:40', 'Received at sorting center [Jakarta, Megahub]'),
                    new TrackingEvent('13-12-2026 01:15', 'Departed from transit [Gateway, Megahub]'),
                    new TrackingEvent('14-12-2026 06:51', 'Received at warehouse [Surabaya, Tebel Inbound]'),
                ],
            ),
        ];
    }
}
