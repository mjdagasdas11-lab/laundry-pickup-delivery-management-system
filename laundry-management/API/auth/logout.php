<?php
require_once __DIR__ . '/../config/database.php';
allow(['POST']);
verify_csrf();
destroy_session();
ok('You have been logged out.');
