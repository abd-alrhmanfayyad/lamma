# Updating an existing database

For a fresh installation, import [schema.sql](../schema.sql) once into an empty database. The scripts in this directory assume the core application tables already exist.

Back up the database and compare its schema with the migration scripts. Apply only the missing updates in the order below. Some scripts depend on tables or columns created by earlier migrations.

1. `booking-window.sql`
2. `reservation-deposit.sql`
3. `host-calendar-actions.sql`
4. `host-cancellation.sql`
5. `host-payment-adjustments.sql`
6. `reservation-completion.sql`
7. `reservation-property-snapshots.sql`
8. `property-edit-requests.sql`
9. `user-session-version.sql`
10. `favorites.sql`
11. `favorite-price-alerts.sql`
12. `property-reviews.sql`
13. `notifications.sql`
14. `myfatoorah-sandbox.sql`
15. `property-coordinates.sql`
16. `stripe-checkout.sql`
17. `user-blocking.sql`

Every signed-in page reads the column that `user-blocking.sql` adds, so run that script before the new code goes live. The older code ignores the column, and running the script twice changes nothing.

The optional [demo cleanup migration](../seeders/reservation-cleanup.sql) requires the reservation snapshot triggers. Install those triggers first and review the [demo seeder guide](../seeders/README.md) before applying the cleanup migration.
