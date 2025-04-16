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
            padding-bottom: 50px; /* ensures footer doesn't overlap content */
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
            width: 80%;
            margin-left: auto;
            margin-right: auto;
        }

        .image-container img {
            width: 100%;
            height: auto;
            display: block;
        }

        .image-container button {
            position: absolute;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%);
            padding: 10px 30px;
            font-size: 16px;
            font-weight: bold;
            background-color: #5f6c5a;
            color: white;
            border: none;
            border-radius: 15px;
            cursor: pointer;
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        }

        .image-container button:hover {
            background-color: rgba(255, 255, 255, 0.14);
        }

    </style>
</head>

<body>
    <header>
    </header>

    <div class="image-container">
        <img src="pics/actionHome.png" alt="Action Camera">
        <a href="signIn.php" class="image-button">
            <button>Shop Action Camera</button> 
        </a>
    </div><br>
    <div class="image-container">
        <img src="pics/digitalHome.png" alt="Digital Camera">
        <a href="signIn.php" class="image-button">
            <button>Shop Digital Camera</button>
        </a>
    </div><br>
    <div class="image-container">
        <img src="pics/filmHome.png" alt="Film Camera">
        <a href="signIn.php" class="image-button">
            <button>Shop Film Camera</button>
        </a>
    </div><br>
    <div class="image-container">
        <img src="pics/proHome.png" alt="Professional Camera">
        <a href="signIn.php" class="image-button">
            <button>Shop Professional Camera</button>
        </a>
    </div><br>
    <div class="image-container">
        <img src="pics/sbHome.png" alt="Studio and Broadcast">
        <a href="signIn.php" class="image-button">
            <button>Shop Studio and Broadcast</button>
        </a>
    </div><br>
    <div class="image-container">
        <img src="pics/accHome.png" alt="Accessories">
        <a href="signIn.php" class="image-button">
            <button>Shop Accessories</button>
        </a>
    </div>

    <footer>
        <p>&copy; 2025 ABC|DB. All rights reserved.</p>
    </footer>
</body>
</html>