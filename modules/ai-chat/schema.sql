CREATE TABLE ai_chat_turns (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 block_id INTEGER NOT NULL REFERENCES page_blocks(id) ON DELETE CASCADE,
 account_id INTEGER NOT NULL REFERENCES accounts(id) ON DELETE CASCADE,
 request_key TEXT NOT NULL,
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 question TEXT NOT NULL,
 answer TEXT NOT NULL DEFAULT '',
 status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','complete','error')),
 prompt_revision TEXT NOT NULL,
 created_at INTEGER NOT NULL,
 finished_at INTEGER NOT NULL DEFAULT 0,
 UNIQUE(block_id,account_id,request_key)
) STRICT;
CREATE INDEX ai_chat_history ON ai_chat_turns(block_id,account_id,id DESC);
