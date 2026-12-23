<?php
declare(strict_types=1);

namespace Perfushopping\Web\Repo;

use Perfushopping\Web\Infra\Db;

final class DepositoRepo
{
    private const REFERENCE_COLUMNS = [
        'stock' => ['iddepo'],
        'stockcab' => ['iddepoh', 'iddepod'],
        'factura_compra' => ['iddepo'],
        'admin_sucursales' => ['iddepo'],
        'stock_ajustes_autorizacion' => ['iddepodesde', 'iddepohasta'],
    ];

    public function findAll(): array
    {
        return Db::pdo()->query('SELECT iddepo, nomdepo, idsucemp, marca, usaclave FROM deposito ORDER BY nomdepo ASC, iddepo ASC')->fetchAll();
    }

    public function create(string $nombre, ?int $idsucemp, int $marca, int $usaclave): int
    {
        $st = Db::pdo()->prepare('INSERT INTO deposito (nomdepo, idsucemp, marca, usaclave) VALUES (:nombre, :sucursal, :marca, :clave)');
        $st->execute([
            ':nombre' => $nombre,
            ':sucursal' => $idsucemp,
            ':marca' => $marca,
            ':clave' => $usaclave,
        ]);
        return (int)Db::pdo()->lastInsertId();
    }

    public function update(int $id, string $nombre, ?int $idsucemp, int $marca, int $usaclave): void
    {
        $st = Db::pdo()->prepare('UPDATE deposito SET nomdepo = :nombre, idsucemp = :sucursal, marca = :marca, usaclave = :clave WHERE iddepo = :id LIMIT 1');
        $st->execute([
            ':nombre' => $nombre,
            ':sucursal' => $idsucemp,
            ':marca' => $marca,
            ':clave' => $usaclave,
            ':id' => $id,
        ]);
        if ($st->rowCount() === 0 && !$this->findById($id)) {
            throw new \RuntimeException('No se encontró el depósito.');
        }
    }

    public function delete(int $id): void
    {
        if (!$this->findById($id)) {
            throw new \RuntimeException('No se encontró el depósito.');
        }
        $references = $this->references($id);
        if ($references) {
            throw new \RuntimeException('No se puede eliminar: el depósito tiene registros asociados (' . implode(', ', $references) . ').');
        }
        Db::pdo()->prepare('DELETE FROM deposito WHERE iddepo = :id LIMIT 1')->execute([':id' => $id]);
    }

    /** @return array<string,mixed>|null */
    private function findById(int $id): ?array
    {
        $st = Db::pdo()->prepare('SELECT iddepo FROM deposito WHERE iddepo = :id LIMIT 1');
        $st->execute([':id' => $id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    /** @return string[] */
    private function references(int $id): array
    {
        $pdo = Db::pdo();
        $checkColumn = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
        $references = [];
        foreach (self::REFERENCE_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $checkColumn->execute([':table' => $table, ':column' => $column]);
                if ((int)$checkColumn->fetchColumn() === 0) {
                    continue;
                }
                $st = $pdo->prepare('SELECT 1 FROM `' . $table . '` WHERE `' . $column . '` = :id LIMIT 1');
                $st->execute([':id' => $id]);
                if ($st->fetchColumn() !== false) {
                    $references[] = $table . '.' . $column;
                }
            }
        }
        return array_values(array_unique($references));
    }
}
