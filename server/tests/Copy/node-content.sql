-- The tables of the Node API's SQLite file, as it creates them.
CREATE TABLE "account_installations" (
  id TEXT PRIMARY KEY,
  userId TEXT NOT NULL ,
  installationId TEXT NOT NULL UNIQUE,
  credentialHash TEXT NOT NULL,
  platform TEXT NOT NULL,
  deviceClass TEXT,
  browserFamily TEXT,
  osFamily TEXT,
  persistenceType TEXT NOT NULL,
  createdAt TEXT NOT NULL,
  lastSeenAt TEXT,
  rotatedAt TEXT,
  revokedAt TEXT
);
CREATE TABLE author_mutes (
  userId TEXT NOT NULL,
  mutedUserId TEXT NOT NULL,
  createdAt TEXT NOT NULL,
  PRIMARY KEY (userId, mutedUserId)
);
CREATE TABLE "communities" (
  id TEXT PRIMARY KEY,
  name TEXT NOT NULL,
  description TEXT NOT NULL DEFAULT '',
  createdByUserId TEXT NOT NULL ,
  discoverability TEXT NOT NULL DEFAULT 'hidden',
  joinPolicy TEXT NOT NULL DEFAULT 'invite',
  reflectionVisibility TEXT NOT NULL DEFAULT 'members',
  approvalPolicy TEXT NOT NULL DEFAULT 'owner_admin',
  createdAt TEXT NOT NULL,
  closedAt TEXT
);
CREATE TABLE "community_members" (
  communityId TEXT NOT NULL REFERENCES communities(id) ON DELETE CASCADE,
  userId TEXT NOT NULL ,
  role TEXT NOT NULL DEFAULT 'member',
  state TEXT NOT NULL,
  mutedAt TEXT,
  invitedByUserId TEXT,
  createdAt TEXT NOT NULL,
  updatedAt TEXT NOT NULL,
  PRIMARY KEY (communityId, userId)
);
CREATE TABLE conversations (
  id TEXT PRIMARY KEY,
  userId TEXT NOT NULL,
  format TEXT NOT NULL DEFAULT 'full',
  title TEXT NOT NULL,
  scriptureReference TEXT,
  visibility TEXT NOT NULL,
  tags TEXT NOT NULL DEFAULT '[]',
  createdAt TEXT NOT NULL,
  updatedAt TEXT NOT NULL
);
CREATE TABLE email_verifications (
  id TEXT PRIMARY KEY,
  userId TEXT NOT NULL,
  tokenHash TEXT NOT NULL UNIQUE,
  expiresAt INTEGER NOT NULL,
  usedAt TEXT,
  createdAt TEXT NOT NULL
);
CREATE TABLE guest_name_sequences (
  baseName TEXT PRIMARY KEY,
  nextSequence INTEGER NOT NULL
);
CREATE TABLE messages (
  id TEXT PRIMARY KEY,
  conversationId TEXT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
  position INTEGER NOT NULL,
  role TEXT NOT NULL,
  content TEXT NOT NULL,
  originalContent TEXT NOT NULL,
  authorOrigin TEXT NOT NULL,
  createdAt TEXT NOT NULL
  , draftText TEXT, draftSection TEXT);
CREATE TABLE messaging_contacts (
  userId TEXT NOT NULL,
  contactUserId TEXT NOT NULL,
  createdAt TEXT NOT NULL,
  PRIMARY KEY (userId, contactUserId)
);
CREATE TABLE messaging_message_hides (
  userId TEXT NOT NULL,
  messageId TEXT NOT NULL,
  createdAt TEXT NOT NULL,
  PRIMARY KEY (userId, messageId)
);
CREATE TABLE messaging_messages (
  id TEXT PRIMARY KEY,
  threadId TEXT NOT NULL,
  senderUserId TEXT NOT NULL,
  body TEXT NOT NULL,
  createdAt TEXT NOT NULL
  , parentMessageId TEXT, editedAt TEXT, deletedAt TEXT);
CREATE TABLE messaging_preferences (
  userId TEXT PRIMARY KEY,
  allowNonContactRequests INTEGER NOT NULL DEFAULT 1,
  updatedAt TEXT NOT NULL
  , allowSeenReceipts INTEGER NOT NULL DEFAULT 1);
