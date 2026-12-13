<?php // stakeholders/logout.php
require 'config.php';
require_once __DIR__ . '/includes/session.php';
require 'includes/helpers.php';
remember_forget($pdo);
$_SESSION = [];
session_regenerate_id(true);
set_flash('success', 'Signed out. You can still read everything.');
redirect('index.php');
