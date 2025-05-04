<?php
session_start();

// --- Configuration & DB Connection ---
$host = "localhost"; $username = "root"; $password = ""; $database = "ABC_DB";
$pdo = null; $dbError = ''; $products = [];
$category_id = 5; // Example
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
    <link rel="stylesheet" href="css/pages.css">

</head>
<body>

<header>
    <div class="header-left"></div> <div class="header-right">
        <form id="searchForm" style="display: flex; align-items: center;" onsubmit="return false;">
            <input type="text" id="searchInput" placeholder="Search <?= htmlspecialchars($category_name) ?>" aria-label="Search Products"/>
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