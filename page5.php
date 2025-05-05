<?php
session_start(); // Start session at the very top

// --- Page Specific Configuration ---
$category_id = 5; // Specific to this page (Action Cameras)
$category_name = "Studio and Broadcast Cameras"; // Specific name for this page
$pageTitle = "ABC|DB - " . $category_name; // Dynamic title for <title> tag

// --- Configuration & DB Connection (Common) ---
$host = "localhost"; $username = "root"; $password = ""; $database = "ABC_DB";
$pdo = null; $dbError = ''; $products = []; $userFirstName = 'Guest';

// --- Sidenav Data (Define BEFORE including nav) ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // Define for nav active state

try {
    // Establish PDO connection
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ];
    $pdo = new PDO($dsn, $username, $password, $options);

    // --- Fetch User's First Name if Logged In ---
    if (isset($_SESSION['user_id'])) {
        $userIdForGreeting = $_SESSION['user_id'];
        try {
            $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
            $stmtName->bindParam(':userId', $userIdForGreeting, PDO::PARAM_INT); $stmtName->execute();
            $fetchedName = $stmtName->fetchColumn();
            $userFirstName = $fetchedName ? htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
        } catch (PDOException $nameError) {
            error_log("Error fetching user first name (UserID: {$userIdForGreeting}): " . $nameError->getMessage());
            $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'Guest', ENT_QUOTES, 'UTF-8'); // Fallback
        }
    }

    // --- Fetch Products Logic (Same as before) ---
    $sqlBase = " SELECT p.Product_ID, p.Product_name, p.Price, p.StockQuantity, d.Dimension, d.Features, pi_primary.Image_URL AS PrimaryImageURL, GROUP_CONCAT(DISTINCT pi_all.Image_URL ORDER BY pi_all.Display_Order SEPARATOR ',') AS AllImageURLs FROM ProductTable p LEFT JOIN ProductDescriptions d ON p.Product_ID = d.Product_ID LEFT JOIN ProductImages pi_primary ON p.Product_ID = pi_primary.Product_ID AND pi_primary.Is_Primary = TRUE LEFT JOIN ProductImages pi_all ON p.Product_ID = pi_all.Product_ID WHERE p.Category_ID = :category_id AND p.IsActive = TRUE ";
    $sqlEnd = " GROUP BY p.Product_ID ORDER BY p.Product_name ASC";
    $isFetchRequest = isset($_GET['fetch']) && $_GET['fetch'] === 'true';
    $params = [':category_id' => $category_id];
    if ($isFetchRequest && isset($_GET['q']) && $_GET['q'] !== '') { $searchTerm = "%" . $_GET['q'] . "%"; $sql = $sqlBase . " AND p.Product_name LIKE :searchTerm " . $sqlEnd; $params[':searchTerm'] = $searchTerm; } else { $sql = $sqlBase . $sqlEnd; }
    $stmt = $pdo->prepare($sql); $stmt->execute($params); $products = $stmt->fetchAll();
    if ($isFetchRequest) { header('Content-Type: application/json'); foreach ($products as &$p) { $p['PrimaryImageURL'] = $p['PrimaryImageURL'] ?? 'placeholder.png'; $allImageUrls = $p['AllImageURLs'] ?? ''; $p['ImageArray'] = array_values(array_filter(array_map('trim', explode(',', $allImageUrls)))); } unset($p); echo json_encode($products); exit; }

} catch (PDOException $e) { /* ... (keep the catch block here) ... */
    $dbError = "Database Connection or Query Failed: " . $e->getMessage(); error_log("Product Page DB Error (Cat ID: $category_id): [" . $e->getCode() . "] " . $e->getMessage()); if (preg_match('/Unknown column|table.*?doesn\'t exist/i', $e->getMessage())) { $dbError .= "<br><b>Note:</b> Schema mismatch? Verify table/column names (StockQuantity, ProductImages, etc)."; } if ($isFetchRequest) { http_response_code(500); echo json_encode(["error" => "Could not retrieve product data."]); exit; } $products = [];
}

// --- Include Navigation ---
// $pageTitle, $currentPage, $categories, $category_icons, $userFirstName, $category_name, $category_id defined above
require 'userNav.php';

?>

