<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ABC|DB - Action Camera</title>
    <style>
        body {
            font-family: Arial, sans-serif;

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
            left: -150px;
            background-color: #5f6c5a;
            padding-top: 50px;
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;

            transition: left 0.3s ease;
            overflow-x: hidden;
            padding: 10px;
        }
        .sidenav:hover {
        left: 0;
        }
        .sidenav a {
            padding: 10px 15px;
            text-decoration: none;
            font-size: 18px;
            color: white;
            display: block;
        }
        .sidenav a:hover {
            background-color: #575757;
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

        .divbutton{
            position: absolute; 
            top: 120px; 
            right: 20px; 
            padding: 10px; 
            border: 1px solid #ccc; 
            box-shadow: 2px 2px 5px rgba(0, 0, 0, 0.2); 
            border-radius: 5px; 
            background-color: #f9f9f9;
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;

        }

        .button1{
            margin: 5px; 
            padding: 10px 15px; 
            font-size: 16px; 
            cursor: pointer; 
            background-color: #4CAF50; 
            color: white; 
            border: none; 
            border-radius: 3px;
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;

        }
        .button2{
            margin: 5px; 
            padding: 10px 15px; 
            font-size: 16px; 
            cursor: pointer; 
            background-color: #008CBA; 
            color: white; 
            border: none; 
            border-radius: 3px;
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;

        }

        .logo{
            width: 150px; 
            margin: 0 auto; 
            display: block; 
            padding-bottom: 20px;
        }

        .container { display: flex; flex-wrap: wrap; gap: 20px;}
        .card { border: 1px solid #ddd; padding: 20px; border-radius: 10px; width: calc(33.33% - 20px);  box-sizing: border-box; }
        .card img { width: 100%; height: auto; }
        .card h3 { margin-top: 10px; }
        .card ul { padding-left: 20px; }
        .price { font-weight: bold; color: #d9534f; }

    </style>
</head>

        <!-- /** array for products */  -->
        <?php
        $products = [
            [
                'name' => 'EOS R8 (RF24-50mm f/4.5-6.3 IS STM)',
                'image' => 'eos_r8_24-50mm.jpg',
                'description' => [
                    'Approx. 24.2MP full-frame CMOS sensor & approx. 461g',
                    '4K 60p (6K oversampled) with Canon Log 3 & FHD 180p',
                    'Up to 40 fps & EOS iTR AF X'
                ],
                'price' => '₱112,998.00'
            ],
            [
                'name' => 'EOS R8 (Body)',
                'image' => 'eos_r8_body.jpg',
                'description' => [
                    'Approx. 24.2MP full-frame CMOS sensor & approx. 461g',
                    '4K 60p (6K oversampled) with Canon Log 3 & FHD 180p',
                    'Up to 40 fps & EOS iTR AF X'
                ],
                'price' => '₱98,998.00'
            ],
            [
                'name' => 'EOS R6 Mark II (RF24-105mm f/4-7.1 IS STM)',
                'image' => 'eos_r6_markii.jpg',
                'description' => [
                    'Approx. 24.2MP full-frame CMOS sensor',
                    '6K RAW HDMI out, 4K 60p (6K Oversampling) & FHD 180p',
                    'Up to 40 fps & up to 8 stops image stabilization'
                ],
                'price' => '₱168,998.00'
            ],
            [
                'name' => 'Ricoh THETA X 360 Degree Spherical Camera',
                'image' => 'eos_r6_markii.jpg',
                'description' => [
                    '5.7K video and high-quality 360-degree stills',
                    '1/2.3-inch CMOS sensor',
                    '2.25-inch touchscreen for control',
                    'Advanced stitching algorithms for seamless 360 images'
                ],
                'price' => '₱36,850.30'
            ],
            [
                'name' => 'AKASO V50 Pro',
                'image' => 'eos_r6_markii.jpg',
                'description' => [
                    '4K/30fps video recording',
                    '2-inch touchscreen',
                    'Waterproof up to 131 feet with case',
                    'Built-in WiFi and HDMI output'
                ],
                'price' => '₱8,645.00'
            ],
            [
                'name' => 'Insta360 Ace Pro 2',
                'image' => 'eos_r6_markii.jpg',
                'description' => [
                    '5.7K video resolution',
                    '360-degree camera',
                    'FlowState stabilization',
                    'Dual-lens design for immersive footage',
                    'Waterproof up to 10 meters'
                ],
                'price' => '₱22,090.00'
            ],
            [
                'name' => 'DJI Osmo Action 4',
                'image' => 'eos_r6_markii.jpg',
                'description' => [
                    '4K/120fps video, 1080p/240fps for slow motion',
                    '155° field of view',
                    'Front and rear screens',
                    'RockSteady stabilization',
                    'Waterproof to 11 meters'
                ],
                'price' => '₱22,790.00'
            ],
            [
                'name' => 'DJI OSMO Pocket 3',
                'image' => 'eos_r6_markii.jpg',
                'description' => [
                    '4K/60fps video, 12MP photos',
                    'Compact, pocket-sized design',
                    '3-axis motorized gimbal for stabilization',
                    '1/1.7-inch sensor',
                    'Intelligent shooting modes (ActiveTrack, Timelapse)'
                ],
                'price' => '₱21,930.00'
            ],
            [
                'name' => 'SJCAM SJ8 Pro',
                'image' => 'eos_r6_markii.jpg',
                'description' => [
                    '4K/60fps video resolutions',
                    '12MP photos',
                    '2.33-inch touchscreen',
                    'EIS for steady footage',
                    'Waterproof up to 30 meters with case'
                ],
                'price' => '₱13,650.00'
            ],
            [
                'name' => 'GoPro HERO 13 Black',
                'image' => 'eos_r6_markii.jpg',
                'description' => [
                    '5.3K/60fps video resolution',
                    '27MP photos',
                    '2.27-inch front and rear touchscreens',
                    'HyperSmooth 6.0 stabilization',
                    'Waterproof up to 33 feet (10 meters) without a case'
                ],
                'price' => '₱25,990.00'
            ]
        ];
        ?>


<body>
    <header>
    </header>

    <div class="sidenav">
        <img src="logo-placeholder.png" alt="Logo" class="logo"><br>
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

    <div class="container">
        <?php foreach ($products as $product): ?>
            <div class="card">
                <img src="images/<?= $product['image']; ?>" alt="<?= $product['name']; ?>">
                <h3><?= $product['name']; ?></h3>
                <ul>
                    <?php foreach ($product['description'] as $desc): ?>
                        <li><?= $desc; ?></li>
                    <?php endforeach; ?>
                </ul>
                <p class="price">RRP <?= $product['price']; ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <footer>
        <p>&copy; 2025 ABC|DB. All rights reserved.</p>
    </footer>
</body>

</html>