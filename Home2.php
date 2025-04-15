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
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        }

        header {
            width: 100%;
            padding: 30px 0;
            background-color: #5f6c5a;
            color: white;
            text-align: center;
        }

        .sidenav {
            
            height: 100%;
            width: 180px;
            position: fixed;
            top: 0;
            left: 0;
            background-color: #5f6c5a;
            padding-top: 50px;
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;

        }
        .sidenav a {
            padding: 10px 15px;
            text-decoration: none;
            font-size: 18px;
            color: white;
            display: block;
        }
        .sidenav a:hover {
            background-color: rgba(255, 255, 255, 0.14);
            transform: scale(1.05);
            transition: transform 0.2s;
        }

        footer {
            background-color: #5f6c5a;
            color: white;
            text-align: center;
            padding: 3cappx 0;
            position: fixed;
            bottom: 0;
            width: 100%;
        }

        .main {
            margin-left: 210px;
            padding: 20px;
        }
        .logo{
            width: 150px; 
            margin: 0 auto; 
            display: block; 
        }

        .checkoutBox {
            position: relative;
            display: flex;
            justify-content: center;
            align-items: center;
            box-shadow: 15px 15px 15px rgba(0, 0, 0, 0.2);
            background-color: #f9f9f9;
            border-radius: 15px;
            width: 550px;
            height: 510px;
            border: 3px solid black;
            display: flex;
        }

        h2 {
            font-size: 2em;
            color: black;
            text-align: center;
            margin: 24px 0;
        }

        .button1 {
            background-color: #5f6c5a;
            color: white;
            border: none;
            padding: 10px 10px;
            text-align: center;
            font-size: 16px;
            margin: 4px 2px;
            cursor: pointer;
        }
        .button1:hover {
            background-color: #4CAF50;
            color: white;
            transform: scale(1.05);
            transition: transform 0.2s;
        }

        .button2 {
            background-color: darkslategray;
            color: white;
            border: none;
            padding: 10px 10px;
            text-align: center;
            font-size: 16px;
            margin: 4px 2px;
            cursor: pointer;
        }
        .button2:hover {
            background-color: black;
            color: white;
            transform: scale(1.05);
            transition: transform 0.2s;
        }

    </style>
</head>

<body>
<header>
</header>

<div class="sidenav">
        <a href="Home2.php">
            <img src="pics/whitelogo.png" alt="Logo" class="logo"><br>
        </a>
        <?php
        $categories = [
            "Action Camera" => "page1.php",
            "Digital Camera" => "page2.php",
            "Film Camera" => "page3.php",
            "Professional Camera" => "page4.php",
            "Studio and Broadcast" => "page5.php",
            "Accessories" => "page6.php"
        ];

        foreach ($categories as $name => $link) {
            echo "<a href='$link'>$name</a>";
        }
        ?>
    </div>
    <div class="main">
        <h1>📸 Welcome to ABC-DB! </h1>
        <p>Your one-stop shop for all things photography!
        <br>
        From cutting-edge cameras to essential accessories like batteries, tripods, and lenses — we’ve got everything you need to capture life’s best moments.
        <br>
        Explore our collection of top-tier gear and let your creativity shine through every shot.</p>

        <div class="checkoutBox">
            <div class="checkoutButton">
                <form action="">
                    <h2>Want to Shop?</h2>
                    <center><button class="button1" >Sign Up</button>
                    <button class="button2">Sign In</button></center>
                </form>
            </div>
        </div>
    </div>

    <footer>
        <p>&copy; 2025 ABC|DB. All rights reserved.</p>
    </footer>
</body>
</html>