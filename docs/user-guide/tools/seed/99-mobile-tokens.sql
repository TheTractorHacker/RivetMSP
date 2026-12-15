-- Mobile app tokens (Account > Security > Mobile App Tokens, guide page 31): one example phone for the administrator, with a
-- push-notification address so the bell icon shows. The token hash is the SHA-256 of a made-up string, so nothing can sign in with
-- it; the push address is not a real Firebase token. Depends on 00-core.sql (the administrator) and runs last. Safe to run again.
INSERT INTO api_tokens (token_user_id, token_name, token_hash, token_fcm_token, token_last_used_at, token_created_at)
SELECT u.user_id, 'Pixel 8', SHA2('ug-demo-mobile-token-pixel-8-not-a-real-token', 256), 'example-fcm-token-not-a-real-push-address',
       NOW() - INTERVAL 3 HOUR, NOW() - INTERVAL 26 DAY
FROM users u
WHERE u.user_email = 'morgan.reyes@lakeshoremsp.example'
  AND NOT EXISTS (SELECT 1 FROM api_tokens t WHERE t.token_user_id = u.user_id AND t.token_name = 'Pixel 8');
