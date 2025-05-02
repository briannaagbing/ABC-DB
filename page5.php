<?php
session_start();

// --- Configuration & DB Connection ---
$host = "localhost"; $username = "root"; $password = ""; $database = "ABC_DB";
$pdo = null; $dbError = ''; $products = [];
$category_id = 1; // Example
$category_name = "Studio and Broadcast Cameras"; // Example
$userFirstName = 'Guest'; // Default

try {
    // Establish PDO connection
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ]);

    // --- Fetch User's First Name if Logged In ---
    if (isset($_SESSION['user_id'])) {
        $userIdForGreeting = $_SESSION['user_id'];
        try {
            $stmtName = $pdo->prepare("SELECT First_name FROM UserTable WHERE User_ID = :userId LIMIT 1");
            $stmtName->bindParam(':userId', $userIdForGreeting, PDO::PARAM_INT);
            $stmtName->execute();
            $fetchedName = $stmtName->fetchColumn();
            if ($fetchedName) { $userFirstName = htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8'); }
            else { $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8'); }
        } catch (PDOException $nameError) { error_log("Error fetching user first name: " . $nameError->getMessage()); $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'Guest', ENT_QUOTES, 'UTF-8'); }
    }

    // --- Fetch Products for the current category ---
    $sql = "SELECT p.Product_ID, p.Product_name, p.Price, p.Stock, i.Img_1, i.Img_2, i.Img_3, i.Img_4, d.Dimension, d.Features FROM ProductTable p LEFT JOIN ImageTable i ON p.Product_ID = i.Product_ID LEFT JOIN DescriptionTable d ON p.Product_ID = d.Product_ID WHERE p.Category_ID = :category_id";
    $isFetchRequest = isset($_GET['fetch']) && $_GET['fetch'] === 'true';
    if ($isFetchRequest) { $searchTerm = "%" . ($_GET['q'] ?? '') . "%"; $sql .= " AND p.Product_name LIKE :searchTerm"; $stmt = $pdo->prepare($sql); $stmt->bindParam(':category_id', $category_id, PDO::PARAM_INT); $stmt->bindParam(':searchTerm', $searchTerm, PDO::PARAM_STR); }
    else { $stmt = $pdo->prepare($sql); $stmt->bindParam(':category_id', $category_id, PDO::PARAM_INT); }
    $stmt->execute(); $products = $stmt->fetchAll();
    if ($isFetchRequest) { header('Content-Type: application/json'); echo json_encode($products); exit; }

} catch (PDOException $e) {
    $dbError = "Database Connection or Query Failed: " . $e->getMessage(); error_log("Product Page DB Error (Cat ID: $category_id): " . $e->getMessage()); if (stripos($e->getMessage(), 'Stock') !== false) { $dbError .= "<br><b>Note:</b> The 'Stock' column might be missing..."; } if ($isFetchRequest) { http_response_code(500); echo json_encode(["error" => $dbError]); exit; } $products = [];
}

