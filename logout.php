<?php
session_start();
session_unset();
session_destroy();
header("Location: Home`2.php");
exit();
