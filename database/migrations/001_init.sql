CREATE TABLE languages (
  code TEXT PRIMARY KEY, name TEXT NOT NULL, label TEXT NOT NULL, prefix TEXT NOT NULL DEFAULT '',
  html_lang TEXT NOT NULL, og_locale TEXT NOT NULL, enabled INTEGER NOT NULL DEFAULT 1,
  position INTEGER NOT NULL DEFAULT 0, justify INTEGER NOT NULL DEFAULT 0,
  CHECK (code <> 'en' OR enabled = 1)
);

CREATE TABLE users (
  id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL UNIQUE COLLATE NOCASE, name TEXT NOT NULL,
  password_hash TEXT NOT NULL, role TEXT NOT NULL CHECK (role IN ('admin','editor')),
  is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, last_login_at TEXT
);

CREATE TABLE pages (
  id INTEGER PRIMARY KEY AUTOINCREMENT, key TEXT NOT NULL UNIQUE, label TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','published','archived')),
  noindex INTEGER NOT NULL DEFAULT 1, is_system INTEGER NOT NULL DEFAULT 0, has_url INTEGER NOT NULL DEFAULT 1,
  draft_version_id INTEGER, published_version_id INTEGER,
  revision INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL
);

CREATE TABLE page_slugs (
  page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages(code), slug TEXT NOT NULL,
  PRIMARY KEY (page_id, lang)
);
CREATE UNIQUE INDEX page_slugs_unique ON page_slugs (lang, slug);

CREATE TABLE page_versions (
  id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE,
  user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
  kind TEXT NOT NULL CHECK (kind IN ('draft','published','restore-point')),
  note TEXT, hash TEXT NOT NULL, content TEXT NOT NULL, created_at TEXT NOT NULL
);
CREATE INDEX page_versions_page ON page_versions (page_id, id DESC);

CREATE TABLE redirects (
  id INTEGER PRIMARY KEY AUTOINCREMENT, from_path TEXT NOT NULL, lang TEXT,
  target_page_key TEXT, target_url TEXT, code INTEGER NOT NULL DEFAULT 301 CHECK (code IN (301,302)),
  is_auto INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL,
  CHECK ((target_page_key IS NULL) <> (target_url IS NULL))
);
CREATE UNIQUE INDEX redirects_from ON redirects (COALESCE(lang,'*'), lower(from_path));

CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT NOT NULL, updated_at TEXT NOT NULL);
CREATE TABLE settings_i18n (key TEXT NOT NULL, lang TEXT NOT NULL REFERENCES languages(code), value TEXT NOT NULL, PRIMARY KEY (key, lang));

CREATE TABLE inbox (
  id INTEGER PRIMARY KEY AUTOINCREMENT, page_key TEXT, lang TEXT, name TEXT, email TEXT, phone TEXT,
  subject TEXT, message TEXT, ip_hash TEXT, mail_status TEXT NOT NULL DEFAULT 'pending',
  created_at TEXT NOT NULL, read_at TEXT
);

CREATE TABLE login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, ip_hash TEXT NOT NULL, identifier_hash TEXT NOT NULL, at INTEGER NOT NULL);
CREATE INDEX login_attempts_at ON login_attempts (at);

CREATE TABLE rate_limits (bucket TEXT NOT NULL, at INTEGER NOT NULL);
CREATE INDEX rate_limits_bucket ON rate_limits (bucket, at);

CREATE TABLE audit_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, action TEXT NOT NULL, entity TEXT, entity_id TEXT,
  detail TEXT, ip_hash TEXT, at TEXT NOT NULL
);

CREATE TABLE build_runs (
  id INTEGER PRIMARY KEY AUTOINCREMENT, started_at TEXT NOT NULL, duration_ms INTEGER NOT NULL DEFAULT 0,
  pages INTEGER NOT NULL DEFAULT 0, files INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL, error TEXT
);
