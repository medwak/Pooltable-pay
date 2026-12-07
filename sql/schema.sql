CREATE TABLE pool_tables (
  id         SERIAL PRIMARY KEY,
  code       VARCHAR(12) UNIQUE NOT NULL CHECK (code = upper(code)),
  name       VARCHAR(60) NOT NULL,
  price      INTEGER NOT NULL CHECK (price > 0),
  shortcode  VARCHAR(12),
  device_key VARCHAR(64) NOT NULL,
  credits    INTEGER NOT NULL DEFAULT 0 CHECK (credits >= 0),
  locked     BOOLEAN NOT NULL DEFAULT FALSE,
  tamper     BOOLEAN NOT NULL DEFAULT FALSE,
  last_seen  TIMESTAMPTZ
);

CREATE TABLE payments (
  id         SERIAL PRIMARY KEY,
  trans_id   VARCHAR(32) UNIQUE NOT NULL,
  table_id   INTEGER REFERENCES pool_tables(id),
  amount     INTEGER NOT NULL,
  games      INTEGER NOT NULL DEFAULT 0,
  payer      VARCHAR(80),
  created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE releases (
  request_id VARCHAR(40) NOT NULL,
  table_id   INTEGER NOT NULL REFERENCES pool_tables(id),
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  PRIMARY KEY (table_id, request_id)
);

CREATE TABLE stk_requests (
  checkout_id VARCHAR(80) PRIMARY KEY,
  table_id    INTEGER NOT NULL REFERENCES pool_tables(id),
  phone       VARCHAR(12) NOT NULL,
  amount      INTEGER NOT NULL,
  status      VARCHAR(120) NOT NULL DEFAULT 'pending',
  created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE events (
  id         SERIAL PRIMARY KEY,
  table_id   INTEGER REFERENCES pool_tables(id),
  kind       VARCHAR(20) NOT NULL,
  detail     VARCHAR(200),
  created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
