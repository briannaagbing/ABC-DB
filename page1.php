<?php
// --- PHP Code remains the same ---
session_start();
$host = "localhost"; $username = "root"; $password = ""; $database = "ABC_DB";
$category_id = 1;
try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $sql = "SELECT p.Product_ID, p.Product_name, p.Price, i.Img_1, i.Img_2, i.Img_3, i.Img_4,
                   d.Dimension, d.Features
            FROM ProductTable p
            LEFT JOIN ImageTable i ON p.Product_ID = i.Product_ID
            LEFT JOIN DescriptionTable d ON p.Product_ID = d.Product_ID
            WHERE p.Category_ID = :category_id";
    $isFetchRequest = isset($_GET['fetch']) && $_GET['fetch'] === 'true';
    if ($isFetchRequest) {
        $searchTerm = "%" . ($_GET['q'] ?? '') . "%";
        $sql .= " AND p.Product_name LIKE :searchTerm";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':category_id', $category_id, PDO::PARAM_INT);
        $stmt->bindParam(':searchTerm', $searchTerm, PDO::PARAM_STR);
    } else {
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':category_id', $category_id, PDO::PARAM_INT);
    }
    $stmt->execute();
    $products = $stmt->fetchAll();
    if ($isFetchRequest) {
        header('Content-Type: application/json');
        echo json_encode($products);
        exit;
    }
} catch (PDOException $e) {
    if ($isFetchRequest) {
        header('Content-Type: application/json'); http_response_code(500); echo json_encode(["error" => "Database error: " . $e->getMessage()]); exit;
    } else {
        die("Connection failed or query error: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ABC|DB - Action Camera</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

    <style>
        /* --- General, Header, Sidenav, Footer Styles (Keep as before) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        body { display: flex; flex-direction: column; min-height: 100vh; }
        header { background-color: #2e2e2e; color: white; padding: 15px 20px; position: fixed; top: 0; width: 100%; z-index: 1000; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; }
        .header-left { } .header-right { display: flex; align-items: center; gap: 15px; }
        header input[type="text"] { padding: 8px 12px; border: 1px solid #555; border-radius: 5px; font-size: 14px; width: 200px; background-color: #444; color: white; }
        header input[type="text"]:focus { border-color: #eee; outline: none; background-color: #555; }
        .cartButton, .accButton { background-color: transparent; color: white; border: none; padding: 8px 12px; border-radius: 5px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; transition: background-color 0.2s ease; }
        .cartButton i, .accButton i { font-size: 1.2em; } .cartButton:hover, .accButton:hover { background-color: rgba(255, 255, 255, 0.1); } .cartButton:active, .accButton:active { background-color: rgba(255, 255, 255, 0.2); transform: scale(0.98); }
        .sidenav { position: fixed; top: 0; left: 0; height: 100%; width: 180px; background-color: #2e2e2e; padding-top: 20px; overflow-y: auto; overflow-x: hidden; z-index: 1999; border-right: 1px solid #444; } .sidenav .logo-container { padding: 10px 15px 20px 15px; text-align: center; } .sidenav .logo { max-width: 80%; height: auto; } .sidenav a { padding: 12px 15px; text-decoration: none; font-size: 16px; color: white; display: block; transition: background-color 0.2s ease, transform 0.2s ease; } .sidenav a:hover { background-color: rgba(255, 255, 255, 0.14); transform: translateX(5px); } .sidenav a.active { background-color: rgba(255, 255, 255, 0.2); font-weight: bold; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; width: 100%; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; }

        /* --- Main Content & Card Grid --- */
        .main { margin-left: 180px; padding: 30px 20px 60px 20px; box-sizing: border-box; flex: 1; margin-top: 60px; /* Adjust if header height changes */ }
        .main h1 { margin-bottom: 25px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; }

        .container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 25px;
        }

        .card {
            border: 1px solid #ddd;
            background-color: #fff;
            padding: 15px;
            border-radius: 8px;
            box-sizing: border-box;
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            display: flex; /* Use flexbox for layout */
            flex-direction: column; /* Stack vertically */
            overflow: hidden; /* Prevent content spillover */
        }
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
        }

        .card img {
        object-fit: contain;
        object-position: center;
        }

         .card h3 {
            font-size: 1.1em;
            margin-bottom: 8px;
            color: #333;
            /* Handle long text */
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            min-height: 1.2em; /* Ensure min height */
         }

        .price {
            font-weight: bold;
            color: #d9534f;
            font-size: 1.1em;
            margin-bottom: 12px;
         }

        .add-to-cart {
            background-color: #2e2e2e; color: #fff; border: none; padding: 10px 15px; border-radius: 6px; font-size: 14px; font-weight: 600; cursor: pointer; transition: background-color 0.3s ease, transform 0.2s ease; width: 100%;
            margin-top: auto; /* Push to bottom */
        }
        .add-to-cart:hover { background-color: #475243; transform: scale(1.03); }
        .add-to-cart:active { background-color: #1a1a1a; transform: scale(0.98); }


        /* --- Modal Styles --- */
        #modal {
            display: none; /* Default: hidden. JS sets to 'flex' */
            position: fixed;
            z-index: 9999; /* Increased z-index */
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.75); /* Slightly darker */

            /* Flexbox Centering (CRITICAL) */
            justify-content: center; /* Horizontal Center */
            align-items: center;    /* Vertical Center */
            /* Centering depends on parent (this element) having display: flex */

            overflow: hidden; /* Prevent body scroll when modal is open */
            opacity: 1; /* Explicitly ensure it's not transparent */
            visibility: visible; /* Explicitly ensure it's visible */
            transition: opacity 0.2s ease; /* Optional: fade effect */
        }

        #modal-content {
            background-color: #fff;
            width: 90%;
            max-width: 650px;
            max-height: 85vh;
            overflow-y: auto; /* Enable scroll *within* the content box */
            overflow-x: hidden;
            border-radius: 10px;
            padding: 25px;
            position: relative; /* Needed for absolute positioning of close button */
            box-shadow: 0 5px 15px rgba(0,0,0,0.3);
            display: flex;
            flex-direction: column;

             /* Scrollbar Styling */
            scrollbar-width: thin; scrollbar-color: #555 #e0e0e0;
             /* Explicit visibility/opacity/transform defaults */
             opacity: 1;
             visibility: visible;
             transform: none; /* Reset any potential transforms */
        }
        #modal-content::-webkit-scrollbar { width: 8px; }
        #modal-content::-webkit-scrollbar-thumb { background-color: #555; border-radius: 4px; }
        #modal-content::-webkit-scrollbar-track { background-color: #f0f0f0; }

        #closeModal { position: absolute; top: 10px; right: 15px; font-size: 28px; font-weight: bold; color: #888; cursor: pointer; line-height: 1; transition: color 0.2s ease; background: none; border: none; padding: 0;}
        #closeModal:hover { color: #333; }

        #carouselImage { width: 100%; max-height: 350px; object-fit: contain; display: block; margin: 0 auto 15px auto; border-radius: 5px; border: 1px solid #eee; }
        #carousel-controls { display: flex; justify-content: space-between; margin-bottom: 20px; }
        #carousel-controls button { padding: 8px 20px; font-size: 14px; cursor: pointer; border: none; background-color: #eee; color: #333; border-radius: 5px; transition: background-color 0.2s ease; }
        #carousel-controls button:hover { background-color: #ddd; }
        #modal-details { margin-top: 15px; text-align: left; border-top: 1px solid #eee; padding-top: 15px; }
        #modal-details p { margin-bottom: 10px; line-height: 1.5; } #modal-details strong { color: #555; }
        #modalPrice { font-weight: bold; color: #d9534f; font-size: 1.2em; } #modalDimension, #modalFeatures { color: #444; }
        #modalAddToCart { padding: 12px 20px; margin-top: 20px; background-color: #2e2e2e; color: white; border: none; border-radius: 8px; cursor: pointer; transition: background-color 0.2s, transform 0.1s; font-size: 16px; font-weight: bold; width: 100%; }
        #modalAddToCart:hover { background-color: #475243; } #modalAddToCart:active { transform: scale(0.98); }
        .sidenav a i {
            margin-right: 8px; /* Adjust spacing as needed */
            /* Optional: Adjust vertical alignment if needed */
            /* vertical-align: middle; */
         }

        /* --- Responsive Styles (Keep as before) --- */
         @media (max-width: 768px) { .sidenav { width: 100%; height: auto; position: static; border-right: none; border-bottom: 1px solid #444; display: flex; overflow-x: auto; padding-top: 0; } .sidenav .logo-container { display: none; } .sidenav a { padding: 10px 12px; white-space: nowrap; border-right: 1px solid #444; } .sidenav a:last-child { border-right: none; } .sidenav a:hover { transform: none; } .main { margin-left: 0; padding: 20px 15px 40px 15px; margin-top: 0; } header { padding: 10px 15px; flex-direction: column; align-items: stretch; position: static; } .header-right { margin-top: 10px; justify-content: space-between; width: 100%; } header input[type="text"] { width: auto; flex-grow: 1; margin-right: 10px; } .cartButton, .accButton { padding: 8px 10px; } .container { grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 15px; } .card img { height: 150px; } #modal-content { width: 95%; max-height: 90vh; padding: 15px; } #carouselImage { max-height: 250px; } }
         @media (max-width: 480px) { .container { grid-template-columns: 1fr; } .card img { height: 180px; } header input[type="text"] { font-size: 13px; } .cartButton, .accButton { font-size: 14px; } .cartButton i, .accButton i { font-size: 1.1em; } #modal-content { padding: 10px; } #closeModal { font-size: 24px; top: 5px; right: 10px; } #carousel-controls button { padding: 6px 15px; font-size: 13px;} #modalAddToCart { padding: 10px 15px; font-size: 15px; } }

    </style>
</head>
<body>

<header>
    <div class="header-left"></div>
    <div class="header-right">
        <form id="searchForm" style="display: flex; align-items: center;" onsubmit="return false;">
            <input type="text" id="searchInput" placeholder="Search Action Cameras..." aria-label="Search Products"/>
        </form>
        <a href="userCart.php" class="cartButton" aria-label="View Cart"><i class="bi bi-cart"></i> Cart</a>
        <a href="userAcc.php" class="accButton" aria-label="My Account"><i class="bi bi-person-fill"></i> Account</a>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container">
       <a href="Home2.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a>
    </div>
    <?php
    $categories = [
        "Action Camera" => "page1.php",
        "Digital Camera" => "page2.php",
        "Film Camera" => "page3.php",
        "Professional Camera" => "page4.php",
        "Studio and Broadcast" => "page5.php",
        "Accessories" => "page6.php"
    ];

    $category_icons = [
        "Action Camera" => "bi bi-camera-video", // Example icon
        "Digital Camera" => "bi bi-camera",       // Example icon
        "Film Camera" => "bi bi-film",           // Example icon
        "Professional Camera" => "bi bi-camera-reels", // Example icon
        "Studio and Broadcast" => "bi bi-camera-video-fill", // Example icon
        "Accessories" => "bi bi-box",             // Example icon
        "Default" => "bi bi-tag-fill"             // Fallback icon
    ];
    $currentPage = basename($_SERVER['PHP_SELF']); // Get current script name

    // Loop remains the same - it will now generate all links
    foreach ($categories as $name => $link) {
        $isActive = ($link === $currentPage) ? 'active' : ''; // Check if it's the current page
        // Get the icon class for this category, use default if not found
        $iconClass = $category_icons[$name] ?? $category_icons['Default'];

        // Echo the link including the <i> tag for the icon
        echo "<a href='$link' class='$isActive' title='" . htmlspecialchars($name) . "'>";
        echo "<i class='$iconClass'></i> "; // Add the icon tag and a space
        echo htmlspecialchars($name); // Add the category name
        echo "</a>";
    }
    ?>
</div>

<div class="main">
    <h1>Action Cameras</h1>
    <div class="container">
    <?php if (empty($products)): ?>
        <p>No action cameras found in this category.</p>
    <?php else: ?>
        <?php foreach ($products as $p): ?>
            <?php /* PHP data extraction remains the same */
                $images = array_filter([$p['Img_1'], $p['Img_2'], $p['Img_3'], $p['Img_4']]);
                $jsonImages = htmlspecialchars(json_encode(array_values($images)), ENT_QUOTES, 'UTF-8');
                $productName = htmlspecialchars($p['Product_name'] ?? 'Unnamed Product', ENT_QUOTES, 'UTF-8');
                $price = number_format((float)($p['Price'] ?? 0), 2);
                $dimension = htmlspecialchars($p['Dimension'] ?? '', ENT_QUOTES, 'UTF-8');
                $features = htmlspecialchars($p['Features'] ?? '', ENT_QUOTES, 'UTF-8');
                $image1 = htmlspecialchars($p['Img_1'] ?? 'placeholder.png', ENT_QUOTES, 'UTF-8');
            ?>
            <div class="card" data-images='<?php echo $jsonImages; ?>' data-price="<?php echo $p['Price'] ?? 0; ?>" data-dimension="<?php echo $dimension; ?>" data-features="<?php echo $features; ?>" data-product-id="<?php echo $p['Product_ID']; ?>" aria-labelledby="product-title-<?php echo $p['Product_ID']; ?>" tabindex="0">
                <img src="pics/<?php echo $image1; ?>" alt="<?php echo $productName; ?>" loading="lazy"> <h3 id="product-title-<?php echo $p['Product_ID']; ?>"><?php echo $productName; ?></h3>
                <p class='price'>₱<?php echo $price; ?></p>
                <button class="add-to-cart" data-product-id="<?php echo $p['Product_ID']; ?>" aria-label="Add <?php echo $productName; ?> to Cart">Add to Cart</button>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
    </div> </div> 
    
    <div id="modal" role="dialog" aria-modal="true" aria-labelledby="modal-title" style="display: none;"> <div id="modal-content">
        <button id="closeModal" aria-label="Close modal">&times;</button>
        <img id="carouselImage" src="" alt="Product Image">
         <div id="carousel-controls">
            <button onclick="prevImage()" aria-label="Previous Image">Prev</button>
            <button onclick="nextImage()" aria-label="Next Image">Next</button>
        </div>
        <div id="modal-details">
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
    // --- DOM Elements (Keep as before) ---
    const modal = document.getElementById('modal');
    const modalContent = document.getElementById('modal-content');
    const modalImage = document.getElementById('carouselImage');
    const closeModalBtn = document.getElementById('closeModal');
    const modalPrice = document.getElementById('modalPrice');
    const modalDimension = document.getElementById('modalDimension');
    const modalFeatures = document.getElementById('modalFeatures');
    const modalAddToCart = document.getElementById('modalAddToCart');
    const carouselControls = document.getElementById('carousel-controls');
    const searchInput = document.getElementById("searchInput");
    const productContainer = document.querySelector(".container");

    // --- Modal State (Keep as before) ---
    let currentImages = []; let currentIndex = 0; let currentProductId = null; let currentProductName = '';

    /** Opens the product detail modal. */
    function openModal(images, price, dimension, features, productId, productName) {
        console.log('[DEBUG] openModal called for product:', productId, productName); // DEBUG
        try {
            currentImages = Array.isArray(images) ? images.filter(img => img).map(img => `pics/${img}`) : [];
            currentIndex = 0;
            currentProductId = productId;
            currentProductName = productName || 'Product';

            console.log('[DEBUG] Updating modal content...'); // DEBUG
            modalPrice.textContent = `₱${parseFloat(price || 0).toFixed(2)}`;
            modalDimension.textContent = dimension || 'N/A';
            modalFeatures.textContent = features || 'N/A';
            modalAddToCart.setAttribute('aria-label', `Add ${currentProductName} to cart`);

            if (currentImages.length > 0) {
                modalImage.src = currentImages[currentIndex];
                modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`;
                modalImage.style.display = 'block';
                carouselControls.style.display = currentImages.length > 1 ? 'flex' : 'none';
            } else {
                modalImage.src = 'pics/placeholder.png'; modalImage.alt = 'No image available';
                modalImage.style.display = 'block'; carouselControls.style.display = 'none';
            }

            console.log('[DEBUG] Setting modal.style.display = "flex"'); // DEBUG
            modal.style.display = 'flex'; // <<< CRITICAL: Show the modal using flex for centering
            modalContent.scrollTop = 0; // Scroll content to top
            console.log('[DEBUG] Modal display set. Focusing close button.'); // DEBUG
             // Use setTimeout to ensure focus happens after display change is rendered
             setTimeout(() => {
                 closeModalBtn.focus();
                 console.log('[DEBUG] Close button focused.'); // DEBUG
             }, 50); // Small delay

        } catch (error) {
             console.error("[ERROR] Error inside openModal function:", error);
             alert("An error occurred trying to open the product details.");
             // Ensure modal is hidden if setup fails
             modal.style.display = 'none';
        }
    }

    /** Closes the modal */
    function closeTheModal() {
        console.log('[DEBUG] closeTheModal called'); // DEBUG
        modal.style.display = 'none';
        // Optionally, return focus to the card that opened the modal
    }

    // --- nextImage, prevImage, addToCartRequest (Keep as before) ---
    function nextImage() { if (currentImages.length <= 1) return; currentIndex = (currentIndex + 1) % currentImages.length; modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`; }
    function prevImage() { if (currentImages.length <= 1) return; currentIndex = (currentIndex - 1 + currentImages.length) % currentImages.length; modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`; }
    function handleModalAddToCart() { if (!currentProductId) { console.error("No product ID set for modal add to cart."); alert('Could not add item. Product ID missing.'); return; } addToCartRequest(currentProductId); }
    function addToCartRequest(productId) { if (!productId) { console.error("addToCartRequest called with no productId."); alert('Could not add item. Product ID missing.'); return; } console.log(`[DEBUG] Adding to cart: ${productId}`); fetch('addToCart.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', }, body: `product_id=${encodeURIComponent(productId)}&quantity=1` }).then(res => { if (!res.ok) { throw new Error(`HTTP error! Status: ${res.status}`); } return res.json(); }).then(data => { if (data.error) { alert(`Error: ${data.error}`); console.error('Add to cart server error:', data.error); } else { alert(data.message || 'Item added to cart!'); console.log('[DEBUG] Add to cart success:', data); } }).catch(err => { alert('Error adding item to cart. Please check connection or try again.'); console.error('Add to cart fetch error:', err); }); }

    /** Handles clicks on product cards to open the modal */
    function handleCardClick(event) {
        const card = event.currentTarget;
        console.log('[DEBUG] Card clicked:', card.dataset.productId); // DEBUG

        if (event.target.closest('.add-to-cart')) {
             console.log('[DEBUG] Add to cart button clicked, ignoring for modal.'); // DEBUG
            return; // Stop if click was on button inside card
        }

        try {
            let images = [];
            try { images = JSON.parse(card.dataset.images || '[]'); if (!Array.isArray(images)) images = []; }
            catch (e) { console.error("Error parsing images JSON:", e, card.dataset.images); images = []; }

            const price = card.dataset.price; const dimension = card.dataset.dimension;
            const features = card.dataset.features; const productId = card.dataset.productId;
            const productName = card.querySelector('h3')?.textContent || 'Product';

            console.log('[DEBUG] Calling openModal...'); // DEBUG
            openModal(images, price, dimension, features, productId, productName);

        } catch(error) {
             console.error("[ERROR] Error in handleCardClick:", error);
             alert("Could not open product details due to an error.");
        }
    }

    // --- handleCardAddToCartClick, handleCardKeydown (Keep as before) ---
    function handleCardAddToCartClick(event) { event.stopPropagation(); const button = event.currentTarget; const productId = button.dataset.productId; addToCartRequest(productId); }
    function handleCardKeydown(event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); handleCardClick(event); } }


    /** Binds click/keydown listeners to all product cards */
    function bindCardClicks() {
        console.log('[DEBUG] Binding card clicks...'); // DEBUG
        document.querySelectorAll('.card').forEach(card => {
            card.removeEventListener('click', handleCardClick); // Prevent duplicates
            card.removeEventListener('keydown', handleCardKeydown);
            card.addEventListener('click', handleCardClick);
            card.addEventListener('keydown', handleCardKeydown);
        });
        console.log('[DEBUG] Card clicks bound.'); // DEBUG
    }

    /** Binds click listeners to all 'Add to Cart' buttons on the cards */
    function bindAddToCartButtons() {
         console.log('[DEBUG] Binding add-to-cart buttons...'); // DEBUG
        document.querySelectorAll('.add-to-cart').forEach(button => {
            button.removeEventListener('click', handleCardAddToCartClick); // Prevent duplicates
            button.addEventListener('click', handleCardAddToCartClick);
        });
        console.log('[DEBUG] Add-to-cart buttons bound.'); // DEBUG
    }

    // --- updateProductList (Search Functionality - Keep as before, ensure re-binding happens) ---
     function updateProductList() { const query = searchInput.value; const fetchUrl = `${window.location.pathname}?fetch=true&q=${encodeURIComponent(query)}`; console.log(`[DEBUG] Searching for: ${query}`); fetch(fetchUrl).then(response => { if (!response.ok) { throw new Error(`HTTP error! status: ${response.status}`); } return response.json(); }).then(data => { productContainer.innerHTML = ""; console.log('[DEBUG] Search results received:', data); if (data.error) { productContainer.innerHTML = `<p>Error loading products: ${data.error}</p>`; console.error("Search Server error:", data.error); return; } if (!Array.isArray(data)) { throw new Error("Invalid data format received from server."); } if (data.length === 0) { productContainer.innerHTML = `<p>No products found matching "${query}".</p>`; return; } data.forEach(p => { const images = [p.Img_1, p.Img_2, p.Img_3, p.Img_4].filter(img => img); const jsonImages = JSON.stringify(images); const productName = p.Product_name || 'Unnamed Product'; const price = parseFloat(p.Price || 0).toFixed(2); const dimension = p.Dimension || ""; const features = p.Features || ""; const image1 = p.Img_1 || 'placeholder.png'; const productId = p.Product_ID; const card = document.createElement("div"); card.className = "card"; card.dataset.images = jsonImages; card.dataset.price = p.Price || '0'; card.dataset.dimension = dimension; card.dataset.features = features; card.dataset.productId = productId; card.setAttribute('aria-labelledby', `product-title-${productId}`); card.setAttribute('tabindex', '0'); card.innerHTML = `<img src="pics/${image1}" alt="${productName}" loading="lazy"><h3 id="product-title-${productId}">${productName}</h3><p class='price'>₱${price}</p><button class="add-to-cart" data-product-id="${productId}" aria-label="Add ${productName} to Cart">Add to Cart</button>`; productContainer.appendChild(card); }); console.log('[DEBUG] Re-binding listeners after search update.'); bindCardClicks(); bindAddToCartButtons(); }).catch(error => { console.error("Search Fetch error:", error); productContainer.innerHTML = `<p>Error loading search results: ${error.message}. Please try again later.</p>`; }); }


    // --- Event Listeners Initialization ---
    console.log('[DEBUG] Initializing event listeners...'); // DEBUG
    // Modal listeners
    closeModalBtn.addEventListener('click', closeTheModal);
    modalAddToCart.addEventListener('click', handleModalAddToCart);
    window.addEventListener('click', (event) => { if (event.target === modal) { closeTheModal(); } });
    window.addEventListener('keydown', (event) => { if (event.key === 'Escape' && modal.style.display === 'flex') { closeTheModal(); } });

    // Search listener (debounced)
    let searchTimeout;
    searchInput.addEventListener("input", () => { clearTimeout(searchTimeout); searchTimeout = setTimeout(updateProductList, 300); });

    // Initial binding for elements present on page load
    // Use DOMContentLoaded to ensure HTML is parsed before binding
    document.addEventListener('DOMContentLoaded', () => {
        console.log('[DEBUG] DOMContentLoaded - Binding initial listeners.'); // DEBUG
        bindCardClicks();
        bindAddToCartButtons();
        console.log('[DEBUG] Initial listeners bound.'); // DEBUG
    });

</script>

</body>
</html>