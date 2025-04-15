<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>ABC | DB</title>
  <link rel="icon" type="image/png" href="pics/whitelogo.png">
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }
    body {
      font-family: Arial, sans-serif;
      color: #333;
      background-color: #fff;
      width: 100vw;
      overflow-x: hidden;
    }
    header, footer {
      width: 100%;
      padding: 1rem 2rem;
      background: #5f6c5a;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
    }
    nav a {
        justify-content: center;
        margin: 0 3rem;
        text-decoration: none;
        color: #333;
    }
    nav a:hover {
        color: white;
    }
    .initialPic {
      display: flex;
      align-items: center;
      justify-content: center;
      position: absolute;
      top: 50%;
      left: 50%;
      
    }
    .section {
      padding: 4rem 2rem;
      max-width: 1200px;
      margin: auto;
    }
    .section h1 {
        font-family: 'Times New Roman', Times, serif;
        font-size: 5rem;
    }
    .section h2 {
      font-size: 2rem;
      margin-bottom: 1rem;
    }
    .section p {
      margin-bottom: 1rem;
      line-height: 1.6;
    }
    .features, .colors {
      display: flex;
      flex-wrap: wrap;
      gap: 2rem;
      justify-content: center;
      align-items: center;
    }
    .features img, .colors img {
      max-width: 600px;
      width: 100%;
    }
    button {
      background: black;
      color: white;
      padding: 0.5rem 1.5rem;
      border: none;
      cursor: pointer;
      font-size: 1rem;
      margin-top: 1rem;
    }
    .footer-links {
      display: flex;
      justify-content: center;
      gap: 1rem;
      margin-top: 1rem;
    }
    .headerTitle{
        color: white;
       }
    .logo{
            width: 100px; 
            display: block; 
        }
    .homePage {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .homePage img {
        width: 100vw;
        height: 100vh;
        object-fit: cover;
        opacity: 0.5
    }
    .homePage h1 {
        font-size: 3rem;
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
    <div class="headerTitle">
        <a href="Home2.php">
            <img src="pics/whitelogo.png" alt="Logo" class="logo"><br>
        </a>
    </div>
    <nav>
      <a href="#">ABC | DB</a>
      <a href="#">Action</a>
      <a href="#">Digital</a>
      <a href="#">Film</a>
      <a href="#">Professional</a>
      <a href="#">Studio</a>
      <a href="#">Accessories</a>
    </nav>
  </header>
    
  <div class="homePage">
    <img src="pics/homePage.jpg" alt="homePage" class="homePage"><br>
    <div class="initialPic">
        <h1>ABC | DB</h1>
    </div>
</div>


    <div class="section">
        <h1>Welcome to ABC-DB! </h1>
        <br>
        <br>
        <p>Your one-stop shop for all things photography!
        From cutting-edge cameras to essential accessories like batteries, tripods, and lenses — we’ve got everything you need to capture life’s best moments.
        <br>
        Explore our collection of top-tier gear and let your creativity shine through every shot.</p>
    </div>
    
  <section class="section">
    <h2>Action Camera</h2>
    <p>
    Compact, rugged, and built for adventure, action cameras capture every twist and turn with high frame rates and robust waterproof designs, perfect for sports and outdoor activities.
    </p>
    <div class="features">
        <a href="page1.php">
            <img src="pics/A102_1.jpg" alt="A102_1">
        </a>

      <div>
        <p><strong>0.35 mm</strong> Ultra dünn</p>
        <p><strong>5 g</strong> Ultra leicht</p>
        <p><strong>360°</strong> Rundumschutz</p>
      </div>
    </div>
  </section>

  <section class="section">
    <h2>Digital Camera</h2>
    <p>
    Compact, rugged, and built for adventure, action cameras capture every twist and turn with high frame rates and robust waterproof designs, perfect for sports and outdoor activities.
    </p>
    <div class="features">
        <a href="page1.php">
            <img src="pics/D101_1.png" alt="D101_1">
        </a>

      <div>
        <p><strong>0.35 mm</strong> Ultra dünn</p>
        <p><strong>5 g</strong> Ultra leicht</p>
        <p><strong>360°</strong> Rundumschutz</p>
      </div>
    </div>
  </section>

  <section class="section">
    <h2>Film Camera</h2>
    <p>
    Compact, rugged, and built for adventure, action cameras capture every twist and turn with high frame rates and robust waterproof designs, perfect for sports and outdoor activities.
    </p>
    <div class="features">
        <a href="page1.php">
            <img src="pics/A102_1.jpg" alt="A101_1">
        </a>

      <div>
        <p><strong>0.35 mm</strong> Ultra dünn</p>
        <p><strong>5 g</strong> Ultra leicht</p>
        <p><strong>360°</strong> Rundumschutz</p>
      </div>
    </div>
  </section>

  <section class="section">
    <h2>Professional Camera</h2>
    <p>
    Compact, rugged, and built for adventure, action cameras capture every twist and turn with high frame rates and robust waterproof designs, perfect for sports and outdoor activities.
    </p>
    <div class="features">
        <a href="page1.php">
            <img src="pics/A102_1.jpg" alt="A101_1">
        </a>

      <div>
        <p><strong>0.35 mm</strong> Ultra dünn</p>
        <p><strong>5 g</strong> Ultra leicht</p>
        <p><strong>360°</strong> Rundumschutz</p>
      </div>
    </div>
  </section>

  <section class="section">
    <h2>Studio and Broadcast</h2>
    <p>
    Compact, rugged, and built for adventure, action cameras capture every twist and turn with high frame rates and robust waterproof designs, perfect for sports and outdoor activities.
    </p>
    <div class="features">
        <a href="page1.php">
            <img src="pics/A102_1.jpg" alt="A101_1">
        </a>

      <div>
        <p><strong>0.35 mm</strong> Ultra dünn</p>
        <p><strong>5 g</strong> Ultra leicht</p>
        <p><strong>360°</strong> Rundumschutz</p>
      </div>
    </div>
  </section>

  <section class="section">
    <h2>DESIGN TRIFFT FUNKTION.</h2>
    <ul>
      <li>Beeindruckende Kratzresistenz</li>
      <li>360° Kompatibilität</li>
      <li>Hergestellt aus exklusiven Materialien</li>
      <li>Spezielle, griffige matte Oberfläche</li>
      <li>Material: PP (Polypropylen)</li>
      <li>Ultra dünn: 0.35 mm</li>
      <li>Ultra leicht: 4 g - 6 g</li>
    </ul>
    <button>Jetzt shoppen</button>
  </section>

  <div class="checkoutBox">
            <div class="checkoutButton">
                <form action="">
                    <h2>Want to Shop?</h2>
                    <center><button class="button1" >Sign Up</button>
                    <button class="button2">Sign In</button></center>
                </form>
            </div>
        </div>

  <footer>
    <div class="footer-links">
      <a href="#">Impressum</a>
      <a href="#">Datenschutz</a>
      <a href="#">AGB</a>
    </div>
    <div>
      <a href="#"><img src="facebook-icon.png" alt="Facebook"></a>
      <a href="#"><img src="instagram-icon.png" alt="Instagram"></a>
    </div>
    <p>STYLEOBJECT</p>
  </footer>
</body>
</html>
