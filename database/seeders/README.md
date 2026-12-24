# Lamma demo data

For an Ubuntu server, follow [step 12 of the deployment guide](../../docs/deploy-ubuntu.md#12-load-the-demo-data). The commands below are for Windows.

The CLI seeder adds 5 demo hosts, 20 demo guests, 24 approved listings with 96 photos, 54 stays, 35 ratings, and 35 favorites. Of the 54 stays, 41 are complete. Bookings use dates relative to the Amman clock at apply time. Pending holds expire after 35 minutes. The demo payment records use the application's simulated payment method.

## Prerequisites

- Use PHP 8.2 or newer with PDO MySQL and mbstring, a migrated MariaDB database, and the existing category and amenity reference rows.
- Keep a database backup before applying to an active installation.
- Review and apply [reservation-cleanup.sql](reservation-cleanup.sql) once through the MariaDB client. This verifies the existing reservation snapshot guard and gives explicitly registered demo stays a narrowly scoped deletion path. The seeder requires this migration for apply and remove. Ordinary snapshots still reject direct deletion.
- Select a dedicated private state directory outside the web document root and any Git checkout. Its parent must already exist. Use the same location and connection options for the entire run. The seeder restricts its state files to the running account. On Windows it uses `whoami.exe` and `icacls.exe` to set the file ACL before writing credentials.

## Run from the project root

The local site uses one database, `reservation_system`. The imported demo records share it with the existing records. Use the original private state directory for the merged installation. The CLI does not change the application's connection. Back up the state directory and uploads alongside database backups, outside Git.

```powershell
$seed = 'database/seeders/seed.php'
$state = "$env:LOCALAPPDATA\ReservationSystem\MergedSeed62"
$php = 'C:\xampp\php\php.exe'
& $php $seed --status --database reservation_system --state-dir $state
& $php $seed --preview --database reservation_system --state-dir $state
```

On a fresh installation, create the private parent directory first and replace `--preview` with `--apply` after checking the preview. On an existing installation use `--remove` only to intentionally delete the tracked demo rows and their uploaded media. Supply `--host`, `--port`, and `--user` for other installations. Defaults are `127.0.0.1`, `3306`, and `root`. When the database account has a password, pass it through `LAMMA_SEED_DB_PASSWORD` for the CLI process. Leave that variable unset for a local account with a blank password.

`--preview` reads the reference tables and validates the fixture pack without creating files or database records. `--apply` writes a manifest, publishes demo images in one `uploads/demo-…` directory, and commits demo rows in one transaction. The manifest tracks exact record IDs, composite keys, and image hashes. Use `--status` to inspect it. The generated local `accounts.json` contains the synthetic login emails and passwords. Keep it private and use those credentials only for this demo.

Repeating apply with the same state returns the existing run. Repeating remove after cleanup is a no-op. Removal stops if later data refers to demo records, if a tracked record has been reassigned outside the demo, or if a file in the demo directory has changed. After an interrupted write, use the same state directory and `--status`, then rerun the interrupted operation. Keep the manifest until cleanup completes.
