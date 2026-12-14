<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/Support/Env.php';

use Perfushopping\Web\Support\Env;

Env::load(dirname(__DIR__, 2) . '/.env');

$listen = Env::get('NQUIRE_LISTEN_ADDRESS', '0.0.0.0:9101');
$apiUrl = Env::get('NQUIRE_API_URL', '');
$apiToken = Env::get('NQUIRE_API_TOKEN', '');
if ($apiUrl === '' || !str_starts_with(strtolower($apiUrl), 'https://') || $apiToken === '') {
    fwrite(STDERR, "Configure NQUIRE_API_URL (HTTPS) and NQUIRE_API_TOKEN in .env\n");
    exit(1);
}

$server = @stream_socket_server('tcp://' . $listen, $errno, $error);
if (!is_resource($server)) {
    fwrite(STDERR, "Cannot listen on {$listen}: {$error} ({$errno})\n");
    exit(1);
}
stream_set_blocking($server, false);
fwrite(STDOUT, "NQuire bridge listening on tcp://{$listen}\n");

while (true) {
    $client = @stream_socket_accept($server, 1, $peer);
    if (!is_resource($client)) {
        continue;
    }
    stream_set_timeout($client, 60);
    fwrite(STDOUT, 'Connected: ' . (string)$peer . "\n");
    $buffer = '';
    try {
        while (!feof($client)) {
            $chunk = fread($client, 512);
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($client);
                if (!empty($meta['timed_out'])) {
                    break;
                }
                usleep(10000);
                continue;
            }
            $buffer .= $chunk;
            while (preg_match('/[\r\n]/', $buffer, $match, PREG_OFFSET_CAPTURE)) {
                $offset = $match[0][1];
                $barcode = substr($buffer, 0, $offset);
                $buffer = substr($buffer, $offset + 1);
                if ($barcode === '' && $buffer !== '' && $buffer[0] === "\n" && $match[0][0] === "\r") {
                    $buffer = substr($buffer, 1);
                }
                $barcode = normalizeBarcode($barcode);
                if ($barcode === '') {
                    continue;
                }
                fwrite(STDOUT, "Scan received from {$peer}\n");
                $reply = lookupPrice($apiUrl, $apiToken, $barcode);
                fwrite($client, displayFrame($reply));
            }
            if (strlen($buffer) > 512) {
                $buffer = '';
            }
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'Client error: ' . $e->getMessage() . "\n");
    } finally {
        fclose($client);
        fwrite(STDOUT, "Disconnected: {$peer}\n");
    }
}

/** Removes the optional symbology identifiers documented in the NQuire manual. */
function normalizeBarcode(string $value): string
{
    $value = trim($value, " \t\r\n\0\x0B");
    foreach (['FF', 'F', '#', 'P', 'i', '*', '%', 'c', 'r', 's', 'z', 'u', 'R', 'MF'] as $prefix) {
        if (str_starts_with($value, $prefix) && strlen($value) > strlen($prefix)) {
            return substr($value, strlen($prefix));
        }
    }
    return $value;
}

/** @return array{found:bool,error?:bool,name?:string,variant?:string,price?:string,offer_price?:string} */
function lookupPrice(string $url, string $token, string $barcode): array
{
    $body = json_encode(['barcode' => $barcode], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($body)) {
        return ['found' => false];
    }
    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'timeout' => 4,
        'ignore_errors' => true,
        'header' => "Content-Type: application/json\r\nAuthorization: Bearer {$token}\r\nConnection: close\r\n",
        'content' => $body,
    ]]);
    $response = @file_get_contents($url, false, $context);
    if (!is_string($response)) {
        fwrite(STDERR, "Price API request failed\n");
        return ['found' => false, 'error' => true];
    }
    $data = json_decode($response, true);
    if (!is_array($data) || empty($data['ok'])) {
        fwrite(STDERR, "Price API returned an invalid response\n");
        return ['found' => false, 'error' => true];
    }
    return [
        'found' => !empty($data['found']),
        'name' => (string)($data['name'] ?? ''),
        'variant' => (string)($data['variant'] ?? ''),
        'price' => (string)($data['price'] ?? ''),
        'offer_price' => (string)($data['offer_price'] ?? ''),
    ];
}

/** Builds a response using the documented NQuire ESC command set (manual, appendix C). */
function displayFrame(array $item): string
{
    $frame = "\x1b$\x1bB0";
    if (empty($item['found'])) {
        $message = !empty($item['error']) ? 'Servicio no disponible' : 'Producto no encontrado';
        return $frame . alignedText(0x31, $message);
    }

    $name = displayText((string)($item['name'] ?? ''), 25);
    $variant = displayText((string)($item['variant'] ?? ''), 25);
    $offerPrice = trim((string)($item['offer_price'] ?? ''));
    if ($offerPrice !== '') {
        $line = 0;
        $frame .= cursorLine($line++, $name);
        if ($variant !== '') {
            $frame .= cursorLine($line++, $variant);
        }
        $frame .= cursorLine($line++, displayText('PRECIO: $ ' . number_format((float)($item['price'] ?? 0), 0, ',', '.'), 25));
        $frame .= cursorLine($line, displayText('OF. EF/TR: $ ' . number_format((float)$offerPrice, 0, ',', '.'), 25));
        return $frame;
    }

    $price = '$ ' . number_format((float)($item['price'] ?? 0), 0, ',', '.');
    $frame .= alignedText(0x31, $name);
    if ($variant !== '') {
        $frame .= alignedText(0x34, $variant);
    }
    $frame .= "\x1bB1" . alignedText(0x37, displayText($price, 25));
    return $frame;
}

function alignedText(int $alignment, string $text): string
{
    return "\x1b." . chr($alignment) . $text . "\x03";
}

/** Positions the cursor on one of the five predefined display lines (manual, appendix C). */
function cursorLine(int $line, string $text): string
{
    $line = max(0, min(4, $line));
    return "\x1b'\x30" . chr(0x30 + $line) . $text;
}

function displayText(string $text, int $maxChars): string
{
    $text = preg_replace('/[\x00-\x1f\x7f]/u', ' ', trim($text)) ?? '';
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $maxChars, 'UTF-8');
    }
    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    return is_array($chars) ? implode('', array_slice($chars, 0, $maxChars)) : substr($text, 0, $maxChars);
}
