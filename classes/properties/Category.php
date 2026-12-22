<?php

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
}