<div class="main">

    <div style="text-align: center; padding-top: 10px;">
      <h1><?= htmlspecialchars($category_name) ?></h1>
      </div>

     <?php if (!empty($dbError)): ?>
        <div style="color: red; border: 1px solid red; padding: 10px; margin: 10px; background-color: #fee;">
            <strong>Error:</strong><br><?= nl2br(htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8')) ?>
        </div>
     <?php endif; ?>

    <div class="container">
        <?php if (empty($products) && empty($dbError)): ?>
            <p class="text-center text-muted w-100" style="text-align: center; width: 100%; margin-top: 20px;">No products found in this category.</p>
        <?php elseif (!empty($products)): ?>
            <?php foreach ($products as $p): ?>
                <?php /* ... (Product card PHP/HTML generation remains the same) ... */
                    $primaryImage = htmlspecialchars($p['PrimaryImageURL'] ?? 'placeholder.png', ENT_QUOTES, 'UTF-8');
                    $allImageUrls = $p['AllImageURLs'] ?? '';
                    $imageArrayForJson = array_values(array_filter(array_map('trim', explode(',', $allImageUrls))));
                    $jsonImages = htmlspecialchars(json_encode($imageArrayForJson), ENT_QUOTES, 'UTF-8');
                    $productName = htmlspecialchars($p['Product_name'] ?? 'Unnamed Product', ENT_QUOTES, 'UTF-8');
                    $price = number_format((float)($p['Price'] ?? 0), 2);
                    $dimension = htmlspecialchars($p['Dimension'] ?? '', ENT_QUOTES, 'UTF-8');
                    $features = htmlspecialchars($p['Features'] ?? '', ENT_QUOTES, 'UTF-8');
                    $productId = htmlspecialchars($p['Product_ID'] ?? '');
                    $stock = $p['StockQuantity'] ?? 0;
                    $isOutOfStock = $stock <= 0;
                ?>
                <div class="card" data-images='<?= $jsonImages; ?>' data-price="<?= htmlspecialchars($p['Price'] ?? 0) ?>" data-dimension="<?= $dimension ?>" data-features="<?= $features ?>" data-product-id="<?= $productId ?>" data-stock="<?= htmlspecialchars($stock) ?>" aria-labelledby="product-title-<?= $productId ?>" tabindex="0">
                    <img src="pics/<?= $primaryImage; ?>" alt="<?= $productName; ?>" loading="lazy">
                    <h3 id="product-title-<?= $productId ?>"><?= $productName; ?></h3>
                    <p class='price'>₱<?= $price; ?></p>
                    <div class="stock-info">
                        <?php if ($isOutOfStock): ?> <span class="text-danger fw-bold" style="color: #dc3545; font-weight: bold;">Out of Stock</span> <?php else: ?> <span class="text-success" style="color: #198754;">In Stock: <?= htmlspecialchars($stock) ?></span> <?php endif; ?>
                    </div>
                    <button class="add-to-cart <?= $isOutOfStock ? 'btn-secondary' : '' ?>" data-product-id="<?= $productId ?>" aria-label="Add <?= $productName; ?> to Cart" <?= $isOutOfStock ? 'disabled' : '' ?> > Add to Cart </button>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div> </div> <div id="modal" role="dialog" aria-modal="true" aria-labelledby="modalProductName" style="display: none;">
    <div id="modal-content"> <button id="closeModal" aria-label="Close modal">&times;</button> <img id="carouselImage" src="" alt="Product Image"> <div id="carousel-controls"> <button id="prevBtn" onclick="prevImage()" aria-label="Previous Image">Prev</button> <button id="nextBtn" onclick="nextImage()" aria-label="Next Image">Next</button> </div> <div id="modal-details"> <h4 id="modalProductName" class="mb-3">Product Name</h4> <p><strong>Price:</strong> <span id="modalPrice"></span></p> <p><strong>Dimension:</strong> <span id="modalDimension"></span></p> <p><strong>Features:</strong> <span id="modalFeatures"></span></p> <p><strong>Stock:</strong> <span id="modalStock"></span></p> <button id="modalAddToCart" aria-label="Add selected item to cart">Add to Cart</button> </div> </div>
</div>

<?php
// Footer is now included via customerNav.php
?>

<script>
    // --- Keep ALL JavaScript Here ---
    // The JS needs access to elements created by both customerNav.php (header elements if needed later, modal)
    // and the main page content (product cards, search input rendered in header now).
    /* ... (JavaScript code remains the same as the previous corrected version) ... */
    const modal = document.getElementById('modal'); const modalContent = document.getElementById('modal-content'); const modalImage = document.getElementById('carouselImage'); const closeModalBtn = document.getElementById('closeModal'); const modalPrice = document.getElementById('modalPrice'); const modalProductName = document.getElementById('modalProductName'); const modalDimension = document.getElementById('modalDimension'); const modalFeatures = document.getElementById('modalFeatures'); const modalStockDisplay = document.getElementById('modalStock'); const modalAddToCart = document.getElementById('modalAddToCart'); const carouselControls = document.getElementById('carousel-controls'); const prevBtn = document.getElementById('prevBtn'); const nextBtn = document.getElementById('nextBtn'); const searchInput = document.getElementById("searchInput"); const productContainer = document.querySelector(".main .container"); let currentImages = []; let currentIndex = 0; let currentProductId = null; let currentProductName = ''; function openModal(imagesJsonString, price, dimension, features, productId, productName, stock) { try { let imageRelativeUrls = []; if (typeof imagesJsonString === 'string' && imagesJsonString.length > 2) { try { imageRelativeUrls = JSON.parse(imagesJsonString); } catch (e) { console.error("Failed to parse images JSON:", imagesJsonString, e); } } if (!Array.isArray(imageRelativeUrls)) imageRelativeUrls = []; imageRelativeUrls = imageRelativeUrls.filter(img => img); currentImages = imageRelativeUrls.map(img => `pics/${img}`); currentIndex = 0; currentProductId = productId; currentProductName = productName || 'Product'; modalProductName.textContent = currentProductName; modalPrice.textContent = `₱${parseFloat(price || 0).toFixed(2)}`; modalDimension.textContent = dimension || 'N/A'; modalFeatures.textContent = features || 'N/A'; const stockNum = parseInt(stock || '0'); modalStockDisplay.textContent = (stockNum > 0) ? `${stockNum} available` : 'Out of Stock'; modalStockDisplay.style.color = (stockNum > 0) ? '#198754' : '#dc3545'; modalAddToCart.setAttribute('aria-label', `Add ${currentProductName} to cart`); const isOutOfStock = stockNum <= 0; modalAddToCart.disabled = isOutOfStock; modalAddToCart.textContent = isOutOfStock ? 'Out of Stock' : 'Add to Cart'; modalAddToCart.classList.toggle('btn-secondary', isOutOfStock); if (currentImages.length > 0) { modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`; modalImage.style.display = 'block'; carouselControls.style.display = currentImages.length > 1 ? 'flex' : 'none'; } else { modalImage.src = 'pics/placeholder.png'; modalImage.alt = 'No image available'; modalImage.style.display = 'block'; carouselControls.style.display = 'none'; } modal.style.display = 'flex'; modalContent.scrollTop = 0; setTimeout(() => { if(closeModalBtn) closeModalBtn.focus(); }, 50); } catch (error) { console.error("[ERROR] Error inside openModal:", error); alert("An error occurred opening product details."); if(modal) modal.style.display = 'none'; } } function closeTheModal() { modal.style.display = 'none'; currentImages = []; currentIndex = 0; currentProductId = null; } function nextImage() { if (currentImages.length <= 1) return; currentIndex = (currentIndex + 1) % currentImages.length; modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`; } function prevImage() { if (currentImages.length <= 1) return; currentIndex = (currentIndex - 1 + currentImages.length) % currentImages.length; modalImage.src = currentImages[currentIndex]; modalImage.alt = `${currentProductName} - Image ${currentIndex + 1} of ${currentImages.length}`; } function handleModalAddToCart() { if (!currentProductId || modalAddToCart.disabled) { console.warn("Add to cart from modal skipped: No product ID or button disabled."); return; } addToCartRequest(currentProductId); } function addToCartRequest(productId) { if (!productId) { console.error("addToCartRequest Error: No productId provided."); alert('Could not add item. Product ID missing.'); return; } console.log(`Adding to cart: ${productId}`); fetch('addToCart.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', }, body: `product_id=${encodeURIComponent(productId)}&quantity=1` }).then(res => { if (!res.ok) { throw new Error(`HTTP error! Status: ${res.status}`); } return res.json(); }).then(data => { if (data.error) { alert(`Error: ${data.error}`); console.error('Add to cart server error:', data.error); } else { alert(data.message || 'Item added to cart!'); console.log('Add to cart success:', data); } }).catch(err => { alert('Error adding item to cart. Please check connection or try again.'); console.error('Add to cart fetch error:', err); }); } function handleCardClick(event) { const card = event.currentTarget; if (event.target.closest('.add-to-cart')) { return; } try { const imagesJson = card.dataset.images || '[]'; const price = card.dataset.price; const dimension = card.dataset.dimension; const features = card.dataset.features; const productId = card.dataset.productId; const stock = parseInt(card.dataset.stock || '0'); const productName = card.querySelector('h3')?.textContent || 'Product'; openModal(imagesJson, price, dimension, features, productId, productName, stock); } catch(error) { console.error("[ERROR] Error in handleCardClick:", error); alert("Could not open product details."); } } function handleCardAddToCartClick(event) { event.stopPropagation(); const button = event.currentTarget; if (button.disabled) return; const productId = button.dataset.productId; addToCartRequest(productId); } function handleCardKeydown(event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); handleCardClick(event); } } function bindCardEvents() { document.querySelectorAll('.card').forEach(card => { card.removeEventListener('click', handleCardClick); card.removeEventListener('keydown', handleCardKeydown); card.addEventListener('click', handleCardClick); card.addEventListener('keydown', handleCardKeydown); const addToCartBtn = card.querySelector('.add-to-cart'); if (addToCartBtn) { addToCartBtn.removeEventListener('click', handleCardAddToCartClick); addToCartBtn.addEventListener('click', handleCardAddToCartClick); } }); console.log('Card events (re)bound.'); } let searchTimeout; function handleSearchInput() { clearTimeout(searchTimeout); searchTimeout = setTimeout(() => { updateProductList(searchInput.value); }, 300); } function updateProductList(query) { const categoryId = searchInput ? searchInput.dataset.categoryId || '' : ''; const fetchUrl = `${window.location.pathname}?fetch=true&q=${encodeURIComponent(query)}&cat=${encodeURIComponent(categoryId)}`; console.log(`Workspaceing products with query: "${query}" for category: ${categoryId}`); fetch(fetchUrl).then(response => { if (!response.ok) { throw new Error(`HTTP error! status: ${response.status}`); } return response.json(); }).then(data => { productContainer.innerHTML = ""; if (data.error) { productContainer.innerHTML = `<p class='text-danger' style='text-align:center; width:100%;'>Error loading products: ${htmlspecialchars(data.error)}</p>`; return; } if (!Array.isArray(data)) { console.error("Received non-array data from fetch:", data); throw new Error("Invalid data format received from server."); } if (data.length === 0) { productContainer.innerHTML = `<p class='text-muted w-100 text-center' style='text-align:center; width:100%;'>No products matching "${htmlspecialchars(query)}" found in this category.</p>`; return; } data.forEach(p => { const primaryImage = p.PrimaryImageURL || 'placeholder.png'; const imageArray = p.ImageArray || []; const jsonImages = JSON.stringify(imageArray); const productName = p.Product_name || 'Unnamed Product'; const price = parseFloat(p.Price || 0).toFixed(2); const dimension = p.Dimension || ""; const features = p.Features || ""; const productId = p.Product_ID; const stock = parseInt(p.StockQuantity || '0'); const isOutOfStock = stock <= 0; const card = document.createElement("div"); card.className = "card"; card.dataset.images = jsonImages; card.dataset.price = p.Price || '0'; card.dataset.dimension = dimension; card.dataset.features = features; card.dataset.productId = productId; card.dataset.stock = stock; card.setAttribute('aria-labelledby', `product-title-${productId}`); card.setAttribute('tabindex', '0'); let stockHTML = `<div class="stock-info">${isOutOfStock ? '<span class="text-danger fw-bold" style="color: #dc3545; font-weight: bold;">Out of Stock</span>' : `<span class="text-success" style="color: #198754;">In Stock: ${stock}</span>`}</div>`; let buttonHTML = `<button class="add-to-cart ${isOutOfStock ? 'btn-secondary' : ''}" data-product-id="${productId}" aria-label="Add ${htmlspecialchars(productName)} to Cart" ${isOutOfStock ? 'disabled' : ''}>Add to Cart</button>`; card.innerHTML = ` <img src="pics/${primaryImage}" alt="${htmlspecialchars(productName)}" loading="lazy"> <h3 id="product-title-${productId}">${htmlspecialchars(productName)}</h3> <p class='price'>₱${price}</p> ${stockHTML} ${buttonHTML} `; productContainer.appendChild(card); }); bindCardEvents(); }).catch(error => { console.error("Search Fetch error:", error); productContainer.innerHTML = `<p class='text-danger' style='text-align:center; width:100%;'>Error loading search results: ${error.message}. Please try again.</p>`; }); } function htmlspecialchars(str, quoteStyle = 3) { if (typeof str !== 'string') return str; let map = { '&': '&amp;', '<': '&lt;', '>': '&gt;' }; if (quoteStyle & 2 || quoteStyle & 3) map['"'] = '&quot;'; if (quoteStyle & 3) map["'"] = '&#039;'; return str.replace(/[&<>"']/g, m => map[m]); } document.addEventListener('DOMContentLoaded', () => { if (closeModalBtn) closeModalBtn.addEventListener('click', closeTheModal); if (modalAddToCart) modalAddToCart.addEventListener('click', handleModalAddToCart); if (modal) window.addEventListener('click', (event) => { if (event.target === modal) closeTheModal(); }); window.addEventListener('keydown', (event) => { if (event.key === 'Escape' && modal && modal.style.display === 'flex') closeTheModal(); }); if (searchInput) searchInput.addEventListener("input", handleSearchInput); bindCardEvents(); console.log('Page loaded and initial event listeners bound.'); });
</script>

</body>
</html>