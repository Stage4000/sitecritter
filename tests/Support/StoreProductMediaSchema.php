<?php
declare(strict_types=1);

/** SQLite grammar projection only. Native acceptance runs migration061 and its composite FK. */
function store_product_media_sqlite_schema(PDO $pdo): void
{
    $pdo->exec("CREATE UNIQUE INDEX uq_website_asset_site_id ON website_assets(website_id,id);
        ALTER TABLE website_store_products ADD COLUMN image_asset_id INTEGER REFERENCES website_assets(id) ON DELETE RESTRICT;
        ALTER TABLE website_store_products ADD COLUMN image_alt_text TEXT NOT NULL DEFAULT ''");
}

/** Expand the existing minimal Builder asset fixture once for actual media reads. */
function website_media_sqlite_columns(PDO $pdo): void
{
    $pdo->exec('ALTER TABLE website_assets ADD COLUMN original_name TEXT;
        ALTER TABLE website_assets ADD COLUMN public_path TEXT;
        ALTER TABLE website_assets ADD COLUMN stored_name TEXT;
        ALTER TABLE website_assets ADD COLUMN mime_type TEXT;
        ALTER TABLE website_assets ADD COLUMN size_bytes INTEGER;
        ALTER TABLE website_assets ADD COLUMN alt_text TEXT;
        ALTER TABLE website_assets ADD COLUMN created_at TEXT;
        ALTER TABLE website_assets ADD COLUMN updated_at TEXT');
}
