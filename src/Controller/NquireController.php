<?php
declare(strict_types=1);

namespace Perfushopping\Web\Controller;

use Perfushopping\Web\Infra\Db;
use Perfushopping\Web\Support\Env;
use Perfushopping\Web\Support\Response;
use Perfushopping\Web\Support\Barcode;

final class NquireController
{
    public function price(array $params): void
    {
        $token = Env::get('NQUIRE_API_TOKEN', '');
        $provided = $this->bearerToken();
        if ($token === '' || $provided === '' || !hash_equals($token, $provided)) {
            Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
            return;
        }

        $raw = file_get_contents('php://input');
        $payload = is_string($raw) ? json_decode($raw, true) : null;
        $barcode = is_array($payload) ? trim((string)($payload['barcode'] ?? '')) : '';
        if ($barcode === '' || strlen($barcode) > 128 || preg_match('/[\x00-\x1f\x7f]/', $barcode)) {
            Response::json(['ok' => false, 'error' => 'Invalid barcode'], 400);
            return;
        }

        try {
            $product = $this->findByBarcode($barcode);
        } catch (\Throwable $e) {
            error_log('NQuire lookup failed: ' . $e->getMessage());
            Response::json(['ok' => false, 'error' => 'Lookup unavailable'], 503);
            return;
        }

        if ($product === null) {
            Response::json(['ok' => true, 'found' => false], 200);
            return;
        }

        $name = trim((string)$product['produ']);
        $variant = trim((string)($product['nomgusto'] ?? ''));
        $netPrice = (float)$product['precio'];
        $price = $netPrice * (1 + (float)($product['tiva'] ?? 0) / 100);
        $offerPrice = null;
        try {
            $promoRepo = new \Perfushopping\Web\Repo\PosProductPromoRepo();
            $promoRepo->ensureTables();
            $offer = $promoRepo->ofertasActivas([(int)$product['idprodu']])[(int)$product['idprodu']] ?? null;
            $offerCents = (int)($offer['precio_final_cents'] ?? 0);
            if ($offerCents > 0 && $offerCents < (int)round($price * 100)) {
                $offerPrice = number_format($offerCents / 100, 2, '.', '');
            }
        } catch (\Throwable $e) {
            error_log('NQuire offer lookup failed: ' . $e->getMessage());
        }
        Response::json([
            'ok' => true,
            'found' => true,
            'name' => $name,
            'variant' => $variant,
            'price' => number_format($price, 2, '.', ''),
            'offer_price' => $offerPrice,
        ]);
    }

    /** @return array<string,mixed>|null */
    private function findByBarcode(string $barcode): ?array
    {
        $pdo = Db::pdo();
        $variant = $pdo->prepare(<<<'SQL'
            SELECT p.idprodu, p.produ, p.precio, i.tiva, g.nomgusto
            FROM gustos g
            INNER JOIN producto p ON p.idprodu = g.idprodu
            LEFT JOIN ivaprodu i ON i.codivaprodu = p.iva
            WHERE CAST(TRIM(g.codscan) AS CHAR) = :barcode
            ORDER BY g.idcodgusto ASC
            LIMIT 1
        SQL);
        $variant->execute([':barcode' => $barcode]);
        $row = $variant->fetch();
        if (is_array($row)) {
            return $row;
        }

        $column = $pdo->query("SHOW COLUMNS FROM producto LIKE 'codbarra'")->fetch();
        if (!$column) {
            return $this->findGeneratedVariantBarcode($pdo, $barcode);
        }
        $product = $pdo->prepare(<<<'SQL'
            SELECT p.idprodu, p.produ, p.precio, i.tiva, '' AS nomgusto
            FROM producto p
            LEFT JOIN ivaprodu i ON i.codivaprodu = p.iva
            WHERE CAST(p.codbarra AS CHAR) = :barcode
            LIMIT 1
        SQL);
        $product->execute([':barcode' => $barcode]);
        $row = $product->fetch();
        return is_array($row) ? $row : $this->findGeneratedVariantBarcode($pdo, $barcode);
    }

    /** Resolves legacy EAN-13 labels generated from gustos.idcodgusto when codscan isn't EAN-13. */
    private function findGeneratedVariantBarcode(\PDO $pdo, string $barcode): ?array
    {
        if (strlen($barcode) !== 13 || !ctype_digit($barcode)) {
            return null;
        }

        $digits = substr($barcode, 0, 12);
        $candidateIds = [];
        for ($length = 1; $length <= strlen($digits); $length++) {
            $candidate = substr($digits, -$length);
            if ($candidate === '' || $candidate[0] === '0') {
                continue;
            }
            $id = (int)$candidate;
            if ($id > 0 && $id <= 4294967295 && Barcode::ean13($id) === $barcode) {
                $candidateIds[$id] = $id;
            }
        }
        if (!$candidateIds) {
            return null;
        }

        $ids = array_values($candidateIds);
        $st = $pdo->prepare('
            SELECT p.idprodu, p.produ, p.precio, i.tiva, g.nomgusto
            FROM gustos g
            INNER JOIN producto p ON p.idprodu = g.idprodu
            LEFT JOIN ivaprodu i ON i.codivaprodu = p.iva
            WHERE g.idcodgusto IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
            ORDER BY g.idcodgusto ASC
            LIMIT 1
        ');
        $st->execute($ids);
        $row = $st->fetch();
        return is_array($row) ? $row : null;
    }

    private function bearerToken(): string
    {
        $authorization = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
            return trim($matches[1]);
        }
        return '';
    }
}
