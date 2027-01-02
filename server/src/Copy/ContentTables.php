<?php

declare(strict_types=1);

namespace Chat\Copy;

/**
 * Where each column of the Node API's SQLite file goes.
 *
 * [SQLite table, MariaDB table, [MariaDB column => "kind SQLite column"]], in
 * an order where everything a row points at is already there. The kinds:
 *
 *   as    the value as it is
 *   time  a time JavaScript wrote
 *   user, conversation, community, publication, tag, thread, message
 *         the public id of one of those, stored here as its number. A row that
 *         names something that no longer exists belongs to nothing, so it is
 *         left out and reported.
 *   user? the same, but it may be empty
 *   user~ the same, but only a detail of the row: when what it names is gone
 *         the row is kept and the detail is emptied
 */
final class ContentTables
{
    public const ALL = [
        ['profiles', 'profiles', [
            'user_id' => 'user userId',
            'username' => 'as handle',
            'display_name' => 'as displayName',
            'tagline' => 'as tagline',
            'favourite_verses' => 'as favouriteVerses',
            'created_at' => 'time createdAt',
            'updated_at' => 'time updatedAt',
        ]],
        ['profile_avatars', 'profile_avatars', [
            'user_id' => 'user userId',
            'bytes' => 'as bytes',
            'content_type' => 'as contentType',
            'updated_at' => 'time updatedAt',
        ]],
        ['profile_preferences', 'profile_preferences', [
            'user_id' => 'user userId',
            'preferences_json' => 'as preferencesJson',
            'updated_at' => 'time updatedAt',
        ]],
        ['profile_reports', 'profile_reports', [
            'public_uuid' => 'as id',
            'reporter_user_id' => 'user reporterUserId',
            'subject_user_id' => 'user subjectUserId',
            'reason' => 'as reason',
            'detail' => 'as detail',
            'created_at' => 'time createdAt',
        ]],
        ['profile_blocks', 'profile_blocks', [
            'blocker_user_id' => 'user blockerUserId',
            'blocked_user_id' => 'user blockedUserId',
            'created_at' => 'time createdAt',
        ]],
        ['conversations', 'conversations', [
            'public_uuid' => 'as id',
            'user_id' => 'user userId',
            'format' => 'as format',
            'title' => 'as title',
            'scripture_reference' => 'as scriptureReference',
            'visibility' => 'as visibility',
            'tags' => 'as tags',
            'created_at' => 'time createdAt',
            'updated_at' => 'time updatedAt',
        ]],
        ['sections', 'conversation_sections', [
            'conversation_id' => 'conversation conversationId',
            'type' => 'as type',
            'content' => 'as content',
            'author_origin' => 'as authorOrigin',
        ]],
        ['messages', 'conversation_messages', [
            'public_uuid' => 'as id',
            'conversation_id' => 'conversation conversationId',
            'position' => 'as position',
            'role' => 'as role',
            'content' => 'as content',
            'original_content' => 'as originalContent',
            'author_origin' => 'as authorOrigin',
            'created_at' => 'time createdAt',
            'draft_text' => 'as draftText',
            'draft_section' => 'as draftSection',
        ]],
        ['reflection_passages', 'reflection_passages', [
            'reflection_id' => 'conversation conversationId',
            'provider' => 'as provider',
            'translation_id' => 'as translationId',
            'abbreviation' => 'as abbreviation',
            'name' => 'as name',
            'passage_id' => 'as passageId',
            'reference' => 'as reference',
            'content' => 'as content',
            'copyright' => 'as copyright',
            'publisher_url' => 'as publisherUrl',
            'you_version_url' => 'as youVersionUrl',
            'retrieved_at' => 'time retrievedAt',
        ]],
        ['notes', 'notes', [
            'public_uuid' => 'as id',
            'user_id' => 'user userId',
            'title' => 'as title',
            'body' => 'as body',
            'is_pinned' => 'as isPinned',
            'is_archived' => 'as isArchived',
            'created_at' => 'time createdAt',
            'updated_at' => 'time updatedAt',
            'deleted_at' => 'time deletedAt',
        ]],
        ['tags', 'tags', [
            'public_uuid' => 'as id',
            'normalized_name' => 'as normalizedName',
            'display_name' => 'as displayName',
            'public_count' => 'as publicCount',
            'status' => 'as status',
            'merged_into_id' => 'tag? mergedIntoId',
            'created_at' => 'time createdAt',
            'last_used_at' => 'time lastUsedAt',
        ]],
        ['user_tag_usage', 'user_tag_usage', [
            'user_id' => 'user userId',
            'tag_id' => 'tag tagId',
            'usage_count' => 'as usageCount',
            'last_used_at' => 'time lastUsedAt',
        ]],
        ['studio_creations', 'studio_creations', [
            'reflection_id' => 'conversation conversationId',
            'document_json' => 'as documentJson',
            'template_id' => 'as templateId',
            'template_version' => 'as templateVersion',
            'asset_references_json' => 'as assetReferencesJson',
            'export_metadata_json' => 'as exportMetadataJson',
            'created_at' => 'time createdAt',
            'updated_at' => 'time updatedAt',
        ]],
        ['studio_image_assets', 'studio_image_assets', [
            'public_uuid' => 'as id',
            'user_id' => 'user userId',
            'reflection_id' => 'conversation conversationId',
            'bytes' => 'as bytes',
            'content_type' => 'as contentType',
            'width' => 'as width',
            'height' => 'as height',
            'provenance_json' => 'as provenanceJson',
            'created_at' => 'time createdAt',
        ]],
        ['communities', 'communities', [
            'public_uuid' => 'as id',
            'name' => 'as name',
            'description' => 'as description',
            'created_by_user_id' => 'user createdByUserId',
            'discoverability' => 'as discoverability',
            'join_policy' => 'as joinPolicy',
            'reflection_visibility' => 'as reflectionVisibility',
            'approval_policy' => 'as approvalPolicy',
            'created_at' => 'time createdAt',
            /* Node keeps no time of change for a community. */
            'updated_at' => 'time createdAt',
            'closed_at' => 'time closedAt',
        ]],
        ['community_members', 'community_members', [
            'community_id' => 'community communityId',
            'user_id' => 'user userId',
            'role' => 'as role',
            'state' => 'as state',
            'muted_at' => 'time mutedAt',
            'invited_by_user_id' => 'user~ invitedByUserId',
            'created_at' => 'time createdAt',
            'updated_at' => 'time updatedAt',
        ]],
        ['publications', 'publications', [
            'public_uuid' => 'as id',
            'author_user_id' => 'user authorUserId',
            'reflection_id' => 'conversation conversationId',
            'audience' => 'as audience',
            'community_id' => 'community? communityId',
            'chat_type' => 'as format',
            'title' => 'as title',
            'scripture_reference' => 'as scriptureReference',
            'caption' => 'as caption',
            'share_visibility' => 'as shareVisibility',
            'moderation_state' => 'as moderationState',
            'hidden_by_user_id' => 'user~ hiddenByUserId',
            'hidden_at' => 'time hiddenAt',
            'deleted_at' => 'time deletedAt',
            'created_at' => 'time createdAt',
            'updated_at' => 'time updatedAt',
        ]],
        ['publication_sections', 'publication_sections', [
            'publication_id' => 'publication publicationId',
            'position' => 'as position',
            'type' => 'as type',
            'content' => 'as content',
            'author_origin' => 'as authorOrigin',
        ]],
        ['publication_tags', 'publication_tags', [
            'publication_id' => 'publication publicationId',
            'tag' => 'as tag',
            'label' => 'as label',
        ]],
        ['publication_reactions', 'publication_reactions', [
            'publication_id' => 'publication publicationId',
            'user_id' => 'user userId',
            'created_at' => 'time createdAt',
        ]],
        ['publication_saves', 'publication_saves', [
            'publication_id' => 'publication publicationId',
            'user_id' => 'user userId',
            'created_at' => 'time createdAt',
        ]],
        ['publication_hides', 'publication_hides', [
            'publication_id' => 'publication publicationId',
            'user_id' => 'user userId',
            'created_at' => 'time createdAt',
        ]],
        ['publication_reports', 'publication_reports', [
            'public_uuid' => 'as id',
            'publication_id' => 'publication publicationId',
            'reporter_user_id' => 'user reporterUserId',
            'reason' => 'as reason',
            'detail' => 'as detail',
            'state' => 'as state',
            'created_at' => 'time createdAt',
        ]],
        ['author_mutes', 'author_mutes', [
            'user_id' => 'user userId',
            'muted_user_id' => 'user mutedUserId',
            'created_at' => 'time createdAt',
        ]],
        ['share_events', 'share_events', [
            'public_uuid' => 'as id',
            'user_id' => 'user userId',
            'reflection_id' => 'conversation~ conversationId',
            'audience' => 'as audience',
            'community_id' => 'community~ communityId',
            /* Milliseconds, in both. */
            'created_at' => 'as createdAt',
        ]],
        ['messaging_threads', 'messaging_threads', [
            'public_uuid' => 'as id',
            'kind' => 'as kind',
            'created_by_user_id' => 'user createdByUserId',
            'created_at' => 'time createdAt',
            'updated_at' => 'time updatedAt',
            'direct_pair_key' => 'as directPairKey',
        ]],
        ['messaging_messages', 'messaging_messages', [
            'public_uuid' => 'as id',
            'thread_id' => 'thread threadId',
            'sender_user_id' => 'user senderUserId',
            'parent_message_id' => 'message~ parentMessageId',
            'body' => 'as body',
            'created_at' => 'time createdAt',
            'edited_at' => 'time editedAt',
            'deleted_at' => 'time deletedAt',
        ]],
        ['messaging_thread_members', 'messaging_thread_members', [
            'thread_id' => 'thread threadId',
            'user_id' => 'user userId',
            'role' => 'as role',
            'joined_at' => 'time joinedAt',
            'last_read_message_id' => 'message~ lastReadMessageId',
            'muted_until' => 'time mutedUntil',
            'archived_at' => 'time archivedAt',
            'pinned_at' => 'time pinnedAt',
            'hidden_at' => 'time hiddenAt',
        ]],
        ['messaging_contacts', 'messaging_contacts', [
            'user_id' => 'user userId',
            'contact_user_id' => 'user contactUserId',
            'created_at' => 'time createdAt',
        ]],
        ['messaging_requests', 'messaging_requests', [
            'public_uuid' => 'as id',
            'sender_user_id' => 'user senderUserId',
            'recipient_user_id' => 'user recipientUserId',
            'thread_id' => 'thread threadId',
            'status' => 'as status',
            'created_at' => 'time createdAt',
            'responded_at' => 'time respondedAt',
        ]],
        ['messaging_preferences', 'messaging_preferences', [
            'user_id' => 'user userId',
            'allow_non_contact_requests' => 'as allowNonContactRequests',
            'allow_seen_receipts' => 'as allowSeenReceipts',
            'updated_at' => 'time updatedAt',
        ]],
        ['messaging_message_hides', 'messaging_message_hides', [
            'user_id' => 'user userId',
            'message_id' => 'message messageId',
            'created_at' => 'time createdAt',
        ]],
        ['messaging_reactions', 'messaging_reactions', [
            'message_id' => 'message messageId',
            'user_id' => 'user userId',
            'emoji' => 'as emoji',
            'created_at' => 'time createdAt',
        ]],
    ];

    /** The tables whose rows others point at, by the kind used above. */
    public const KINDS = [
        'conversations' => 'conversation',
        'tags' => 'tag',
        'communities' => 'community',
        'publications' => 'publication',
        'messaging_threads' => 'thread',
        'messaging_messages' => 'message',
    ];

    /**
     * What the file kept about accounts before they moved to MariaDB. Nothing
     * reads it any more, except email_verifications: links that stop working
     * after a day, and anybody can ask for another.
     */
    public const LEFT_BEHIND = [
        'users', 'account_installations', 'user_identities', 'sessions', 'guest_name_sequences',
        'password_resets', 'email_verifications',
    ];
}
