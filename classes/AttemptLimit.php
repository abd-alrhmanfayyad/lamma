<?php

// Counts what one network address did lately. It slows down password guessing, fake sign-ups and photo floods.
// The counts are in one small file, so the database does not change.
class AttemptLimit
{
    // How many are allowed, and in how many seconds.
    private const LIMITS = [
        'login' => [10, 900],      // wrong passwords
        'register' => [20, 3600],  // new accounts
        'photos' => [60, 3600],    // uploaded photos
    ];
    private const LONGEST = 3600;
    // Photos stop before the disk is full, because the database needs space too.
    private const FREE_DISK_BYTES = 1024 ** 3;

    public function __construct(private string $file, private string $address)
    {
    }

    public static function forVisitor(): self
    {
        return new self(sys_get_temp_dir() . '/lamma-attempts.json', $_SERVER['REMOTE_ADDR'] ?? '');
    }

    public function isReached(string $action): bool
    {
        [$most, $seconds] = self::LIMITS[$action];
        $count = 0;
        foreach ($this->update([]) as [$name, $address, $time]) {
            $count += (int) ($name === $action && $address === $this->address && $time > time() - $seconds);
        }
        return $count >= $most;
    }

    public function add(string $action, int $times = 1): void
    {
        $this->update(array_fill(0, $times, [$action, $this->address, time()]));
    }

    public function photosAllowed(): bool
    {
        $free = disk_free_space(dirname(__DIR__) . '/uploads');
        return !$this->isReached('photos') && ($free === false || $free > self::FREE_DISK_BYTES);
    }

    // Adds the new entries, forgets the old ones and returns the rest.
    private function update(array $new): array
    {
        $file = fopen($this->file, 'c+');
        if (!$file) {
            // PHP logs the reason. The site must keep working without the counts.
            return [];
        }
        // Two requests at once must not overwrite each other. Closing the file also unlocks it.
        flock($file, LOCK_EX);
        $entries = json_decode(stream_get_contents($file), true) ?: [];
        $entries = array_filter($entries, static fn (array $entry): bool => $entry[2] > time() - self::LONGEST);
        $entries = [...array_values($entries), ...$new];
        ftruncate($file, 0);
        rewind($file);
        fwrite($file, json_encode($entries));
        fclose($file);
        return $entries;
    }
}
