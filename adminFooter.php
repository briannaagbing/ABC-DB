<?php // adminFooter.php ?>

    </div> <?php // This closes the <div class="main"> started after adminNav.php ?>

    <footer>
        <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
    </footer>

    </body>
</html>
<?php
// Optional: Close database connection if it wasn't closed in the main script
// global $pdo; // Make PDO accessible if needed
// if ($pdo) {
//     $pdo = null;
// }

// Optional: Add any other cleanup tasks if necessary
?>