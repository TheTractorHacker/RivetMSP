-- Client portal logins (guide pages 32 and 33): a spread of contacts with a local (email and password) portal login, so each portal
-- view can be shown: primary contact (Margaret Birchwood), billing (Denise Hargrove), technical (Marcus Webb), billing + technical
-- (Theo Lindqvist, Gordon Pike, Sunita Patel) and a plain contact (Rosa Martinelli). Hannah Brooks's login comes from seed 00.
-- Password for every demo login: DemoPass#2026. Depends on 00-core.sql. Everything is invented. Safe to run again.
INSERT INTO users (user_name, user_email, user_password, user_auth_method, user_type, user_status, user_created_at)
SELECT c.contact_name, c.contact_email, '$2y$12$W.TLNA5HWkI38uveTbtJquCC9klTULnJRB5QRCqUpB1XDQ1ugUrL6', 'local', 2, 1, NOW() - INTERVAL x.d DAY
FROM (
  SELECT 'theo.lindqvist@birchwoodlaw.example' AS e, 300 AS d
  UNION ALL SELECT 'margaret.birchwood@birchwoodlaw.example', 300
  UNION ALL SELECT 'denise.hargrove@granitepeakmfg.example', 250
  UNION ALL SELECT 'marcus.webb@granitepeakmfg.example', 250
  UNION ALL SELECT 'rosa.martinelli@cedarpinearch.example', 200
  UNION ALL SELECT 'gordon.pike@lakeviewfcu.example', 280
  UNION ALL SELECT 'sunita.patel@bluebirdlearning.example', 180
) x
JOIN contacts c ON c.contact_email = x.e AND c.contact_archived_at IS NULL
WHERE NOT EXISTS (SELECT 1 FROM users u WHERE u.user_email = c.contact_email AND u.user_type = 2);

UPDATE contacts c JOIN users u ON u.user_email = c.contact_email AND u.user_type = 2
   SET c.contact_user_id = u.user_id
 WHERE c.contact_user_id = 0;
