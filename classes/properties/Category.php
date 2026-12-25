<?php

require_once __DIR__ . '/../LanguageText.php';

class Category
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getAll(): array
    {
        // Keep the category order the same when the language changes.
        $stmt = $this->pdo->query(
            "SELECT id, name_ar, name_en
             FROM categories
             ORDER BY id ASC"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAllWithUsage(): array
    {
        $stmt = $this->pdo->query(
            "SELECT c.id, c.name_ar, c.name_en, COUNT(p.id) AS property_count
             FROM categories c
             LEFT JOIN properties p ON p.category_id = c.id
             GROUP BY c.id
             ORDER BY c.id"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name_ar, name_en FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(string $nameAr, string $nameEn): ?string
    {
        return $this->validate($nameAr, $nameEn) ?? $this->save(
            'INSERT INTO categories (name_ar, name_en) VALUES (?, ?)',
            [$nameAr, $nameEn]
        );
    }

    public function update(int $id, string $nameAr, string $nameEn): ?string
    {
        return $this->validate($nameAr, $nameEn, $id) ?? $this->save(
            'UPDATE categories SET name_ar = ?, name_en = ? WHERE id = ?',
            [$nameAr, $nameEn, $id]
        );
    }

    public function delete(int $id): ?string
    {
        // The database itself refuses to delete a category that properties still use.
        try {
            $this->pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1451) {
                return 'category_in_use';
            }
            throw $e;
        }

        return null;
    }

    // The names in the wrong language, as field => error. When editing, an old name that did not change is allowed.
    public function languageErrors(string $nameAr, string $nameEn, int $id = 0): array
    {
        return LanguageText::errors(['name'], ['name_ar' => $nameAr, 'name_en' => $nameEn], $this->find($id));
    }

    private function validate(string $nameAr, string $nameEn, int $id = 0): ?string
    {
        foreach ([$nameAr, $nameEn] as $name) {
            if (!mb_check_encoding($name, 'UTF-8') || $name === '' || mb_strlen($name, 'UTF-8') > 80) {
                return 'category_bad_name';
            }
        }

        return $this->languageErrors($nameAr, $nameEn, $id) ? 'category_wrong_language' : null;
    }

    private function save(string $sql, array $params): ?string
    {
        try {
            $this->pdo->prepare($sql)->execute($params);
        } catch (PDOException $e) {
            // Both names are unique, so a duplicate raises 1062.
            if (($e->errorInfo[1] ?? null) === 1062) {
                return 'category_exists';
            }
            throw $e;
        }

        return null;
    }
}