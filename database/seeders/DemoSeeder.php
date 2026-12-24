<?php

require_once __DIR__ . '/../../classes/properties/Property.php';
require_once __DIR__ . '/SeedFixtures.php';
require_once __DIR__ . '/SeedState.php';

final class DemoSeeder
{
    private const OWNED_ID_TABLES = ['users', 'properties', 'booking_options', 'property_images', 'reservations', 'payments', 'property_reviews'];

    public function __construct(private PDO $pdo, private SeedState $state, private string $root, private array $target)
    {
    }

    public function preview(): void
    {
        $fixtures = $this->fixtures();
        $this->printPlan($fixtures);
        echo $this->manifest() === null ? "No manifest at this location.\n" : "A demo manifest already exists here.\n";
    }

    public function status(): void
    {
        $manifest = $this->manifest();
        if ($manifest === null) {
            echo "No demo manifest at this location.\n";
            return;
        }
        printf("Demo %s (%s): %s\n", $manifest['run'], $manifest['phase'], $this->presence($manifest));
        foreach ($manifest['rows'] as $table => $rows) {
            printf("  %s: %d recorded\n", $table, count($rows));
        }
        printf("  media: %d on disk / %d recorded\n", count($this->checkMedia($manifest)), count($manifest['files']));
        if (is_file($this->state->credentialsPath())) {
            echo 'Demo credentials: ' . $this->state->credentialsPath() . PHP_EOL;
        }
    }

    public function apply(): void
    {
        $this->requireRegistry();
        $manifest = $this->manifest();
        if ($manifest !== null) {
            $presence = $this->presence($manifest);
            // The database may have committed just before the previous run stopped.
            if ($manifest['phase'] !== 'removing' && $presence === 'present') {
                if ($manifest['phase'] === 'applying') {
                    $manifest['phase'] = 'ready';
                    $this->state->write($manifest);
                }
                echo 'Demo already applied. Credentials: ' . $this->state->credentialsPath() . PHP_EOL;
                return;
            }
            if ($manifest['phase'] !== 'applying' || $presence !== 'absent') {
                throw new RuntimeException('The existing demo manifest needs inspection with --status or recovery with --remove.');
            }
            $this->clearRun($manifest);
        }

        $this->state->assertVacant();
        $fixtures = $this->fixtures();
        $accounts = [];
        foreach ($fixtures->users as $key => $user) {
            $accounts[$key] = ['name' => $user['name'], 'kind' => $user['kind'], 'email' => SeedFixtures::email($key),
                'password' => 'Lm!7-' . bin2hex(random_bytes(16))];
        }
        $emails = array_column($accounts, 'email');
        if ($this->rows('SELECT 1 FROM users WHERE email IN (' . $this->marks($emails) . ') LIMIT 1', $emails)) {
            throw new RuntimeException('A reserved demo account already exists. Locate its original manifest before continuing.');
        }
        $manifest = ['version' => 1, 'phase' => 'applying', 'target' => $this->target, 'run' => bin2hex(random_bytes(16)),
            'files' => array_map(static fn (array $file): string => $file['hash'], $fixtures->media), 'rows' => []];
        $this->state->write($manifest);
        $commitStarted = false;
        try {
            $this->state->writeAccounts($accounts);
            $this->copyMedia($manifest, $fixtures->media);
            $this->pdo->beginTransaction();
            $manifest['rows'] = $this->seed($fixtures, $accounts, $manifest['run']);
            // Save the new IDs before committing so a retry can identify these rows.
            $this->state->write($manifest);
            $commitStarted = true;
            $this->pdo->commit();
            $manifest['phase'] = 'ready';
            $this->state->write($manifest);
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            // Once commit starts, keep the files until we know what reached the database.
            if (!$commitStarted) {
                $this->clearRun($manifest);
            }
            throw $error;
        }
        $this->printPlan($fixtures);
        echo 'Demo applied. Credentials: ' . $this->state->credentialsPath() . PHP_EOL;
    }

