<?php
session_start();

unset($_SESSION['country_verification_code']);
unset($_SESSION['country_verification_expires']);
unset($_SESSION['pending_country']);

header('Content-Type: application/json');
echo json_encode(['success' => true]);
?>