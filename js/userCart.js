    function formatCurrency(num) { return Number(num).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

    function updateTotals() {
        let grandTotal = 0;
        let hasValidItemsInCart = false;

        document.querySelectorAll("tr[data-product]").forEach(row => {
            const price = parseFloat(row.dataset.price) || 0;
            const qtyInput = row.querySelector(".qty-input");
            const subtotalSpan = row.querySelector(".subtotal");
            let qty = 0;

            if (qtyInput && !qtyInput.disabled) {
                qty = parseInt(qtyInput.value) || 0;
                if (qty > 0) {
                    hasValidItemsInCart = true;
                }
            }
            const subtotal = price * qty;
            if (subtotalSpan) subtotalSpan.textContent = formatCurrency(subtotal);
            grandTotal += subtotal;
        });

        const grandTotalSpan = document.getElementById("grandTotal");
        if (grandTotalSpan) grandTotalSpan.textContent = formatCurrency(grandTotal);

        const checkoutButton = document.querySelector('.btn-lg[href="checkout.php"]');
        if(checkoutButton) {
            const shouldDisable = (grandTotal <= 0 || !hasValidItemsInCart);
            checkoutButton.classList.toggle('disabled', shouldDisable);
            checkoutButton.style.pointerEvents = shouldDisable ? 'none' : 'auto';
            if (shouldDisable) checkoutButton.setAttribute('aria-disabled', 'true');
            else checkoutButton.removeAttribute('aria-disabled');
        }
    }

    async function updateQuantity(productId, inputElement) {
        const input = $(inputElement);
        let qty = parseInt(input.val());
        const maxStock = parseInt(input.data('stock')) || 0;
        const minQty = parseInt(input.attr('min')) || 1;
        let correctedQty = qty;
        const previousQty = input.data('previous-qty') || minQty; // Store previous valid quantity
        let validationError = false;

        if (isNaN(qty) || qty < minQty) {
            correctedQty = minQty;
            // input.val(correctedQty); // Don't immediately revert, let user see their input briefly
            validationError = true;
            // No alert here, user might still be typing or made a mistake
        } else if (qty > maxStock && maxStock >= 0) { // maxStock can be 0 for out of stock
            correctedQty = maxStock;
            alert(`Sorry, only ${maxStock} items of ${input.closest('tr').find('td:first').text().trim()} are available.`);
            input.val(correctedQty); // Correct the input visually
            validationError = true;
        } else {
            input.removeClass('is-invalid');
        }

        updateTotals(); // Update totals based on current input value for immediate feedback

        // Only send AJAX if not disabled and quantity actually changed from previous server-confirmed value
        if (input.prop('disabled') || correctedQty === parseInt(previousQty)) {
            if (correctedQty === parseInt(previousQty) && !validationError) input.removeClass('is-invalid');
            return;
        }

        input.prop('disabled', true).addClass('opacity-50');
        input.siblings('.text-danger, .text-muted, .text-warning').hide();
        $('#messageArea .ajax-alert').remove(); // Clear previous AJAX messages

        const formData = new FormData();
        formData.append("action", "update_item");
        formData.append("product_id", productId);
        formData.append("quantity", correctedQty); // Send the corrected quantity

        try {
            const response = await fetch("updateCartAjax.php", { method: "POST", body: formData });
            const contentType = response.headers.get("content-type");

            if (!response.ok) {
                let errorText = await response.text();
                throw new Error(errorText || `Server error ${response.status}`);
            }

            if (contentType && contentType.indexOf("application/json") !== -1) {
                const result = await response.json();
                if (!result.success) {
                    throw new Error(result.message || 'Update failed.');
                }
                input.data('previous-qty', correctedQty); // Update previous quantity on success
                $('#messageArea').prepend(`<div class='alert alert-success alert-dismissible fade show ajax-alert'>${result.message || 'Cart updated.'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            } else {
                let text = await response.text();
                throw new Error("Received non-JSON response: " + text.substring(0, 200) + "...");
            }
        } catch (error) {
            console.error("Error updating cart via AJAX:", error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show ajax-alert'>Update failed: ${error.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            input.val(previousQty); // Revert to previous server-confirmed quantity on error
            input.addClass('is-invalid');
            updateTotals(); // Recalculate totals after reverting
        } finally {
            input.prop('disabled', false).removeClass('opacity-50');
            input.siblings('.text-danger, .text-muted, .text-warning').show();
            if(!validationError && input.val() == correctedQty) { // Clear invalid state if value matches corrected and no validation error
                 setTimeout(() => input.removeClass('is-invalid'), 1500);
            }
             // Auto-hide AJAX messages
            setTimeout(() => {
                $('#messageArea .ajax-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 5000);
        }
    }

    async function deleteItem(productId, productName, buttonElement) {
        if (!confirm(`Are you sure you want to remove "${productName}" from your cart?`)) {
            return;
        }
        const button = $(buttonElement);
        button.prop('disabled', true).addClass('opacity-50');
        $('#messageArea .ajax-alert').remove(); // Clear previous AJAX messages

        const formData = new FormData();
        formData.append("action", "delete_item");
        // The AJAX handler `updateCartAjax.php` should expect `product_id` for deletion, not `delete_id`
        // based on how `updateQuantity` sends `product_id`. Let's keep it consistent.
        formData.append("product_id", productId); // CHANGED: from delete_id to product_id for consistency

        try {
            const response = await fetch("updateCartAjax.php", { method: "POST", body: formData });
            const contentType = response.headers.get("content-type");

            if (!response.ok) {
                let errorText = await response.text();
                throw new Error(errorText || `Server error ${response.status}`);
            }

            if (contentType && contentType.indexOf("application/json") !== -1) {
                const result = await response.json();
                if (!result.success) {
                    throw new Error(result.message || 'Delete failed.');
                }
                button.closest('tr').fadeOut(300, function() {
                    $(this).remove();
                    updateTotals();
                    if ($('.cart-table tbody tr[data-product]').length === 0) {
                        // If cart becomes empty, reload the page to show "empty cart" message
                        location.reload();
                    }
                });
                $('#messageArea').prepend(`<div class='alert alert-success alert-dismissible fade show ajax-alert'>${result.message || `"${productName}" removed from cart.`}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            } else {
                let text = await response.text();
                throw new Error("Received non-JSON response: " + text.substring(0, 200) + "...");
            }
        } catch (error) {
            console.error("Error deleting item via AJAX:", error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show ajax-alert'>Remove failed: ${error.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            button.prop('disabled', false).removeClass('opacity-50');
        } finally {
            // Auto-hide AJAX messages
            setTimeout(() => {
                $('#messageArea .ajax-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 5000);
        }
    }

    $(document).ready(function() {
        // Store initial quantity for comparison
        $('.qty-input').each(function() {
            $(this).data('previous-qty', $(this).val());
        });

        updateTotals(); // Initial calculation

        let debounceTimer;
        // Event delegation for quantity inputs
        $('.cart-table').on('input change', '.qty-input', function() {
            const inputElement = this;
            const productId = $(inputElement).data('product-id');
            clearTimeout(debounceTimer);
            if(!$(inputElement).prop('disabled')) { // Only if not disabled (e.g. out of stock)
                debounceTimer = setTimeout(() => {
                    updateQuantity(productId, inputElement);
                }, 750); // Debounce time
            } else {
                 updateTotals(); // Update totals immediately if disabled (e.g. value was set to 0)
            }
        });

        // Event delegation for delete buttons
        $('.cart-table').on('click', '.delete-item-btn', function() {
            const button = this;
            const productId = $(button).data('product-id');
            const productName = $(button).data('product-name'); // Make sure this is correctly escaped if names have quotes
            deleteItem(productId, productName, button);
        });

        // Auto-hide non-AJAX page load messages
        setTimeout(function() {
            $('#messageArea .alert').not('.ajax-alert').fadeOut('slow');
        }, 4000);
    });
