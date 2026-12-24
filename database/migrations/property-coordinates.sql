-- The property's place on the map. Both columns stay NULL until the host sets a pin.
-- Approve or reject waiting edit requests first. They were written without coordinates.
ALTER TABLE properties
    ADD COLUMN IF NOT EXISTS latitude DECIMAL(9,6) NULL AFTER address_en,
    ADD COLUMN IF NOT EXISTS longitude DECIMAL(9,6) NULL AFTER latitude;