// --- Sidenav Data ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ABC|DB - <?= htmlspecialchars($category_name) ?></title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        /* --- Base Styles --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; } *, *:before, *:after { box-sizing: inherit; } body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; }
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1001; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { min-width: 50px; } /* Adjusted */
        .header-left span { font-weight: bold; font-size: 1.1em; vertical-align: middle; } /* Style for Greeting */
        .header-right { display: flex; align-items: center; gap: 10px; /* Adjusted gap */ }
        header input[type="text"] { padding: 8px 12px; border: 1px solid #555; border-radius: 5px; font-size: 14px; width: 180px; /* Adjusted width */ background-color: #444; color: white; }
        header input[type="text"]:focus { border-color: #eee; outline: none; background-color: #555; }
        .nav-button { background-color: transparent; color: white; border: none; padding: 8px 12px; border-radius: 5px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; transition: background-color 0.2s ease; }
        .nav-button i { font-size: 1.2em; } .nav-button:hover, .nav-button.active { background-color: rgba(255, 255, 255, 0.1); }
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; }
        .sidenav .logo-container { padding: 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
        .sidenav .logo { max-width: 70%; height: auto; } .sidenav-links { flex-grow: 1; overflow-y: auto; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease; white-space: normal; word-wrap: break-word; overflow-wrap: break-word; border-left: 3px solid transparent; }
        .sidenav a span{ display: inline-block; line-height: 1.3; } .sidenav a i { width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; margin-top: 0.15em; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; } .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        .sidenav .about-section {
            padding-top: 10px; /* Space above */
            margin-top: 10px; /* More space */
            border-top: 1px solid #444; /* Separator */
            flex-shrink: 0;
        }
        .sidenav .about-section a {
             color: #adb5bd; /* Lighter grey color */
        }
         .sidenav .about-section a:hover {
             color: #fff;
             background-color: rgba(255, 255, 255, 0.05);
             border-left-color: #6c757d;
         }
        .sidenav .ask-us-section {
            padding-top: 10px; /* Space above */
            margin-top: 10px; /* Space after category links */
            border-top: 1px solid #444; /* Separator */
            flex-shrink: 0;
        }
        .sidenav .ask-us-section a {
             color: #adb5bd; /* Same style as About */
        }
         .sidenav .ask-us-section a:hover {
             color: #fff;
             background-color: rgba(255, 255, 255, 0.05);
             border-left-color: #6c757d;
         }
        .sidenav .about-section {
            padding-top: 10px; /* Space above */
            margin-top: 10px; /* More space */
            border-top: 1px solid #444; /* Separator */
            flex-shrink: 0;
        }
        .sidenav .about-section a {
             color: #adb5bd; /* Lighter grey color */
        }
         .sidenav .about-section a:hover {
             color: #fff;
             background-color: rgba(255, 255, 255, 0.05);
             border-left-color: #6c757d;
         }
        .sidenav .logout-section { /* No margin-top needed now */ padding-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        .sidenav .logout-section a { color: #ffc107; }
        .sidenav .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; }
        .main { margin-left: 190px; padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); }
        .main h1 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .container { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 25px; }
        .card { border: 1px solid #ddd; background-color: #fff; padding: 15px; border-radius: 8px; box-sizing: border-box; cursor: pointer; transition: transform 0.2s ease, box-shadow 0.2s ease; display: flex; flex-direction: column; overflow: hidden; }
        .card:hover { transform: translateY(-5px); box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1); }
        .card img { object-fit: contain; object-position: center; height: 200px; width: 100%; margin-bottom: 10px; }
        .card h3 { font-size: 1.1em; margin-bottom: 8px; color: #333; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-height: 1.2em; }
        .price { font-weight: bold; color: #d9534f; font-size: 1.1em; margin-bottom: 5px; }
        .stock-info { font-size: 0.85em; margin-bottom: 10px; height: 1.2em; }
        .add-to-cart { background-color: #2e2e2e; color: #fff; border: none; padding: 10px 15px; border-radius: 6px; font-size: 14px; font-weight: 600; cursor: pointer; transition: background-color 0.3s ease, transform 0.2s ease; width: 100%; margin-top: auto; }
        .add-to-cart:hover { background-color: #475243; transform: scale(1.03); } .add-to-cart:active { background-color: #1a1a1a; transform: scale(0.98); } .add-to-cart.btn-secondary { background-color: #6c757d; cursor: not-allowed; }
        #modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.75); justify-content: center; align-items: center; overflow: hidden; }
        #modal-content { background-color: #fff; width: 90%; max-width: 650px; max-height: 85vh; overflow-y: auto; overflow-x: hidden; border-radius: 10px; padding: 25px; position: relative; box-shadow: 0 5px 15px rgba(0,0,0,0.3); display: flex; flex-direction: column; scrollbar-width: thin; scrollbar-color: #555 #e0e0e0; }
        #modal-content::-webkit-scrollbar { width: 8px; } #modal-content::-webkit-scrollbar-thumb { background-color: #555; border-radius: 4px; } #modal-content::-webkit-scrollbar-track { background-color: #f0f0f0; }
        #closeModal { position: absolute; top: 10px; right: 15px; font-size: 28px; font-weight: bold; color: #888; cursor: pointer; line-height: 1; transition: color 0.2s ease; background: none; border: none; padding: 0; }
        #closeModal:hover { color: #333; } #carouselImage { width: 100%; max-height: 350px; object-fit: contain; display: block; margin: 0 auto 15px auto; border-radius: 5px; border: 1px solid #eee; } #carousel-controls { display: flex; justify-content: space-between; margin-bottom: 20px; } #carousel-controls button { padding: 8px 20px; font-size: 14px; cursor: pointer; border: none; background-color: #eee; color: #333; border-radius: 5px; transition: background-color 0.2s ease; } #carousel-controls button:hover { background-color: #ddd; } #modal-details { margin-top: 15px; text-align: left; border-top: 1px solid #eee; padding-top: 15px; } #modal-details h4 { margin-top: 0; } #modal-details p { margin-bottom: 10px; line-height: 1.5; } #modal-details strong { color: #555; } #modalPrice { font-weight: bold; color: #d9534f; font-size: 1.2em; } #modalDimension, #modalFeatures { color: #444; } #modalAddToCart { padding: 12px 20px; margin-top: 20px; background-color: #2e2e2e; color: white; border: none; border-radius: 8px; cursor: pointer; transition: background-color 0.2s, transform 0.1s; font-size: 16px; font-weight: bold; width: 100%; } #modalAddToCart:hover { background-color: #475243; } #modalAddToCart:active { transform: scale(0.98); } #modalAddToCart:disabled { background-color: #aaa; cursor: not-allowed; } .alert { margin-bottom: 20px; }
        /* Responsive Styles */
        @media (max-width: 992px) { .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; } .sidenav .about-section span { display: none; } /* Hide About text too */ .sidenav a { padding: 10px 0; justify-content: center; gap: 0; } .sidenav a i { margin-right: 0; font-size: 1.5em; } .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; } footer { margin-left: 60px; width: calc(100% - 60px); } }
        @media (max-width: 768px) { body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;} header input[type="text"] { width: auto; flex-grow: 1; margin-right: 10px; } .nav-button { padding: 8px 10px; } .sidenav { display: none; } .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h1 { font-size: 1.6em; } .container { grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 15px; } .card img { height: 150px; } #modal-content { width: 95%; max-height: 90vh; padding: 15px; } #carouselImage { max-height: 250px; } footer { margin-left: 0; width: 100%; } }
        @media (max-width: 480px) { .main h1 { font-size: 1.4em; } header input[type="text"] { font-size: 13px; } .nav-button { font-size: 14px; } .nav-button i { font-size: 1.1em; } .container { grid-template-columns: 1fr; } .card img { height: 180px; } #modal-content { padding: 10px; } #closeModal { font-size: 24px; top: 5px; right: 10px; } #carousel-controls button { padding: 6px 15px; font-size: 13px;} #modalAddToCart { padding: 10px 15px; font-size: 15px; } }
    </style>
</head>
<body>

<header>
    <div class="header-left"></div> <div class="header-right">
        <form id="searchForm" style="display: flex; align-items: center;" onsubmit="return false;">
            <input type="text" id="searchInput" placeholder="Search <?= htmlspecialchars($category_name) ?>..." aria-label="Search Products"/>
        </form>
        <a href="userCart.php" class="nav-button <?= ($currentPage === 'userCart.php') ? 'active' : '' ?>" aria-label="View Cart"><i class="bi bi-cart"></i> Cart</a>
        <a href="userOrders.php" class="nav-button <?= ($currentPage === 'userOrders.php') ? 'active' : '' ?>" aria-label="My Orders"><i class="bi bi-box-seam"></i> Orders</a>
        <a href="userAcc.php" class="nav-button <?= ($currentPage === 'userAcc.php') ? 'active' : '' ?>" aria-label="My Account"><i class="bi bi-person-fill"></i> Account</a>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container">
       <a href="Home2.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a>
    </div>
    <div class="sidenav-links">
        <?php
        // Category Links
        foreach ($categories as $name => $link) {
            $isActive = ($link === $currentPage) ? 'active' : '';
            $iconClass = $category_icons[$name] ?? $category_icons['Default'];
            echo "<a href='$link' class='$isActive' title='" . htmlspecialchars($name) . "'>";
            echo "<i class='$iconClass'></i>";
            echo "<span>" . htmlspecialchars($name) . "</span>";
            echo "</a>";
        }
        ?>
    </div>
    <div class="ask-us-section">
         <a href="contact.php" title="Ask Us" class="<?= ($currentPage === 'contact.php') ? 'active' : '' ?>"> <i class="bi bi-question-circle-fill"></i>
             <span>Ask Us</span>
        </a>
    </div>
    <div class="about-section">
         <a href="abcdb.php" title="About Us" class="<?= ($currentPage === 'about.php') ? 'active' : '' ?>">
             <i class="bi bi-info-circle-fill"></i>
             <span>About Us</span>
        </a>
    </div>
    <div class="logout-section">
        <a href="logout.php" title="Logout">
             <i class="bi bi-box-arrow-right"></i>
             <span>Logout</span>
        </a>
    </div>
</div> <div class="main">
     <div style="text-align: center;">
      <h1><?= htmlspecialchars($category_name) ?></h1>
    </div>

     <?php if (!empty($dbError)): ?>
        <div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div>
     <?php endif; ?>

    <div class="container">
    <?php if (empty($products) && empty($dbError)): ?>
        <p class="text-center text-muted w-100">No products found in this category.</p>
    <?php elseif (!empty($products)): ?>
        <?php foreach ($products as $p): ?>
            <?php
                // (Card data extraction remains same)
                $images = array_filter([$p['Img_1'] ?? null, $p['Img_2'] ?? null, $p['Img_3'] ?? null, $p['Img_4'] ?? null]); $jsonImages = htmlspecialchars(json_encode(array_values($images)), ENT_QUOTES, 'UTF-8'); $productName = htmlspecialchars($p['Product_name'] ?? 'Unnamed Product', ENT_QUOTES, 'UTF-8'); $price = number_format((float)($p['Price'] ?? 0), 2); $dimension = htmlspecialchars($p['Dimension'] ?? '', ENT_QUOTES, 'UTF-8'); $features = htmlspecialchars($p['Features'] ?? '', ENT_QUOTES, 'UTF-8'); $image1 = htmlspecialchars($p['Img_1'] ?? 'placeholder.png', ENT_QUOTES, 'UTF-8'); $stock = $p['Stock'] ?? 0; $isOutOfStock = $stock <= 0;
            ?>
            <div class="card" data-images='<?php echo $jsonImages; ?>' data-price="<?= htmlspecialchars($p['Price'] ?? 0) ?>" data-dimension="<?= $dimension ?>" data-features="<?= $features ?>" data-product-id="<?= htmlspecialchars($p['Product_ID'] ?? '') ?>" data-stock="<?= htmlspecialchars($stock) ?>" aria-labelledby="product-title-<?= htmlspecialchars($p['Product_ID'] ?? '') ?>" tabindex="0">
                <img src="pics/<?php echo $image1; ?>" alt="<?php echo $productName; ?>" loading="lazy">
                <h3 id="product-title-<?= htmlspecialchars($p['Product_ID'] ?? '') ?>"><?php echo $productName; ?></h3>
                <p class='price'>₱<?php echo $price; ?></p>
                <div class="stock-info"><?php if ($isOutOfStock): ?><span class="text-danger fw-bold">Out of Stock</span><?php else: ?><span class="text-success">In Stock: <?= $stock ?></span><?php endif; ?></div>
                 <button class="add-to-cart <?= $isOutOfStock ? 'btn-secondary' : '' ?>" data-product-id="<?= htmlspecialchars($p['Product_ID'] ?? '') ?>" aria-label="Add <?php echo $productName; ?> to Cart" <?= $isOutOfStock ? 'disabled' : '' ?> >Add to Cart</button>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
    </div> </div> <div id="modal" role="dialog" aria-modal="true" aria-labelledby="modalProductName" style="display: none;">
     <div id="modal-content">
         <button id="closeModal" aria-label="Close modal">&times;</button>
         <img id="carouselImage" src="" alt="Product Image">
          <div id="carousel-controls">
             <button onclick="prevImage()" aria-label="Previous Image">Prev</button>
             <button onclick="nextImage()" aria-label="Next Image">Next</button>
         </div>
         <div id="modal-details">
             <h4 id="modalProductName" class="mb-3">Product Name</h4>
             <p><strong>Price:</strong> <span id="modalPrice"></span></p>
             <p><strong>Dimension:</strong> <span id="modalDimension"></span></p>
             <p><strong>Features:</strong> <span id="modalFeatures"></span></p>
             <button id="modalAddToCart" aria-label="Add selected item to cart">Add to Cart</button>
         </div>
     </div>
 </div>

<footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved.</p>
</footer>

<script>
    // --- DOM Elements ---
    const modal = document.getElementById('modal'); const modalContent = document.getElementById('modal-content'); const modalImage = document.getElementById('carouselImage'); const closeModalBtn = document.getElementById('closeModal'); const modalPrice = document.getElementById('modalPrice'); const modalProductName = document.getElementById('modalProductName'); const modalDimension = document.getElementById('modalDimension'); const modalFeatures = document.getElementById('modalFeatures'); const modalAddToCart = document.getElementById('modalAddToCart'); const carouselControls = document.getElementById('carousel-controls'); const searchInput = document.getElementById("searchInput"); const productContainer = document.querySelector(".main .container");
    // --- Modal State ---
    let currentImages = []; let currentIndex = 0; let currentProductId = null; let currentProductName = '';
    // --- Functions ---
    function openModal(images, price, dimension, features, productId, productName) { try { currentImages = Array.isArray(images) ? images.filter(img => img).map(img => `pics/${img}`) : []; currentIndex = 0; currentProductId = productId; currentProductName = productName || 'Product'; modalProductName.textContent = currentProductName; modalPrice.textContent = `₱${parseFloat(price || 0).toFixed(2)}`; modalDimension.textContent = dimension || 'N/A'; modalFeatures.textContent = features || 'N/A'; modalAddToCart.setAttribute('aria-label', `Add ${currentProductName} to cart`); const cardElement = document.querySelector(`.card[data-product-id="${productId}"]`); const stock = parseInt(cardElement?.dataset.stock || '0'); modalAddToCart.disabled = (stock <= 0); modalAddToCart.textContent = (stock <= 0) ? 'Out of Stock' : 'Add to Cart'; modalAddToCart.classList.toggle('btn-secondary', stock <= 0); if (currentImages.length > 0) { modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`; modalImage.style.display = 'block'; carouselControls.style.display = currentImages.length > 1 ? 'flex' : 'none'; } else { modalImage.src = 'pics/placeholder.png'; modalImage.alt = 'No image available'; modalImage.style.display = 'block'; carouselControls.style.display = 'none'; } modal.style.display = 'flex'; modalContent.scrollTop = 0; setTimeout(() => { closeModalBtn.focus(); }, 50); } catch (error) { console.error("[ERROR] Error inside openModal:", error); alert("An error occurred opening product details."); modal.style.display = 'none'; } }
    function closeTheModal() { modal.style.display = 'none'; }
    function nextImage() { if (currentImages.length <= 1) return; currentIndex = (currentIndex + 1) % currentImages.length; modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`; }
    function prevImage() { if (currentImages.length <= 1) return; currentIndex = (currentIndex - 1 + currentImages.length) % currentImages.length; modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`; }
    function handleModalAddToCart() { if (!currentProductId || modalAddToCart.disabled) { return; } addToCartRequest(currentProductId); }
    function addToCartRequest(productId) { if (!productId) { console.error("addToCartRequest: No productId."); alert('Could not add item. Product ID missing.'); return; } console.log(`Adding to cart: ${productId}`); fetch('addToCart.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', }, body: `product_id=${encodeURIComponent(productId)}&quantity=1` }).then(res => { if (!res.ok) { throw new Error(`HTTP error! Status: ${res.status}`); } return res.json(); }).then(data => { if (data.error) { alert(`Error: ${data.error}`); console.error('Add to cart server error:', data.error); } else { alert(data.message || 'Item added to cart!'); console.log('Add to cart success:', data); } }).catch(err => { alert('Error adding item to cart. Please check connection or try again.'); console.error('Add to cart fetch error:', err); }); }
    function handleCardClick(event) { const card = event.currentTarget; if (event.target.closest('.add-to-cart')) { return; } try { let images = []; try { images = JSON.parse(card.dataset.images || '[]'); if (!Array.isArray(images)) images = []; } catch (e) { console.error("Error parsing images JSON:", e, card.dataset.images); images = []; } const price = card.dataset.price; const dimension = card.dataset.dimension; const features = card.dataset.features; const productId = card.dataset.productId; const productName = card.querySelector('h3')?.textContent || 'Product'; openModal(images, price, dimension, features, productId, productName); } catch(error) { console.error("[ERROR] Error in handleCardClick:", error); alert("Could not open product details."); } }
    function handleCardAddToCartClick(event) { event.stopPropagation(); const button = event.currentTarget; const productId = button.dataset.productId; addToCartRequest(productId); }
    function handleCardKeydown(event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); handleCardClick(event); } }
    function bindCardClicks() { document.querySelectorAll('.card').forEach(card => { card.removeEventListener('click', handleCardClick); card.removeEventListener('keydown', handleCardKeydown); card.addEventListener('click', handleCardClick); card.addEventListener('keydown', handleCardKeydown); }); }
    function bindAddToCartButtons() { document.querySelectorAll('.add-to-cart:not([disabled])').forEach(button => { button.removeEventListener('click', handleCardAddToCartClick); button.addEventListener('click', handleCardAddToCartClick); }); }
    function updateProductList() { const query = searchInput.value; const fetchUrl = `${window.location.pathname}?fetch=true&q=${encodeURIComponent(query)}&cat=${<?php echo $category_id; ?>}`; /* Pass category ID */ console.log(`Searching for: ${query}`); fetch(fetchUrl).then(response => { if (!response.ok) { throw new Error(`HTTP error! status: ${response.status}`); } return response.json(); }).then(data => { productContainer.innerHTML = ""; if (data.error) { productContainer.innerHTML = `<p class='text-danger'>Error: ${data.error}</p>`; return; } if (!Array.isArray(data)) { throw new Error("Invalid data format"); } if (data.length === 0) { productContainer.innerHTML = `<p class='text-muted w-100 text-center'>No products matching "${htmlspecialchars(query, ENT_QUOTES)}" found in this category.</p>`; return; } data.forEach(p => { const images = [p.Img_1, p.Img_2, p.Img_3, p.Img_4].filter(img => img); const jsonImages = JSON.stringify(images); const productName = p.Product_name || 'Unnamed Product'; const price = parseFloat(p.Price || 0).toFixed(2); const dimension = p.Dimension || ""; const features = p.Features || ""; const image1 = p.Img_1 || 'placeholder.png'; const productId = p.Product_ID; const stock = parseInt(p.Stock || '0'); const isOutOfStock = stock <= 0; const card = document.createElement("div"); card.className = "card"; card.dataset.images = jsonImages; card.dataset.price = p.Price || '0'; card.dataset.dimension = dimension; card.dataset.features = features; card.dataset.productId = productId; card.dataset.stock = stock; card.setAttribute('aria-labelledby', `product-title-${productId}`); card.setAttribute('tabindex', '0'); let stockHTML = `<div class="stock-info">${isOutOfStock ? '<span class="text-danger fw-bold">Out of Stock</span>' : `<span class="text-success">In Stock: ${stock}</span>`}</div>`; let buttonHTML = `<button class="add-to-cart ${isOutOfStock ? 'btn-secondary' : ''}" data-product-id="${productId}" aria-label="Add ${productName} to Cart" ${isOutOfStock ? 'disabled' : ''}>Add to Cart</button>`; card.innerHTML = `<img src="pics/${image1}" alt="${productName}" loading="lazy"><h3 id="product-title-${productId}">${productName}</h3><p class='price'>₱${price}</p>${stockHTML}${buttonHTML}`; productContainer.appendChild(card); }); bindCardClicks(); bindAddToCartButtons(); }).catch(error => { console.error("Search Fetch error:", error); productContainer.innerHTML = `<p class='text-danger'>Error loading results: ${error.message}.</p>`; }); }
    // --- Event Listeners Initialization ---
    document.addEventListener('DOMContentLoaded', () => { closeModalBtn.addEventListener('click', closeTheModal); modalAddToCart.addEventListener('click', handleModalAddToCart); window.addEventListener('click', (event) => { if (event.target === modal) { closeTheModal(); } }); window.addEventListener('keydown', (event) => { if (event.key === 'Escape' && modal.style.display === 'flex') { closeTheModal(); } }); let searchTimeout; searchInput.addEventListener("input", () => { clearTimeout(searchTimeout); searchTimeout = setTimeout(updateProductList, 300); }); bindCardClicks(); bindAddToCartButtons(); console.log('Initial listeners bound.'); });
</script>

</body>
</html>