    public function remove(): void
    {
        $manifest = $this->manifest();
        if ($manifest === null) {
            echo "No demo manifest to remove.\n";
            return;
        }
        $this->requireRegistry();
        $presence = $this->presence($manifest);
        if ($presence === 'absent' && $manifest['phase'] !== 'ready') {
            $this->clearRun($manifest);
            echo "Cleared interrupted demo state.\n";
            return;
        }
        if ($presence !== 'present') {
            throw new RuntimeException('The manifest and database disagree. Demo removal is blocked.');
        }
        $this->checkMedia($manifest);
        $rows = $manifest['rows'];
        $this->pdo->beginTransaction();
        try {
            $this->assertRemovalScope($manifest);
            $manifest['phase'] = 'removing';
            $this->state->write($manifest);
            // Let the snapshot trigger recognize bookings from this run only.
            $this->execute('SET @lamma_demo_cleanup_run = ?', [$manifest['run']]);
            $this->deleteIds('property_reviews', 'id', $rows['property_reviews']);
            $this->deleteIds('payments', 'id', $rows['payments']);
            $this->deleteIds('reservation_property_snapshots', 'reservation_id', $rows['reservations']);
            $this->deleteIds('reservations', 'id', $rows['reservations']);
            $this->deletePairs('favorites', ['user_id', 'property_id'], $rows['favorites']);
            $this->deletePairs('property_amenities', ['property_id', 'amenity_id'], $rows['property_amenities']);
            $this->deleteIds('property_images', 'id', $rows['property_images']);
            $this->deleteIds('booking_options', 'id', $rows['booking_options']);
            $this->deleteIds('properties', 'id', $rows['properties']);
            $this->deleteIds('users', 'id', $rows['users']);
            $this->pdo->commit();
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->pdo->exec('SET @lamma_demo_cleanup_run = NULL');
        }
        $this->clearRun($manifest);
        echo "Demo data, media, and credentials removed.\n";
    }

