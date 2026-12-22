<?php

final class SeedState
{
    private string $path;

    public function __construct(string $path, private string $root, bool $create)
    {
        if (!preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~', $path) || preg_match('~(?:^|[\\\\/])\.\.?([\\\\/]|$)~', $path)) {
            throw new RuntimeException('Use an absolute private path for --state-dir.');
        }
        $path = rtrim($path, '/\\');
        if (!is_dir($path)) {
            $parent = realpath(dirname($path));
            if ($parent === false) {
                throw new RuntimeException('The parent of --state-dir must exist.');
            }
            $path = $parent . DIRECTORY_SEPARATOR . basename($path);
            $this->validateLocation($path);
            if ($create && !@mkdir($path, 0700)) {
                throw new RuntimeException('Could not create the private state directory.');
            }
        }
        if (is_link($path)) {
            throw new RuntimeException('The private state directory cannot be a symbolic link.');
        }
        $this->path = realpath($path) ?: $path;
        $this->validateLocation($this->path);
    }

    public function lock(bool $write): mixed
    {
        $path = $this->path . '/seeder.lock';
        // Preview and status should leave an unused directory untouched.
        if ((!$write && !file_exists($path)) || !is_dir($this->path)) {
            return null;
        }
        if (is_link($path)) {
            throw new RuntimeException('The seeder lock cannot be a symbolic link.');
        }
        $handle = @fopen($path, $write ? 'c+b' : 'rb');
        if (!$handle || !flock($handle, $write ? LOCK_EX : LOCK_SH)) {
            throw new RuntimeException('Could not lock the private state directory.');
        }
        return $handle;
    }

    public function read(): ?array
    {
        $path = $this->path . '/manifest.json';
        if (!file_exists($path) && !is_link($path)) {
            return null;
        }
        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('The manifest must be a regular file.');
        }
        $json = @file_get_contents($path);
        $manifest = $json === false ? null : json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        // Check the saved run and its phase before resuming work.
        if (!is_array($manifest) || ($manifest['version'] ?? null) !== 1
            || !in_array($manifest['phase'] ?? null, ['applying', 'ready', 'removing'], true)
            || !is_string($manifest['run'] ?? null) || !preg_match('/\A[a-f0-9]{32}\z/', $manifest['run'])
            || !is_array($manifest['files'] ?? null) || !is_array($manifest['rows'] ?? null)) {
            throw new RuntimeException('The demo manifest is invalid. Preserve it for inspection.');
        }
        foreach ($manifest['files'] as $name => $hash) {
            if (!preg_match('/\A[a-z0-9-]+\.webp\z/', (string) $name)
                || !is_string($hash) || !preg_match('/\A[a-f0-9]{64}\z/', $hash)) {
                throw new RuntimeException('The demo manifest contains an invalid media entry.');
            }
        }
        return $manifest;
    }

    public function write(array $manifest): void
    {
        $this->writeJson('manifest.json', $manifest);
    }

    public function writeAccounts(array $accounts): void
    {
        $this->writeJson('accounts.json', $accounts);
    }

    public function assertVacant(): void
    {
        foreach (new FilesystemIterator($this->path, FilesystemIterator::SKIP_DOTS) as $entry) {
            if ($entry->getFilename() !== 'seeder.lock') {
                throw new RuntimeException('Use an empty, dedicated directory for new demo state.');
            }
        }
    }

    public function credentialsPath(): string
    {
        return $this->path . '/accounts.json';
    }

    public function clear(): void
    {
        foreach (['.accounts.json.tmp', '.manifest.json.tmp', 'accounts.json', 'manifest.json'] as $name) {
            $path = $this->path . '/' . $name;
            if ((file_exists($path) || is_link($path)) && (is_link($path) || !@unlink($path))) {
                throw new RuntimeException('Could not clear private demo state. Run --remove again.');
            }
        }
    }

    private function validateLocation(string $path): void
    {
        $path = str_replace('\\', '/', $path);
        $root = str_replace('\\', '/', dirname($this->root));
        if (PHP_OS_FAMILY === 'Windows') {
            $path = strtolower($path);
            $root = strtolower($root);
        }
        // Keep demo credentials outside the web directory and Git checkouts.
        if ($path === $root || str_starts_with($path, rtrim($root, '/') . '/')) {
            throw new RuntimeException('The state directory must be outside the project and its parent web directory.');
        }
        for ($ancestor = $path; dirname($ancestor) !== $ancestor; $ancestor = dirname($ancestor)) {
            if (file_exists($ancestor . '/.git')) {
                throw new RuntimeException('The state directory cannot be inside a Git checkout.');
            }
        }
    }

    private function writeJson(string $name, array $value): void
    {
        $path = $this->path . '/' . $name;
        $temp = $this->path . '/.' . $name . '.tmp';
        if (is_link($path) || is_link($temp)) {
            throw new RuntimeException('The private state files cannot be symbolic links.');
        }
        $json = json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        if (file_exists($temp) && !@unlink($temp)) {
            throw new RuntimeException('Could not clear an interrupted private state write.');
        }
        $file = @fopen($temp, 'xb');
        if (!$file) {
            throw new RuntimeException('Could not open a temporary private state file.');
        }
        try {
            // Restrict access before writing any credentials.
            $this->restrictFile($temp);
            if (fwrite($file, $json) !== strlen($json) || !fflush($file) || !fsync($file)) {
                throw new RuntimeException('Could not durably write private demo state.');
            }
        } finally {
            fclose($file);
        }
        // Replace the old file only after the full copy is on disk.
        if (!@rename($temp, $path)) {
            throw new RuntimeException('Could not replace private demo state.');
        }
    }

    private function restrictFile(string $path): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            if (!chmod($path, 0600)) {
                throw new RuntimeException('Could not restrict a private demo state file.');
            }
            return;
        }

        // Use the Windows account ID so permissions work with localized account names.
        $system = getenv('SystemRoot') . '\\System32\\';
        $user = $this->runSystem([$system . 'whoami.exe', '/user', '/fo', 'csv', '/nh']);
        if (!preg_match('/"(S-[0-9]+(?:-[0-9]+)+)"/', $user, $match)) {
            throw new RuntimeException('Could not determine the Windows account for private demo state.');
        }
        $this->runSystem([$system . 'icacls.exe', $path, '/inheritance:r', '/grant:r', '*' . $match[1] . ':(F)']);
    }

    private function runSystem(array $arguments): string
    {
        $process = proc_open($arguments, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not set the Windows permissions for private demo state.');
        }
        $result = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException('Could not set the Windows permissions for private demo state.');
        }
        return $result;
    }
}
