<?php
defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

$date = sanitizeInput($_POST['date']);
$source = sanitizeInput($_POST['source']);
$destination = sanitizeInput($_POST['destination']);
$miles = floatval($_POST['miles']);
$roundtrip = intval($_POST['roundtrip'] ?? 0);
$purpose = sanitizeInput($_POST['purpose']);
$user_id = staffUserIdOrZero($mysqli, intval($_POST['user']));
// RT1121-R4: editing a trip whose driver has since been archived keeps that driver (the edit modal pre-selects him); a CHANGED driver, and every new trip, still needs active staff
if ($user_id === 0 && isset($_POST['edit_trip']) && intval($_POST['user']) > 0 && intval(getFieldById('trips', intval($_POST['trip_id'] ?? 0), 'trip_user_id')) === intval($_POST['user'])) {
    $user_id = intval($_POST['user']);
}
if ($user_id === 0) {
    flash_alert('Pick a staff member for the trip.', 'error');
    redirect();
}
