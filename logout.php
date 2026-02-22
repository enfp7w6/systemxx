<?php
session_save_path(__DIR__ . '/sessions');
session_start();
session_unset();
session_destroy();
header("Location: index.php");
exit;
?>
