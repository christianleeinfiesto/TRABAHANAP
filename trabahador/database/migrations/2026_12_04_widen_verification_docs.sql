-- verification_docs holds a JSON list of up to 5 file paths (~75 characters each).
-- VARCHAR(255) only fits 3; with MySQL in non-strict mode a longer list was silently cut off,
-- which made the whole list unreadable. TEXT holds any number of paths.
ALTER TABLE users MODIFY verification_docs TEXT NULL DEFAULT NULL;
