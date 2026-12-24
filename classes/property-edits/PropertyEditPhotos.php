<?php

require_once __DIR__ . '/../properties/UploadedPhoto.php';

class PropertyEditPhotos
{
    private string $directory;

    public static function forProject(PDO $pdo): self
    {
        // The default on XAMPP sits beside htdocs, outside the web server's document root.
        $directory = getenv('LAMMA_EDIT_PHOTOS_DIR') ?: dirname(__DIR__, 4) . '/lamma-private/property-edits';
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Private property photo directory is unavailable.');
        }
        return new self($pdo, $directory);
    }

    // Supply a dedicated, non-web-accessible directory, never the public uploads folder.
    public function __construct(private PDO $pdo, string $privateDirectory)
    {
        $directory = realpath($privateDirectory);
        if ($directory === false || !is_dir($directory)) {
            throw new RuntimeException('Private photo storage is unavailable.');
        }
        $this->directory = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        foreach ([dirname(__DIR__, 2), $_SERVER['DOCUMENT_ROOT'] ?? ''] as $root) {
            if ($root === '') {
                continue;
            }
            $root = realpath($root);
            if ($root === false || str_starts_with(strtolower($this->directory), strtolower(rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))) {
                throw new RuntimeException('Photo storage must be outside the web root.');
            }
        }
    }

    // Accept a PHP upload temporary path, never a client-provided name or storage key.
    public function stage(int $propertyId, int $ownerId, string $tmp): ?int
    {
        if (!is_uploaded_file($tmp) || !filesize($tmp) || filesize($tmp) > 5 * 1024 * 1024) {
            return null;
        }
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        // Check that the image header agrees with the detected file type.
        if (!isset($extensions[$mime]) || (@getimagesize($tmp)['mime'] ?? null) !== $mime) {
            return null;
        }
        if (!UploadedPhoto::clean($tmp, $mime)) {
            return null;
        }
        $size = filesize($tmp);

        $key = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        $path = $this->directory . $key;
        $moved = false;
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                "SELECT id FROM properties WHERE id = ? AND owner_id = ? AND approval_status = 'approved' FOR UPDATE"
            );
            $stmt->execute([$propertyId, $ownerId]);
            if (!$stmt->fetchColumn()) {
                $this->pdo->rollBack();
                return null;
            }

            // Unsubmitted uploads expire even if the host abandons the form.
            $stmt = $this->pdo->prepare(
                'INSERT INTO property_edit_uploads (property_id, owner_id, storage_key, mime_type, size_bytes, expires_at)
                 VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))'
            );
            $stmt->execute([$propertyId, $ownerId, $key, $mime, $size]);
            $id = (int) $this->pdo->lastInsertId();
            $moved = move_uploaded_file($tmp, $path);
            if (!$moved) {
                throw new RuntimeException('Could not store the proposed photo.');
            }
            $this->pdo->commit();
            return $id;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($moved && !@unlink($path)) {
                error_log('Could not remove a failed property edit upload.');
            }
            throw $error;
        }
    }

    // The caller supplies the authenticated user ID. Only an attached photo is visible to reviewers.
    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT f.storage_key, f.mime_type, f.size_bytes
             FROM property_edit_uploads f
             JOIN properties p ON p.id = f.property_id AND p.owner_id = f.owner_id
             JOIN users u ON u.id = ?
             LEFT JOIN property_edit_requests r ON r.id = f.request_id
                 AND r.property_id = f.property_id AND r.owner_id = f.owner_id
             WHERE f.id = ? AND p.approval_status = 'approved'
               AND ((f.request_id IS NULL AND f.expires_at > NOW() AND u.id = f.owner_id)
                 OR (r.status = 'pending' AND f.expires_at IS NULL AND (u.id = f.owner_id OR u.role = 'admin')))"
        );
        $stmt->execute([$userId, $id]);
        $file = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$file) {
            return null;
        }
        $path = $this->path($file['storage_key']);
        return is_file($path) ? ['path' => $path, 'mime' => $file['mime_type'], 'size' => (int) $file['size_bytes']] : null;
    }

    // Run after the request transaction. Keep failed deletions eligible for retry.
    public function cleanExpired(): int
    {
        $this->pdo->beginTransaction();
        try {
            $rows = $this->pdo->query(
                'SELECT id, storage_key FROM property_edit_uploads WHERE expires_at <= NOW()
                 ORDER BY expires_at, id LIMIT 50 FOR UPDATE'
            )->fetchAll(PDO::FETCH_ASSOC);
            $delete = $this->pdo->prepare('DELETE FROM property_edit_uploads WHERE id = ?');
            $count = 0;
            foreach ($rows as $row) {
                $path = $this->path($row['storage_key']);
                if (is_file($path) && !@unlink($path)) {
                    error_log('Could not remove expired property edit photo ' . $row['id']);
                    continue;
                }
                $delete->execute([$row['id']]);
                $count++;
            }
            $this->pdo->commit();
            return $count;
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    private function path(string $key): string
    {
        if (!preg_match('~^[a-f0-9]{32}\.(jpg|png|webp)$~D', $key) || is_link($this->directory . $key)) {
            throw new RuntimeException('Invalid private photo key.');
        }
        return $this->directory . $key;
    }
}
