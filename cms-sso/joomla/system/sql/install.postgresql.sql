CREATE TABLE IF NOT EXISTS "#__dj_catalog_sso" ("id" CHAR(64) NOT NULL PRIMARY KEY, "expires" BIGINT NOT NULL, "body" TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS "#__dj_catalog_sso_exp" ON "#__dj_catalog_sso" ("expires");