    private function seed(SeedFixtures $fixtures, array $accounts, string $run): array
    {
        $rows = array_fill_keys([...self::OWNED_ID_TABLES, 'property_amenities', 'favorites'], []);
        foreach ($accounts as $key => $account) {
            $rows['users'][$key] = $this->insert('users', [
                'name' => $account['name'], 'email' => $account['email'], 'password_hash' => password_hash($account['password'], PASSWORD_DEFAULT),
                'role' => 'user', 'can_list_properties' => (int) ($account['kind'] === 'host'),
            ]);
        }
        $options = [];
        foreach ($fixtures->properties as $key => $place) {
            $columns = array_flip(['category_id', 'name_ar', 'name_en', 'description_ar', 'description_en', 'city_ar',
                'city_en', 'address_ar', 'address_en', 'latitude', 'longitude', 'capacity', 'booking_window_days',
                'deposit_percentage']);
            $id = $this->insert('properties', array_intersect_key($place, $columns) + [
                'owner_id' => $rows['users'][$place['host']], 'approval_status' => 'approved', 'is_active' => 1,
            ]);
            $rows['properties'][$key] = $id;
            foreach ($place['options'] as $type => $option) {
                $optionId = $this->insert('booking_options', $option + ['property_id' => $id]);
                $rows['booking_options'][] = $options[$key][$type] = $optionId;
            }
            foreach ($place['amenity_ids'] as $amenity) {
                $this->execute('INSERT INTO property_amenities (property_id, amenity_id) VALUES (?, ?)', [$id, $amenity]);
                $rows['property_amenities'][] = [$id, $amenity];
            }
            foreach ($place['photos'] as $index => $name) {
                $rows['property_images'][] = $this->insert('property_images', [
                    'property_id' => $id, 'image_path' => $this->mediaPath($run, $name), 'is_main' => (int) ($index === 0),
                ]);
            }
        }

        $now = Property::bookingClock();
        $utc = new DateTimeZone('UTC');
        foreach ($fixtures->bookings as $key => $booking) {
            $place = $fixtures->properties[$booking['property']];
            $price = $place['options'][$booking['type']]['price'];
            $deposit = $this->execute('SELECT ROUND(CAST(? AS DECIMAL(10,3)) * CAST(? AS DECIMAL(5,2)) / 100, 3)',
                [$price, $place['deposit_percentage']])->fetchColumn();
            $guest = $booking['guest'] === null ? null : $rows['users'][$booking['guest']];
            $host = $rows['users'][$place['host']];
            // Ongoing stays are confirmed bookings already in progress.
            $status = $booking['status'] === 'ongoing' ? 'confirmed' : $booking['status'];
            $cancelled = $status === 'cancelled';
            $payment = $booking['payment'];
            $created = $booking['created'];
            $id = $this->insert('reservations', [
                'user_id' => $guest, 'booking_option_id' => $options[$booking['property']][$booking['type']],
                'start_datetime' => $booking['start'], 'end_datetime' => $booking['end'], 'guests_count' => $booking['guests'],
                'total_price' => $price, 'deposit_amount' => $deposit, 'payment_type' => $status === 'pending' ? 'deposit' : $payment,
                'status' => $status, 'expires_at' => $booking['expires'], 'created_at' => $created->setTimezone($utc)->format('Y-m-d H:i:s'),
                'booking_source' => $guest === null ? 'manual' : 'online', 'manual_guest_name' => $booking['manual_name'] ?? null,
                'completed_at' => $status === 'completed' ? $booking['end'] : null, 'cancelled_by_host_id' => $cancelled ? $host : null,
                'cancelled_at' => $cancelled ? $created->modify('+1 hour')->format('Y-m-d H:i:s') : null,
                'cancellation_reason' => $cancelled ? 'guest_request' : null,
            ]);
            $rows['reservations'][$key] = $id;
            $this->execute('INSERT INTO demo_seed_reservations (reservation_id, run_id) VALUES (?, ?)', [$id, $run]);
            if ($payment !== 'none' && !in_array($status, ['pending', 'expired', 'cancelled'], true)) {
                $rows['payments'][] = $this->insert('payments', [
                    'reservation_id' => $id, 'amount' => $payment === 'full' ? $price : $deposit, 'currency' => 'JOD',
                    'payment_method' => 'mock', 'transaction_id' => sprintf('demo-%s-%d', $run, $id), 'payment_status' => 'paid',
                    'paid_at' => $created->modify('+5 minutes')->format('Y-m-d H:i:s'), 'recorded_by_host_id' => $guest === null ? $host : null,
                ]);
            }
            if (isset($fixtures->reviews[$key])) {
                $review = $fixtures->reviews[$key];
                // Never date a review in the future, even if the stay just ended.
                $reviewTime = min((new DateTimeImmutable($booking['end'], $now->getTimezone()))->modify('+2 hours'), $now)
                    ->setTimezone($utc)->format('Y-m-d H:i:s.u');
                $rows['property_reviews'][] = $this->insert('property_reviews', [
                    'reservation_id' => $id, 'property_id' => $rows['properties'][$booking['property']], 'user_id' => $guest,
                    'stars' => $review['stars'], 'comment' => $review['comment'], 'created_at' => $reviewTime, 'updated_at' => $reviewTime,
                ]);
            }
        }
        foreach ($fixtures->favorites as $favorite) {
            $pair = [$rows['users'][$favorite['guest']], $rows['properties'][$favorite['property']]];
            $this->execute('INSERT INTO favorites (user_id, property_id) VALUES (?, ?)', $pair);
            $rows['favorites'][] = $pair;
        }
        if (count($this->rows('SELECT reservation_id FROM reservation_property_snapshots WHERE reservation_id IN ('
            . $this->marks($rows['reservations']) . ')', array_values($rows['reservations']))) !== count($rows['reservations'])) {
            throw new RuntimeException('The reservation snapshot trigger did not capture every demo stay.');
        }
        return $rows;
    }

    private function fixtures(): SeedFixtures
    {
        return new SeedFixtures($this->pdo, __DIR__ . '/data', Property::bookingClock());
    }

    private function printPlan(SeedFixtures $fixtures): void
    {
        printf("25 accounts (5 hosts, 20 guests), %d listings, %d photos, %d stays, %d ratings and %d favorites.\n",
            count($fixtures->properties), count($fixtures->media), count($fixtures->bookings), count($fixtures->reviews), count($fixtures->favorites));
    }

    private function manifest(): ?array
    {
        $manifest = $this->state->read();
        if ($manifest === null) {
            return null;
        }
        // A manifest belongs to one database and one project directory.
        if (($manifest['target'] ?? null) !== $this->target) {
            throw new RuntimeException('This state directory belongs to a different database or checkout.');
        }
        if ($manifest['rows'] !== []) {
            $shape = [...self::OWNED_ID_TABLES, 'property_amenities', 'favorites'];
            if (array_keys($manifest['rows']) !== $shape || count($manifest['rows']['users']) !== 25) {
                throw new RuntimeException('The demo manifest has an incomplete row inventory.');
            }
            foreach ($manifest['rows'] as $table => $items) {
                foreach ($items as $key => $item) {
                    $valid = in_array($table, ['property_amenities', 'favorites'], true)
                        ? is_array($item) && array_keys($item) === [0, 1] && count(array_filter($item, static fn ($id) => is_int($id) && $id > 0)) === 2
                        : is_int($item) && $item > 0;
                    if (!$valid) {
                        throw new RuntimeException('The demo manifest has an invalid row identity.');
                    }
                    if ($table === 'users') {
                        SeedFixtures::email((string) $key);
                    }
                }
            }
        }
        return $manifest;
    }

