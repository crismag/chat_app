-- The first migration only the PHP API applies.
--
-- 001-010 are the files the Node API applies to the same database and must
-- stay byte-for-byte what they are there. Everything from here on belongs to
-- the PHP API. MariaDB commits each schema change as it runs, so a migration
-- that stops half way is run again from the top: every statement here has to
-- be safe to repeat.

-- An address is an identity, so it is compared exactly, and there is room for
-- the longest one mail allows.
ALTER TABLE local_credentials
    MODIFY username VARCHAR(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;

ALTER TABLE profiles
    ADD COLUMN IF NOT EXISTS favourite_verses LONGTEXT NOT NULL DEFAULT '[]';

ALTER TABLE conversation_messages
    ADD COLUMN IF NOT EXISTS draft_text LONGTEXT NULL,
    ADD COLUMN IF NOT EXISTS draft_section VARCHAR(32) NULL;

CREATE TABLE IF NOT EXISTS email_verifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_email_verification_token (token_hash),
    KEY idx_email_verification_user (user_id),
    CONSTRAINT fk_email_verification_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    public_uuid CHAR(36) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    title TEXT NOT NULL DEFAULT '',
    body LONGTEXT NOT NULL DEFAULT '',
    is_pinned TINYINT(1) NOT NULL DEFAULT 0,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    deleted_at DATETIME(3) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_note_uuid (public_uuid),
    KEY idx_note_owner_list (user_id, deleted_at, is_archived, is_pinned, updated_at),
    CONSTRAINT fk_note_owner
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profile_avatars (
    user_id BIGINT UNSIGNED NOT NULL,
    bytes LONGBLOB NOT NULL,
    content_type VARCHAR(128) NOT NULL,
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (user_id),
    CONSTRAINT fk_profile_avatar_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profile_preferences (
    user_id BIGINT UNSIGNED NOT NULL,
    preferences_json LONGTEXT NOT NULL,
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (user_id),
    CONSTRAINT fk_profile_preferences_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profile_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    public_uuid CHAR(36) NOT NULL,
    reporter_user_id BIGINT UNSIGNED NOT NULL,
    subject_user_id BIGINT UNSIGNED NOT NULL,
    reason VARCHAR(64) NOT NULL,
    detail TEXT NOT NULL DEFAULT '',
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    UNIQUE KEY uq_profile_report_uuid (public_uuid),
    KEY idx_profile_report_subject (subject_user_id),
    KEY idx_profile_report_reporter (reporter_user_id),
    CONSTRAINT fk_profile_report_reporter
        FOREIGN KEY (reporter_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_profile_report_subject
        FOREIGN KEY (subject_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profile_blocks (
    blocker_user_id BIGINT UNSIGNED NOT NULL,
    blocked_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (blocker_user_id, blocked_user_id),
    KEY idx_profile_block_blocked (blocked_user_id),
    CONSTRAINT fk_profile_block_blocker
        FOREIGN KEY (blocker_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_profile_block_blocked
        FOREIGN KEY (blocked_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messaging_threads (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    public_uuid CHAR(36) NOT NULL,
    kind VARCHAR(32) NOT NULL,
    created_by_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    direct_pair_key VARCHAR(100) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_messaging_thread_uuid (public_uuid),
    UNIQUE KEY uq_messaging_thread_pair (direct_pair_key),
    KEY idx_messaging_thread_creator (created_by_user_id),
    CONSTRAINT fk_messaging_thread_creator
        FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messaging_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    public_uuid CHAR(36) NOT NULL,
    thread_id BIGINT UNSIGNED NOT NULL,
    sender_user_id BIGINT UNSIGNED NOT NULL,
    parent_message_id BIGINT UNSIGNED NULL,
    body MEDIUMTEXT NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    edited_at DATETIME(3) NULL,
    deleted_at DATETIME(3) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_messaging_message_uuid (public_uuid),
    KEY idx_messaging_message_thread (thread_id, created_at, id),
    KEY idx_messaging_message_sender (sender_user_id),
    KEY idx_messaging_message_parent (parent_message_id),
    CONSTRAINT fk_messaging_message_thread
        FOREIGN KEY (thread_id) REFERENCES messaging_threads(id) ON DELETE CASCADE,
    CONSTRAINT fk_messaging_message_sender
        FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_messaging_message_parent
        FOREIGN KEY (parent_message_id) REFERENCES messaging_messages(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messaging_thread_members (
    thread_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    role VARCHAR(32) NOT NULL,
    joined_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    last_read_message_id BIGINT UNSIGNED NULL,
    muted_until DATETIME(3) NULL,
    archived_at DATETIME(3) NULL,
    pinned_at DATETIME(3) NULL,
    hidden_at DATETIME(3) NULL,
    PRIMARY KEY (thread_id, user_id),
    KEY idx_messaging_member_user (user_id),
    KEY idx_messaging_member_read (last_read_message_id),
    CONSTRAINT fk_messaging_member_thread
        FOREIGN KEY (thread_id) REFERENCES messaging_threads(id) ON DELETE CASCADE,
    CONSTRAINT fk_messaging_member_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_messaging_member_read
        FOREIGN KEY (last_read_message_id) REFERENCES messaging_messages(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messaging_contacts (
    user_id BIGINT UNSIGNED NOT NULL,
    contact_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (user_id, contact_user_id),
    KEY idx_messaging_contact_other (contact_user_id),
    CONSTRAINT fk_messaging_contact_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_messaging_contact_other
        FOREIGN KEY (contact_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messaging_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    public_uuid CHAR(36) NOT NULL,
    sender_user_id BIGINT UNSIGNED NOT NULL,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    thread_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(32) NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    responded_at DATETIME(3) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_messaging_request_uuid (public_uuid),
    KEY idx_messaging_request_recipient (recipient_user_id, status),
    KEY idx_messaging_request_sender (sender_user_id),
    KEY idx_messaging_request_thread (thread_id),
    CONSTRAINT fk_messaging_request_sender
        FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_messaging_request_recipient
        FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_messaging_request_thread
        FOREIGN KEY (thread_id) REFERENCES messaging_threads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messaging_preferences (
    user_id BIGINT UNSIGNED NOT NULL,
    allow_non_contact_requests TINYINT(1) NOT NULL DEFAULT 1,
    allow_seen_receipts TINYINT(1) NOT NULL DEFAULT 1,
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (user_id),
    CONSTRAINT fk_messaging_preferences_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messaging_message_hides (
    user_id BIGINT UNSIGNED NOT NULL,
    message_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (user_id, message_id),
    KEY idx_messaging_hide_message (message_id),
    CONSTRAINT fk_messaging_hide_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_messaging_hide_message
        FOREIGN KEY (message_id) REFERENCES messaging_messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Emoji compare exactly: unicode_ci folds many of them into one another.
CREATE TABLE IF NOT EXISTS messaging_reactions (
    message_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    emoji VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (message_id, user_id),
    KEY idx_messaging_reaction_user (user_id),
    CONSTRAINT fk_messaging_reaction_message
        FOREIGN KEY (message_id) REFERENCES messaging_messages(id) ON DELETE CASCADE,
    CONSTRAINT fk_messaging_reaction_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Request limits. PHP keeps nothing in memory between requests, so the recent
-- attempts live here. The bucket is a hash: no address or email is stored.
CREATE TABLE IF NOT EXISTS rate_limits (
    bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    hits MEDIUMTEXT NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (bucket),
    KEY idx_rate_limit_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Answers from elsewhere worth keeping for a while, such as Google's keys.
CREATE TABLE IF NOT EXISTS cache_entries (
    name VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    value LONGTEXT NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (name),
    KEY idx_cache_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
