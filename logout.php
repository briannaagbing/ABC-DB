<?php
session_start();
session_unset();
session_destroy();
header("Location: Home2.php");
exit();


