CREATE TABLE mod_forum__topics (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 board_key TEXT NOT NULL,
 account_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 title TEXT NOT NULL,
 body TEXT NOT NULL,
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 state TEXT NOT NULL DEFAULT 'pending' CHECK(state IN ('pending','public','hidden')),
 closed INTEGER NOT NULL DEFAULT 0 CHECK(closed IN (0,1)),
 revision INTEGER NOT NULL DEFAULT 1,
 created_at INTEGER NOT NULL
) STRICT;
CREATE INDEX mod_forum__forum_topics_board ON mod_forum__topics(board_key,state,id DESC);
CREATE INDEX mod_forum__forum_topics_moderation ON mod_forum__topics(state,id);
CREATE TABLE mod_forum__replies (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 topic_id INTEGER NOT NULL REFERENCES mod_forum__topics(id) ON DELETE CASCADE,
 account_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 body TEXT NOT NULL,
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 state TEXT NOT NULL DEFAULT 'pending' CHECK(state IN ('pending','public','hidden')),
 revision INTEGER NOT NULL DEFAULT 1,
 created_at INTEGER NOT NULL
) STRICT;
CREATE INDEX mod_forum__forum_replies_topic ON mod_forum__replies(topic_id,state,id);
CREATE INDEX mod_forum__forum_replies_moderation ON mod_forum__replies(state,id);
