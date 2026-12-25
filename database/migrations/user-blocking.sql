-- NULL means the account is open. Otherwise it is the time an admin blocked it.
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS blocked_at DATETIME NULL;
