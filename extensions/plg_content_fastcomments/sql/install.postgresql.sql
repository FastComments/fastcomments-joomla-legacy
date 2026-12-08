CREATE TABLE IF NOT EXISTS "#__fastcomments_notified" (
  "comment_id" varchar(64) NOT NULL,
  "created" timestamp without time zone NOT NULL,
  PRIMARY KEY ("comment_id")
);
CREATE INDEX IF NOT EXISTS "#__fastcomments_notified_idx_created" ON "#__fastcomments_notified" ("created");