    private function presence(array $manifest): string
    {
        if (!$manifest['rows']) {
            return 'absent';
        }
        $remaining = 0;
        foreach (self::OWNED_ID_TABLES as $table) {
            $ids = $manifest['rows'][$table];
            if ($ids) {
                $remaining += (int) $this->execute("SELECT COUNT(*) FROM $table WHERE id IN ({$this->marks($ids)})", array_values($ids))->fetchColumn();
            }
        }
        if ($remaining === 0) {
            return 'absent';
        }
        // Guests can remove favorites, so identify the run by its users and registered bookings.
        $users = $this->matchingUsers($manifest['rows']['users']);
        $registrations = (int) $this->execute('SELECT COUNT(*) FROM demo_seed_reservations WHERE run_id = ?', [$manifest['run']])->fetchColumn();
        return $users === count($manifest['rows']['users']) && $registrations === count($manifest['rows']['reservations']) ? 'present' : 'partial';
    }

    private function matchingUsers(array $users): int
    {
        $match = 0;
        $byId = array_flip($users);
        foreach ($this->rows('SELECT id, email FROM users WHERE id IN (' . $this->marks($users) . ')', array_values($users)) as $row) {
            $match += (int) ($row['email'] === SeedFixtures::email($byId[$row['id']]));
        }
        return $match;
    }

