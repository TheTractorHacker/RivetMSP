-- Getting started (guide page 01): the signed-in people the first screens show. Morgan Reyes gets a title and a phone number for
-- Account > Details, the administrator's dashboard shows the financial and technical widgets, and each technician gets a short
-- ticket signature. Everything is invented. Depends on 00-core.sql. Safe to run again.
UPDATE users SET user_title = 'Owner and Administrator', user_phone = '6085550100'
 WHERE user_email = 'morgan.reyes@lakeshoremsp.example' AND (user_title IS NULL OR user_title = '');

INSERT INTO user_settings (user_id)
SELECT user_id FROM users WHERE user_type = 1 AND user_id NOT IN (SELECT user_id FROM user_settings);

UPDATE user_settings s JOIN users u ON u.user_id = s.user_id
   SET s.user_config_dashboard_financial_enable = 1, s.user_config_dashboard_technical_enable = 1
 WHERE u.user_email = 'morgan.reyes@lakeshoremsp.example';

UPDATE user_settings s JOIN users u ON u.user_id = s.user_id
   SET s.user_config_dashboard_technical_enable = 1
 WHERE u.user_email IN ('devon.park@lakeshoremsp.example', 'sam.ortiz@lakeshoremsp.example');

UPDATE user_settings s JOIN users u ON u.user_id = s.user_id
   SET s.user_config_signature = CONCAT('<p>', u.user_name, '<br>', u.user_title, '<br>Lakeshore Managed IT<br>(608) 555-0100</p>')
 WHERE u.user_email IN ('morgan.reyes@lakeshoremsp.example', 'devon.park@lakeshoremsp.example', 'sam.ortiz@lakeshoremsp.example', 'jules.whitaker@lakeshoremsp.example')
   AND (s.user_config_signature IS NULL OR s.user_config_signature = '');
