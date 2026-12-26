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
    last_active_ms INTEGER NOT NULL DEFAULT 0,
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
    rating_avg REAL NOT NULL DEFAULT 0,
    rating_count INTEGER NOT NULL DEFAULT 0,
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

CREATE TABLE IF NOT EXISTS game_ratings (
    game_id INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    stars INTEGER NOT NULL CHECK (stars >= 1 AND stars <= 5),
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    PRIMARY KEY (game_id, user_id)
);

CREATE INDEX IF NOT EXISTS idx_game_ratings_game_time ON game_ratings(game_id, updated_at DESC);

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

CREATE TABLE IF NOT EXISTS ranked_seasons (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    starts_at TEXT NOT NULL,
    ends_at TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS ranked_profiles (
    season_id INTEGER NOT NULL REFERENCES ranked_seasons(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    points INTEGER NOT NULL DEFAULT 1000,
    peak_points INTEGER NOT NULL DEFAULT 1000,
    matches_played INTEGER NOT NULL DEFAULT 0,
    wins INTEGER NOT NULL DEFAULT 0,
    podiums INTEGER NOT NULL DEFAULT 0,
    streak INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL,
    PRIMARY KEY (season_id, user_id)
);

CREATE INDEX IF NOT EXISTS idx_ranked_prof_lb ON ranked_profiles(season_id, points DESC, wins DESC);

CREATE TABLE IF NOT EXISTS ranked_matches (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    match_code TEXT NOT NULL UNIQUE,
    season_id INTEGER NOT NULL REFERENCES ranked_seasons(id) ON DELETE CASCADE,
    track_id TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'waiting',
    is_private INTEGER NOT NULL DEFAULT 0,
    host_key TEXT NOT NULL DEFAULT '',
    max_players INTEGER NOT NULL DEFAULT 5,
    min_players INTEGER NOT NULL DEFAULT 2,
    countdown_at_ms INTEGER NOT NULL DEFAULT 0,
    race_start_ms INTEGER NOT NULL DEFAULT 0,
    race_end_ms INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_ranked_matches_status ON ranked_matches(status, updated_at DESC);

CREATE TABLE IF NOT EXISTS ranked_match_players (
    match_id INTEGER NOT NULL REFERENCES ranked_matches(id) ON DELETE CASCADE,
    player_key TEXT NOT NULL,
    user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    display_name TEXT NOT NULL,
    avatar_json TEXT NOT NULL,
    is_bot INTEGER NOT NULL DEFAULT 0,
    slot_idx INTEGER NOT NULL DEFAULT 0,
    role TEXT NOT NULL DEFAULT 'hider',
    prop_type TEXT NOT NULL DEFAULT 'prop_crate',
    caught_at_ms INTEGER NOT NULL DEFAULT 0,
    catches INTEGER NOT NULL DEFAULT 0,
    finished_at_ms INTEGER NOT NULL DEFAULT 0,
    finish_rank INTEGER NOT NULL DEFAULT 0,
    progress REAL NOT NULL DEFAULT 0,
    points_delta INTEGER NOT NULL DEFAULT 0,
    points_after INTEGER NOT NULL DEFAULT 1000,
    last_seen_ms INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (match_id, player_key)
);

CREATE INDEX IF NOT EXISTS idx_ranked_mp_match ON ranked_match_players(match_id, finish_rank ASC, progress DESC);

CREATE TABLE IF NOT EXISTS friendships (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    requester_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    addressee_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    status TEXT NOT NULL DEFAULT 'pending',
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    UNIQUE (requester_id, addressee_id)
);

CREATE INDEX IF NOT EXISTS idx_friendships_req ON friendships(requester_id, status);
CREATE INDEX IF NOT EXISTS idx_friendships_addr ON friendships(addressee_id, status);

CREATE TABLE IF NOT EXISTS friend_invites (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    from_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    to_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    match_code TEXT NOT NULL,
    track_name TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'pending',
    created_at_ms INTEGER NOT NULL,
    expires_at_ms INTEGER NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_friend_invites_to ON friend_invites(to_user_id, status, expires_at_ms);
