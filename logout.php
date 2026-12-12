<?php // stakeholders/logout.php
require 'config.php';
session_start();
require 'includes/helpers.php';
unset($_SESSION['uid']);
session_regenerate_id(true);
set_flash('success', 'Signed out. You can still read everything.');
redirect('index.php');
