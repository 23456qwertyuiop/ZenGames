PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    zenlc_id TEXT NOT NULL UNIQUE,
    display_name TEXT NOT NULL,
    theme_key TEXT NOT NULL DEFAULT 'sky',
    role TEXT NOT NULL DEFAULT 'user',
    avatar_json TEXT NOT NULL DEFAULT '{}',
    bio TEXT NOT NULL DEFAULT '',
    is_banned INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    last_login_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS games (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL UNIQUE,
    author_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    summary TEXT NOT NULL DEFAULT '',
    description TEXT NOT NULL DEFAULT '',
    engine_mode TEXT NOT NULL DEFAULT '3d',
    category TEXT NOT NULL DEFAULT 'adventure',
    camera_mode TEXT NOT NULL DEFAULT 'third_person',
    tags TEXT NOT NULL DEFAULT '',
    cover_color TEXT NOT NULL DEFAULT '#1873d3',
    cover_asset_id INTEGER,
    scene_json TEXT NOT NULL,
    published_scene_json TEXT,
    status TEXT NOT NULL DEFAULT 'draft',
    is_featured INTEGER NOT NULL DEFAULT 0,
    is_official INTEGER NOT NULL DEFAULT 0,
    review_note TEXT NOT NULL DEFAULT '',
    reviewed_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    reviewed_at TEXT,
    api_key TEXT NOT NULL UNIQUE,
    db_quota_kb INTEGER NOT NULL DEFAULT 2048,
    play_count INTEGER NOT NULL DEFAULT 0,
    like_count INTEGER NOT NULL DEFAULT 0,
    version INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    published_at TEXT
);

CREATE INDEX IF NOT EXISTS idx_games_status_pub ON games(status, published_at DESC);
CREATE INDEX IF NOT EXISTS idx_games_status_plays ON games(status, play_count DESC);
CREATE INDEX IF NOT EXISTS idx_games_author ON games(author_id, updated_at DESC);
CREATE INDEX IF NOT EXISTS idx_games_category ON games(category, status);

CREATE TABLE IF NOT EXISTS game_assets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    game_id INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    filename TEXT NOT NULL,
    asset_type TEXT NOT NULL,
    mime_type TEXT NOT NULL,
    storage_rel TEXT NOT NULL,
    size_bytes INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_game_assets_game ON game_assets(game_id);

CREATE TABLE IF NOT EXISTS game_likes (
    game_id INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    created_at TEXT NOT NULL,
    PRIMARY KEY (game_id, user_id)
);

CREATE TABLE IF NOT EXISTS game_comments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    game_id INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    body TEXT NOT NULL,
    created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_game_comments_game ON game_comments(game_id, created_at DESC);

CREATE TABLE IF NOT EXISTS dev_kv_store (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    game_id INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    scope TEXT NOT NULL DEFAULT 'global',
    store_key TEXT NOT NULL,
    value_json TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    UNIQUE (game_id, scope, store_key)
);

CREATE INDEX IF NOT EXISTS idx_dev_kv_game_scope ON dev_kv_store(game_id, scope);

CREATE TABLE IF NOT EXISTS dev_collections (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    game_id INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    collection_name TEXT NOT NULL,
    doc_id TEXT NOT NULL,
    owner_scope TEXT NOT NULL DEFAULT 'global',
    data_json TEXT NOT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    UNIQUE (game_id, collection_name, doc_id)
);

CREATE INDEX IF NOT EXISTS idx_dev_col_game ON dev_collections(game_id, collection_name, updated_at DESC);

CREATE TABLE IF NOT EXISTS dev_leaderboards (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    game_id INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    board_name TEXT NOT NULL DEFAULT 'main',
    player_key TEXT NOT NULL,
    player_name TEXT NOT NULL,
    score REAL NOT NULL DEFAULT 0,
    meta_json TEXT NOT NULL DEFAULT '{}',
    updated_at TEXT NOT NULL,
    UNIQUE (game_id, board_name, player_key)
);

CREATE INDEX IF NOT EXISTS idx_dev_lb_rank ON dev_leaderboards(game_id, board_name, score DESC);

CREATE TABLE IF NOT EXISTS audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    actor_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    action TEXT NOT NULL,
    target_type TEXT NOT NULL,
    target_id TEXT NOT NULL,
    detail TEXT NOT NULL DEFAULT '',
    ip TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_audit_created ON audit_logs(created_at DESC);

CREATE TABLE IF NOT EXISTS mp_rooms (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    game_id INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    room_code TEXT NOT NULL,
    name TEXT NOT NULL,
    is_private INTEGER NOT NULL DEFAULT 0,
    max_players INTEGER NOT NULL DEFAULT 16,
    host_key TEXT NOT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    UNIQUE (game_id, room_code)
);

CREATE INDEX IF NOT EXISTS idx_mp_rooms_game ON mp_rooms(game_id, is_private, updated_at DESC);

CREATE TABLE IF NOT EXISTS mp_players (
    room_id INTEGER NOT NULL REFERENCES mp_rooms(id) ON DELETE CASCADE,
    player_key TEXT NOT NULL,
    display_name TEXT NOT NULL,
    avatar_json TEXT NOT NULL,
    x REAL NOT NULL DEFAULT 0,
    y REAL NOT NULL DEFAULT 0,
    z REAL NOT NULL DEFAULT 0,
    yaw REAL NOT NULL DEFAULT 0,
    anim TEXT NOT NULL DEFAULT 'idle',
    score REAL NOT NULL DEFAULT 0,
    last_seen_ms INTEGER NOT NULL,
    PRIMARY KEY (room_id, player_key)
);

CREATE INDEX IF NOT EXISTS idx_mp_players_seen ON mp_players(room_id, last_seen_ms);

CREATE TABLE IF NOT EXISTS mp_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    room_id INTEGER NOT NULL REFERENCES mp_rooms(id) ON DELETE CASCADE,
    player_key TEXT NOT NULL,
    sender_name TEXT NOT NULL,
    body TEXT NOT NULL,
    created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_mp_messages_room ON mp_messages(room_id, id DESC);
