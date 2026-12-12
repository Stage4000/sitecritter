-- Preserve actual zero; SQL NULL means the source has no visitor estimate.
ALTER TABLE website_statistics_pilot_days MODIFY COLUMN visitor_days INT UNSIGNED NULL;