CREATE TABLE messaging_reactions (
  messageId TEXT NOT NULL,
  userId TEXT NOT NULL,
  emoji TEXT NOT NULL,
  createdAt TEXT NOT NULL,
  PRIMARY KEY (messageId, userId)
);
CREATE TABLE messaging_requests (
  id TEXT PRIMARY KEY,
  senderUserId TEXT NOT NULL,
  recipientUserId TEXT NOT NULL,
  threadId TEXT NOT NULL,
  status TEXT NOT NULL,
  createdAt TEXT NOT NULL,
  respondedAt TEXT
);
CREATE TABLE messaging_thread_members (
  threadId TEXT NOT NULL,
  userId TEXT NOT NULL,
  role TEXT NOT NULL,
  joinedAt TEXT NOT NULL,
  lastReadMessageId TEXT, mutedUntil TEXT, archivedAt TEXT, pinnedAt TEXT, hiddenAt TEXT,
  PRIMARY KEY (threadId, userId)
);
CREATE TABLE messaging_threads (
  id TEXT PRIMARY KEY,
  kind TEXT NOT NULL,
  createdByUserId TEXT NOT NULL,
  createdAt TEXT NOT NULL,
  updatedAt TEXT NOT NULL,
  directPairKey TEXT UNIQUE
);
CREATE TABLE notes (
  id TEXT PRIMARY KEY,
  userId TEXT NOT NULL,
  title TEXT NOT NULL DEFAULT '',
  body TEXT NOT NULL DEFAULT '',
  isPinned INTEGER NOT NULL DEFAULT 0,
  isArchived INTEGER NOT NULL DEFAULT 0,
  createdAt TEXT,
  updatedAt TEXT,
  deletedAt TEXT
);
CREATE TABLE password_resets (
  id TEXT PRIMARY KEY,
  userId TEXT NOT NULL,
  tokenHash TEXT NOT NULL UNIQUE,
  expiresAt INTEGER NOT NULL,
  usedAt TEXT,
  createdAt TEXT NOT NULL
);
CREATE TABLE "profile_avatars" (
  userId TEXT PRIMARY KEY ,
  bytes BLOB NOT NULL,
  contentType TEXT NOT NULL,
  updatedAt TEXT NOT NULL
);
CREATE TABLE "profile_blocks" (
  blockerUserId TEXT NOT NULL ,
  blockedUserId TEXT NOT NULL ,
  createdAt TEXT NOT NULL,
  PRIMARY KEY (blockerUserId, blockedUserId)
);
CREATE TABLE "profile_preferences" (
  userId TEXT PRIMARY KEY ,
  preferencesJson TEXT NOT NULL,
  updatedAt TEXT NOT NULL
);
CREATE TABLE "profile_reports" (
  id TEXT PRIMARY KEY,
  reporterUserId TEXT NOT NULL ,
  subjectUserId TEXT NOT NULL ,
  reason TEXT NOT NULL,
  detail TEXT NOT NULL DEFAULT '',
  createdAt TEXT NOT NULL
);
CREATE TABLE "profiles" (
  userId TEXT PRIMARY KEY ,
  handle TEXT NOT NULL,
  displayName TEXT NOT NULL,
  tagline TEXT NOT NULL DEFAULT '',
  favouriteVerses TEXT NOT NULL DEFAULT '[]',
  createdAt TEXT NOT NULL,
  updatedAt TEXT NOT NULL
);
CREATE TABLE publication_hides (
  publicationId TEXT NOT NULL REFERENCES publications(id) ON DELETE CASCADE,
  userId TEXT NOT NULL,
  createdAt TEXT NOT NULL,
  PRIMARY KEY (publicationId, userId)
);
CREATE TABLE "publication_reactions" (
  publicationId TEXT NOT NULL REFERENCES publications(id) ON DELETE CASCADE,
  userId TEXT NOT NULL ,
  createdAt TEXT NOT NULL,
  PRIMARY KEY (publicationId, userId)
);
CREATE TABLE "publication_reports" (
  id TEXT PRIMARY KEY,
  publicationId TEXT NOT NULL REFERENCES publications(id) ON DELETE CASCADE,
  reporterUserId TEXT NOT NULL ,
  reason TEXT NOT NULL,
  detail TEXT NOT NULL DEFAULT '',
  state TEXT NOT NULL DEFAULT 'open',
  createdAt TEXT NOT NULL
);
CREATE TABLE "publication_saves" (
  publicationId TEXT NOT NULL REFERENCES publications(id) ON DELETE CASCADE,
  userId TEXT NOT NULL ,
  createdAt TEXT NOT NULL,
  PRIMARY KEY (publicationId, userId)
);
CREATE TABLE publication_sections (
  publicationId TEXT NOT NULL REFERENCES publications(id) ON DELETE CASCADE,
  position INTEGER NOT NULL,
  type TEXT NOT NULL,
  content TEXT NOT NULL,
  authorOrigin TEXT NOT NULL,
  PRIMARY KEY (publicationId, type)
);
CREATE TABLE publication_tags (
  publicationId TEXT NOT NULL REFERENCES publications(id) ON DELETE CASCADE,
  tag TEXT NOT NULL,
  label TEXT NOT NULL,
  PRIMARY KEY (publicationId, tag)
);
CREATE TABLE "publications" (
  id TEXT PRIMARY KEY,
  authorUserId TEXT NOT NULL ,
  conversationId TEXT NOT NULL,
  audience TEXT NOT NULL,
  communityId TEXT REFERENCES communities(id) ON DELETE CASCADE,
  format TEXT NOT NULL,
  title TEXT NOT NULL,
  scriptureReference TEXT,
  caption TEXT NOT NULL DEFAULT '',
  shareVisibility TEXT NOT NULL DEFAULT 'members',
  moderationState TEXT NOT NULL DEFAULT 'visible',
  hiddenByUserId TEXT,
  hiddenAt TEXT,
  deletedAt TEXT,
  createdAt TEXT NOT NULL,
  updatedAt TEXT NOT NULL
);
CREATE TABLE reflection_passages (
  conversationId TEXT PRIMARY KEY
  REFERENCES conversations(id) ON DELETE CASCADE,
  provider TEXT NOT NULL,
  translationId INTEGER NOT NULL,
  abbreviation TEXT NOT NULL,
  name TEXT NOT NULL,
  passageId TEXT NOT NULL,
  reference TEXT NOT NULL,
  content TEXT NOT NULL,
  copyright TEXT,
  publisherUrl TEXT,
  youVersionUrl TEXT,
  retrievedAt TEXT NOT NULL
);
CREATE TABLE sections (
  conversationId TEXT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
  type TEXT NOT NULL,
  content TEXT NOT NULL,
  authorOrigin TEXT NOT NULL,
  PRIMARY KEY (conversationId, type)
);
CREATE TABLE sessions (
  token TEXT PRIMARY KEY,
  userId TEXT NOT NULL,
  installationId TEXT,
  sessionType TEXT NOT NULL DEFAULT 'REGISTERED_TEMPORARY',
  createdAt TEXT,
  lastSeenAt TEXT,
  expiresAt INTEGER NOT NULL,
  revokedAt TEXT
);
CREATE TABLE share_events (
  id TEXT PRIMARY KEY,
  userId TEXT NOT NULL,
  conversationId TEXT NOT NULL,
  audience TEXT NOT NULL,
  communityId TEXT,
  createdAt INTEGER NOT NULL
);
CREATE TABLE studio_creations (
  conversationId TEXT PRIMARY KEY
  REFERENCES conversations(id) ON DELETE CASCADE,
  documentJson TEXT NOT NULL,
  templateId TEXT NOT NULL,
  templateVersion INTEGER NOT NULL,
  assetReferencesJson TEXT NOT NULL,
  exportMetadataJson TEXT,
  createdAt TEXT NOT NULL,
  updatedAt TEXT NOT NULL
);
CREATE TABLE "studio_image_assets" (
  id TEXT PRIMARY KEY,
  userId TEXT NOT NULL ,
  conversationId TEXT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
  bytes BLOB NOT NULL,
  contentType TEXT NOT NULL,
  width INTEGER NOT NULL,
  height INTEGER NOT NULL,
  provenanceJson TEXT NOT NULL,
  createdAt TEXT NOT NULL
);
CREATE TABLE tags (
  id TEXT PRIMARY KEY,
  normalizedName TEXT NOT NULL UNIQUE,
  displayName TEXT NOT NULL,
  publicCount INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'active',
  mergedIntoId TEXT,
  createdAt TEXT NOT NULL,
  lastUsedAt TEXT NOT NULL
);
CREATE TABLE "user_identities" (
  id TEXT PRIMARY KEY,
  userId TEXT NOT NULL ,
  provider TEXT NOT NULL,
  providerUserId TEXT NOT NULL,
  email TEXT,
  createdAt TEXT NOT NULL,
  updatedAt TEXT NOT NULL,
  lastLoginAt TEXT,
  UNIQUE (provider, providerUserId)
);
CREATE TABLE user_tag_usage (
  userId TEXT NOT NULL,
  tagId TEXT NOT NULL,
  usageCount INTEGER NOT NULL DEFAULT 0,
  lastUsedAt TEXT NOT NULL,
  PRIMARY KEY (userId, tagId)
);
CREATE TABLE users (
  id TEXT PRIMARY KEY,
  accountType TEXT NOT NULL DEFAULT 'REGISTERED',
  email TEXT UNIQUE,
  passwordHash TEXT,
  emailVerifiedAt TEXT,
  displayName TEXT,
  guestName TEXT UNIQUE,
  guestCreatedAt TEXT,
  registeredAt TEXT,
  creationMethod TEXT,
  creationSource TEXT,
  platform TEXT,
  deviceClass TEXT,
  createdAt TEXT,
  lastSeenAt TEXT,
  mergedIntoUserId TEXT
);
