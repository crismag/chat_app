-- A reference is whatever the author typed when they began, and the live store
-- never limited it. A shorter column would refuse or cut somebody's own words.
ALTER TABLE conversations
    MODIFY scripture_reference TEXT NULL;

-- Tags are already folded by the application. The database must not fold them
-- again: to unicode_ci, "sí" and "si" would be one tag.
ALTER TABLE tags
    MODIFY normalized_name VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
