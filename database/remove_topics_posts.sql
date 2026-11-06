-- Remove spam "Topics" blog posts (casino SEO content).
-- Schema: primaveragallery_new / Laravel-style `posts` table.
-- Keeps the 21 legitimate gallery blog posts (wp_id in seed-data/blog_posts_legit_wp_ids.json).
--
-- Usage (phpMyAdmin: Import this file, or CLI):
--   mysql -u USER -p primaveragallery_new < remove_topics_posts.sql

START TRANSACTION;

-- Preview count before delete (optional; comment out if your client errors on SELECT in scripts):
-- SELECT COUNT(*) AS topics_to_delete FROM `posts`
-- WHERE `categories` LIKE '%"slug":"topics"%'
--    OR `categories` LIKE '%"name":"Topics"%';

DELETE FROM `posts`
WHERE `categories` LIKE '%"slug":"topics"%'
   OR `categories` LIKE '%"name":"Topics"%';

-- Same posts by id range from the Oct 2026 dump (ids 22–141 / wp_id 6631–6750).
-- Safe if already removed by the DELETE above.
DELETE FROM `posts`
WHERE `id` BETWEEN 22 AND 141
   OR (`wp_id` IS NOT NULL AND `wp_id` BETWEEN 6631 AND 6750);

-- Keep auto-increment tidy after bulk delete
ALTER TABLE `posts` AUTO_INCREMENT = 22;

COMMIT;

-- Verify remaining posts (should be the original gallery blogs only):
-- SELECT `id`, `wp_id`, `title`, `slug`, `categories` FROM `posts` ORDER BY `id`;
