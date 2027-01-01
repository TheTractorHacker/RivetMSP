<?php
// GET /api/v1/notifications/stream - real-time SSE stream of notifications
//                                     for the authenticated user
defined('FROM_API') || die();

if ($method !== 'GET') {
    api_error(405, 'Method not allowed');
}

// The stream carries everything sent to the user the caller acts as, so a key limited to one client does not get it.
if (!empty($api_key_client_id)) {
    api_error(403, 'The live stream is not available to an API key limited to one client');
}

require $DOCUMENT_ROOT . '/includes/sse_notifications_stream.php';
