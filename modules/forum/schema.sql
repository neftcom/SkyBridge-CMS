CREATE TABLE forum_topics (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 board_key TEXT NOT NULL,
 account_id INTEGER REFERENCES accounts(id) ON DELETE SET NULL,
 title TEXT NOT NULL,
 body TEXT NOT NULL,
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 state TEXT NOT NULL DEFAULT 'pending' CHECK(state IN ('pending','public','hidden')),
 closed INTEGER NOT NULL DEFAULT 0 CHECK(closed IN (0,1)),
 revision INTEGER NOT NULL DEFAULT 1,
 created_at INTEGER NOT NULL
) STRICT;
CREATE INDEX forum_topics_board ON forum_topics(board_key,state,id DESC);
CREATE INDEX forum_topics_moderation ON forum_topics(state,id);
CREATE TABLE forum_replies (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 topic_id INTEGER NOT NULL REFERENCES forum_topics(id) ON DELETE CASCADE,
 account_id INTEGER REFERENCES accounts(id) ON DELETE SET NULL,
 body TEXT NOT NULL,
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 state TEXT NOT NULL DEFAULT 'pending' CHECK(state IN ('pending','public','hidden')),
 revision INTEGER NOT NULL DEFAULT 1,
 created_at INTEGER NOT NULL
) STRICT;
CREATE INDEX forum_replies_topic ON forum_replies(topic_id,state,id);
CREATE INDEX forum_replies_moderation ON forum_replies(state,id);
