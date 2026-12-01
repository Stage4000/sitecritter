-- Preserve explicit zero and distinguish a missing override from zero markup.
ALTER TABLE platform_public_settings
    ADD COLUMN namesilo_markup_bps SMALLINT UNSIGNED NULL CHECK (namesilo_markup_bps <= 10000);