    private function assertRemovalScope(array $manifest): void
    {
        $rows = $manifest['rows'];
        // Lock the rows while checking what depends on them.
        foreach (['users', 'properties', 'booking_options', 'reservations', 'payments'] as $table) {
            $ids = array_values($rows[$table]);
            if ($ids) {
                $this->rows("SELECT id FROM $table WHERE id IN ({$this->marks($ids)}) FOR UPDATE", $ids);
            }
        }
        if ($this->matchingUsers($rows['users']) !== count($rows['users'])) {
            throw new RuntimeException('At least one demo account identity changed. Demo removal is blocked.');
        }
        $dependencies = [
            'properties' => ['owner_id' => 'users'],
            'booking_options' => ['property_id' => 'properties'],
            'reservations' => ['user_id' => 'users', 'booking_option_id' => 'booking_options', 'cancelled_by_host_id' => 'users'],
            'payments' => ['reservation_id' => 'reservations', 'recorded_by_host_id' => 'users'],
            'property_reviews' => ['reservation_id' => 'reservations', 'property_id' => 'properties', 'user_id' => 'users'],
            'property_images' => ['property_id' => 'properties'],
            'property_amenities' => ['property_id' => 'properties'],
            'favorites' => ['user_id' => 'users', 'property_id' => 'properties'],
            'favorite_price_alerts' => ['user_id' => 'users', 'property_id' => 'properties'],
            'blocked_dates' => ['property_id' => 'properties'],
            'property_weekly_closures' => ['property_id' => 'properties'],
            'property_edit_requests' => ['owner_id' => 'users', 'property_id' => 'properties'],
            'property_edit_decisions' => ['actor_id' => 'users'],
            'property_edit_uploads' => ['owner_id' => 'users', 'property_id' => 'properties'],
            'payment_adjustments' => ['reservation_id' => 'reservations', 'payment_id' => 'payments', 'recorded_by_host_id' => 'users'],
            'sandbox_checkouts' => ['reservation_id' => 'reservations'],
            'notifications' => ['user_id' => 'users'],
            'reservation_property_snapshots' => ['reservation_id' => 'reservations'],
            'demo_seed_reservations' => ['reservation_id' => 'reservations'],
        ];
        $trackedTables = [...self::OWNED_ID_TABLES, 'favorites', 'property_amenities', 'reservation_property_snapshots', 'demo_seed_reservations'];
        // Stop if a new foreign key could affect data outside this run.
        $references = $this->rows('SELECT DISTINCT TABLE_SCHEMA, TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IN (' . $this->marks($trackedTables) . ')', $trackedTables);
        foreach ($references as $reference) {
            $favoriteAlert = $reference['TABLE_NAME'] === 'favorite_price_alerts' && $reference['REFERENCED_TABLE_NAME'] === 'favorites'
                && in_array($reference['COLUMN_NAME'], ['user_id', 'property_id'], true);
            if ($reference['TABLE_SCHEMA'] !== $this->target['database'] || (!$favoriteAlert
                && ($dependencies[$reference['TABLE_NAME']][$reference['COLUMN_NAME']] ?? null) !== $reference['REFERENCED_TABLE_NAME'])) {
                throw new RuntimeException('An unrecognized database dependency blocks safe demo removal.');
            }
        }
        foreach ($dependencies as $table => $relations) {
            $checks = [];
            $values = [];
            foreach ($relations as $column => $parent) {
                $ids = array_values($rows[$parent]);
                if ($ids) {
                    $checks[] = "$column IN ({$this->marks($ids)})";
                    array_push($values, ...$ids);
                }
            }
            if ($table === 'property_images') {
                $paths = array_map(fn (string $name): string => $this->mediaPath($manifest['run'], $name), array_keys($manifest['files']));
                $checks[] = 'image_path IN (' . $this->marks($paths) . ')';
                array_push($values, ...$paths);
            }
            if ($checks) {
                $this->assertTracked($table, implode(' OR ', $checks), $values, $manifest);
            }
        }
        $registrations = $this->rows('SELECT reservation_id, run_id FROM demo_seed_reservations WHERE run_id = ? FOR UPDATE', [$manifest['run']]);
        if (count($registrations) !== count($rows['reservations'])
            || array_diff(array_values($rows['reservations']), array_column($registrations, 'reservation_id'))) {
            throw new RuntimeException('The reservation registry no longer matches the demo manifest.');
        }
        // A tracked row may now belong to someone outside the demo.
        foreach (['properties' => ['owner_id' => 'users'], 'booking_options' => ['property_id' => 'properties'],
            'property_images' => ['property_id' => 'properties'], 'reservations' => ['booking_option_id' => 'booking_options', 'user_id' => 'users'],
            'payments' => ['reservation_id' => 'reservations'], 'property_reviews' => ['reservation_id' => 'reservations',
                'user_id' => 'users', 'property_id' => 'properties']] as $table => $relations) {
            if (!$rows[$table]) {
                continue;
            }
            $columns = implode(', ', array_keys($relations));
            foreach ($this->rows("SELECT $columns FROM $table WHERE id IN ({$this->marks($rows[$table])}) FOR UPDATE", array_values($rows[$table])) as $record) {
                foreach ($relations as $column => $parent) {
                    if (($table === 'reservations' && $column === 'user_id' && $record[$column] === null)
                        || in_array((int) $record[$column], $rows[$parent], true)) {
                        continue;
                    }
                    throw new RuntimeException("A demo record in $table now belongs to data outside this seed. Demo removal is blocked.");
                }
            }
        }
    }

    private function assertTracked(string $table, string $condition, array $values, array $manifest): void
    {
        $rows = $manifest['rows'];
        $owned = $rows[$table] ?? [];
        $fields = match ($table) {
            'favorites' => 'user_id, property_id',
            'property_amenities' => 'property_id, amenity_id',
            'reservation_property_snapshots' => 'reservation_id',
            'demo_seed_reservations' => 'reservation_id, run_id',
            default => isset($rows[$table]) ? 'id' : '1',
        };
        foreach ($this->rows("SELECT $fields FROM $table WHERE $condition FOR UPDATE", $values) as $match) {
            $tracked = match ($table) {
                'favorites' => in_array([(int) $match['user_id'], (int) $match['property_id']], $owned, true),
                'property_amenities' => in_array([(int) $match['property_id'], (int) $match['amenity_id']], $owned, true),
                'reservation_property_snapshots' => in_array((int) $match['reservation_id'], $rows['reservations'], true),
                'demo_seed_reservations' => $match['run_id'] === $manifest['run'] && in_array((int) $match['reservation_id'], $rows['reservations'], true),
                default => isset($match['id']) && in_array((int) $match['id'], $owned, true),
            };
            if (!$tracked) {
                throw new RuntimeException("Additional data in $table references this demo. Demo removal is blocked.");
            }
        }
    }

