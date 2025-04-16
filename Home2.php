<?php session_start(); ?>
<!DOCTYPE html>
<html lang="en">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ABC|DB - Home</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        body {
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        min-height: 100vh;
        font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        padding-bottom: 50px;
        }

        header {
        width: 100%;
        padding: 30px 0;
        background-color: #5f6c5a;
        color: white;
        text-align: center;
        }

        footer {
        background-color: #5f6c5a;
        color: white;
        text-align: center;
        padding: 3px;
        position: fixed;
        bottom: 0;
        width: 100%;
        }

        h2 {
        font-size: 2em;
        color: black;
        text-align: center;
        margin: 24px 0;
        }

        .image-container {
            position: relative;
            display: flex;
            justify-content: center;
            align-items: center;

        }

        .image-container img {
        width: 100%;
        height: auto;
        display: block;
        }

        .image-container button {
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            padding: 15px 40px;
            font-size: 25px;
            font-weight: bold;
            background-color: #5f6c5a;
            color: white;
            border: none;
            border-radius: 30px;
            cursor: pointer;
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        }
        .image-container button:hover {
        background-color: rgba(255, 255, 255, 0.14);
        }

        a.image-button {
        text-decoration: none;
        }
    </style>
    </head>

<body>
<header></header>

    <?php 
    $link1 = isset($_SESSION['user_id']) ? 'page1.php' : 'signUp.php';
    $link2 = isset($_SESSION['user_id']) ? 'page2.php' : 'signUp.php';
    $link3 = isset($_SESSION['user_id']) ? 'page3.php' : 'signUp.php';
    $link4 = isset($_SESSION['user_id']) ? 'page4.php' : 'signUp.php';
    $link5 = isset($_SESSION['user_id']) ? 'page5.php' : 'signUp.php';
    $link6 = isset($_SESSION['user_id']) ? 'page6.php' : 'signUp.php';
    ?>

        <div class="image-container">
            <img src="pics/actionHome.png" alt="Action Camera">
            <a href="<?= $link1 ?>" class="image-button">
                <button>Shop Action Camera</button>
            </a>
        </div>

        <div class="image-container">
            <img src="pics/digitalHome.png" alt="Digital Camera">
            <a href="<?= $link2 ?>" class="image-button">
                <button>Shop Digital Camera</button>
            </a>
        </div>

        <div class="image-container">
            <img src="pics/filmHome.png" alt="Film Camera">
            <a href="<?= $link3 ?>" class="image-button">
                <button>Shop Film Camera</button>
            </a>
        </div>

        <div class="image-container">
            <img src="pics/proHome.png" alt="Professional Camera">
            <a href="<?= $link4 ?>" class="image-button">
                <button>Shop Professional Camera</button>
            </a>
        </div>

        <div class="image-container">
            <img src="pics/sbHome.png" alt="Studio and Broadcast">
            <a href="<?= $link5 ?>" class="image-button">
                <button>Shop Studio and Broadcast</button>
            </a>
        </div>

        <div class="image-container">
            <img src="pics/accHome.png" alt="Accessories">
            <a href="<?= $link6 ?>" class="image-button">
                <button>Shop Accessories</button>
            </a>
        </div>

    <footer>
    <p>&copy; 2025 ABC|DB. All rights reserved.</p>
    </footer>
</body>
</html>
