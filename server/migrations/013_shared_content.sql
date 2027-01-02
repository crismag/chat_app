-- Shares and Studio work belong to what people write in `conversations`, as
-- passages do since 012. Their times keep milliseconds and their titles any
-- length, because the live store always kept both.
ALTER TABLE profiles
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    MODIFY updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3);

ALTER TABLE communities
    MODIFY name TEXT NOT NULL,
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    MODIFY updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    MODIFY closed_at DATETIME(3) NULL;

ALTER TABLE community_members
    MODIFY muted_at DATETIME(3) NULL,
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    MODIFY updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3);

ALTER TABLE publications
    DROP FOREIGN KEY IF EXISTS fk_publication_reflection;
ALTER TABLE publications
    MODIFY title TEXT NOT NULL,
    MODIFY scripture_reference TEXT NULL,
    MODIFY hidden_at DATETIME(3) NULL,
    MODIFY deleted_at DATETIME(3) NULL,
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    MODIFY updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    ADD CONSTRAINT fk_publication_conversation FOREIGN KEY IF NOT EXISTS (reflection_id)
        REFERENCES conversations(id) ON DELETE CASCADE;

-- As in the tag registry: already folded, so compared exactly.
ALTER TABLE publication_tags
    MODIFY tag VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;

ALTER TABLE publication_reactions
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3);
ALTER TABLE publication_saves
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3);
ALTER TABLE publication_hides
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3);
ALTER TABLE publication_reports
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3);
ALTER TABLE author_mutes
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3);

-- A share still counts towards its author's limit after the reflection is
-- deleted, so the event outlives the reflection it names.
ALTER TABLE share_events
    MODIFY reflection_id BIGINT UNSIGNED NULL;

ALTER TABLE studio_creations
    DROP FOREIGN KEY IF EXISTS fk_studio_reflection;
ALTER TABLE studio_creations
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    MODIFY updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    ADD CONSTRAINT fk_studio_conversation FOREIGN KEY IF NOT EXISTS (reflection_id)
        REFERENCES conversations(id) ON DELETE CASCADE;

ALTER TABLE studio_image_assets
    DROP FOREIGN KEY IF EXISTS fk_studio_asset_reflection;
ALTER TABLE studio_image_assets
    MODIFY created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    ADD CONSTRAINT fk_studio_asset_conversation FOREIGN KEY IF NOT EXISTS (reflection_id)
        REFERENCES conversations(id) ON DELETE CASCADE;