    private function requireRegistry(): void
    {
        // Check the trigger body before relying on its deletion rules.
        $guard = $this->execute("SELECT REGEXP_REPLACE(TRIM(ACTION_STATEMENT), '[[:space:]]+', ' ')
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'reservation_property_no_delete'
            AND EVENT_OBJECT_TABLE = 'reservation_property_snapshots' AND ACTION_TIMING = 'BEFORE' AND EVENT_MANIPULATION = 'DELETE'")->fetchColumn();
        if ($guard !== "BEGIN IF NOT EXISTS (SELECT 1 FROM demo_seed_reservations WHERE reservation_id = OLD.reservation_id AND run_id = @lamma_demo_cleanup_run) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reservation property snapshots are immutable'; END IF; END") {
            throw new RuntimeException('Install the reviewed reservation-cleanup.sql migration before applying or removing demo data.');
        }
        $this->pdo->query('SELECT reservation_id FROM demo_seed_reservations LIMIT 0');
    }

    private function mediaPath(string $run, string $name = ''): string
    {
        return 'uploads/demo-' . $run . ($name !== '' ? '/' . $name : '');
    }

    private function mediaDirectory(string $run): string
    {
        $base = $this->root . '/uploads';
        if (!is_dir($base) || is_link($base)) {
            throw new RuntimeException('The project uploads directory must be a real directory.');
        }
        $directory = $this->root . '/' . $this->mediaPath($run);
        if (is_link($directory) || (file_exists($directory) && !is_dir($directory))) {
            throw new RuntimeException('The demo upload path is not a regular directory.');
        }
        return $directory;
    }

    private function copyMedia(array $manifest, array $media): void
    {
        $directory = $this->mediaDirectory($manifest['run']);
        if (!@mkdir($directory, 0755)) {
            throw new RuntimeException('Could not create a new demo-only upload directory.');
        }
        foreach ($media as $name => $file) {
            // Verify the copy before publishing the image under its final name.
            $stage = "$directory/$name.part";
            if (!@copy($file['source'], $stage) || hash_file('sha256', $stage) !== $file['hash'] || !@rename($stage, "$directory/$name")) {
                throw new RuntimeException('A seed image could not be published.');
            }
        }
    }

    private function checkMedia(array $manifest): array
    {
        $directory = $this->mediaDirectory($manifest['run']);
        if (!is_dir($directory)) {
            return [];
        }
        $paths = [];
        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $file) {
            $name = $file->getFilename();
            // An interrupted import can leave a partial copy in the upload directory.
            $staging = $manifest['phase'] === 'applying' && str_ends_with($name, '.part');
            $hash = $manifest['files'][$staging ? substr($name, 0, -5) : $name] ?? null;
            if (!$hash || !$file->isFile() || $file->isLink() || (!$staging && hash_file('sha256', $file->getPathname()) !== $hash)) {
                throw new RuntimeException('Unrecognized or changed media exists in the demo upload directory. Demo cleanup is blocked.');
            }
            $paths[] = $file->getPathname();
        }
        return $paths;
    }

    private function clearRun(array $manifest): void
    {
        foreach ($this->checkMedia($manifest) as $path) {
            if (!@unlink($path)) {
                throw new RuntimeException('Could not remove demo media. Run --remove again.');
            }
        }
        $directory = $this->mediaDirectory($manifest['run']);
        if (is_dir($directory) && !@rmdir($directory)) {
            throw new RuntimeException('Could not remove the demo upload directory. Run --remove again.');
        }
        $this->state->clear();
    }

    private function deleteIds(string $table, string $key, array $ids): void
    {
        if ($ids) {
            $this->execute("DELETE FROM $table WHERE $key IN ({$this->marks($ids)})", array_values($ids));
        }
    }

    private function deletePairs(string $table, array $columns, array $rows): void
    {
        foreach ($rows as $values) {
            $this->execute("DELETE FROM $table WHERE {$columns[0]} = ? AND {$columns[1]} = ?", $values);
        }
    }

    private function insert(string $table, array $values): int
    {
        $columns = implode(', ', array_keys($values));
        $this->execute("INSERT INTO $table ($columns) VALUES ({$this->marks($values)})", array_values($values));
        return (int) $this->pdo->lastInsertId();
    }

    private function execute(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    private function rows(string $sql, array $params = []): array
    {
        return $this->execute($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    private function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }
}
