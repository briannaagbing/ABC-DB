<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ABC|DB - Company</title>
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
            padding: 10px 0;
            position: fixed;
            bottom: 0;
            width: 100%;
        }

        .main {
            margin-left: 210px;
            padding: 20px;
        }

        .logo {
            width: 150px;
            margin: 0 auto;
            display: block;
        }

        p {
            text-align: justify;
            text-justify: inter-word;
        }
    </style>
</head>
<body>
    <header></header>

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
        <h1>About ABC|DB</h1>
        <p>
        ABC|DB is a dedicated e-commerce platform specializing in cameras and camera accessories. Established to meet the growing demand for high-quality imaging products, ABC|DB caters to photography enthusiasts, professional content creators, and businesses alike. Our online store offers a comprehensive range of products—from DSLR and mirrorless cameras to essential accessories such as lenses, tripods, lighting equipment, and more. With a focus on quality, reliability, and customer satisfaction, ABC|DB is committed to delivering a seamless shopping experience and becoming a trusted name in the camera industry.
        </p>
        <br>

        <h1>Mission</h1>
        <p>
        Our mission at ABC|DB is to provide customers with exceptional camera products and accessories through a convenient, reliable, and customer-centric e-commerce platform. We strive to support and empower individuals and professionals in capturing high-quality visual content by offering products that meet both creative and technical needs.
        </p>
        <br>

        <h1>Vision</h1>
        <p>
        At ABC|DB, our vision is to shape the future of digital imaging by becoming the most trusted and innovative e-commerce brand in the camera industry. We aim to continuously evolve with technology, offer exceptional value, and set new standards in customer experience—enabling creators at all levels to unlock their full potential through access to the best equipment and expert support.
        </p>
    </div>

    <footer>
        <p>&copy; 2023 ABC|DB. All rights reserved.</p>
    </footer>
</body>
</html>