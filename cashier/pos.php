<?php
/**
 * Galactic POS System - Point of Sale Terminal
 * Main sales processing interface for cashiers
 */

require_once '../config.php';
require_once '../auth.php';
require_once '../db.php';

$auth = new Auth();
$auth->requireLogin();

$db = Database::getInstance()->getConnection();
$user = $auth->getCurrentUser();

// Get categories for quick filter
$categories = $db->query("SELECT * FROM categories ORDER BY name");
$categoriesArray = [];
while ($cat = $categories->fetch_assoc()) {
    $categoriesArray[] = $cat;
}

// Fetch all products from database
// Check if image_url column exists
$hasImageColumn = false;
$checkColumn = $db->query("SHOW COLUMNS FROM products LIKE 'image_url'");
if ($checkColumn && $checkColumn->num_rows > 0) {
    $hasImageColumn = true;
}

$productsQuery = $db->query("
    SELECT 
        p.id,
        p.barcode,
        p.name,
        p.price,
        p.stock_quantity,
        p.category_id,
        " . ($hasImageColumn ? "p.image_url," : "") . "
        c.name as category_name
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    ORDER BY p.name ASC
");
$products = [];
while ($row = $productsQuery->fetch_assoc()) {
    $products[] = $row;
}

// Check if customers table exists and fetch customers
$hasCustomersTable = false;
$customers = [];
$tableCheck = $db->query("SHOW TABLES LIKE 'customers'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    $hasCustomersTable = true;
    $customersQuery = $db->query("SELECT id, customer_code, full_name, phone, loyalty_points FROM customers WHERE status = 'active' ORDER BY full_name");
    while ($customer = $customersQuery->fetch_assoc()) {
        $customers[] = $customer;
    }
}

// Check if held_orders table exists
$hasHeldOrdersTable = false;
$heldOrdersCount = 0;
$heldOrderCheck = $db->query("SHOW TABLES LIKE 'held_orders'");
if ($heldOrderCheck && $heldOrderCheck->num_rows > 0) {
    $hasHeldOrdersTable = true;
    $heldOrdersCount = $db->query("SELECT COUNT(*) as count FROM held_orders WHERE cashier_id = " . $user['id'] . " AND status = 'held'")->fetch_assoc()['count'];
}

$page_title = 'Point of Sale - ' . SITE_NAME;
include '../includes/header.php';
include '../includes/cashier-nav.php';
?>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-upc-scan me-2"></i>Point of Sale</h5>
                    <span class="badge bg-primary" id="cartCount">0 items</span>
                </div>
                <div class="card-body">
                    <!-- Barcode Scanner -->
                    <div class="mb-4">
                        <div class="input-group input-group-lg">
                            <span class="input-group-text bg-primary text-white"><i class="bi bi-upc-scan"></i></span>
                            <input type="text" class="form-control" id="barcodeInput" placeholder="Scan barcode or type product name..." autofocus>
                            <button class="btn btn-primary" type="button" id="searchBtn">
                                <i class="bi bi-search me-1"></i> Find
                            </button>
                        </div>
                        <small class="text-muted">Press Enter to search or add product</small>
                    </div>

                    <!-- Product browser tabs -->
                    <ul class="nav nav-tabs mb-3" id="posTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="cart-tab" data-bs-toggle="tab" data-bs-target="#cart-pane" type="button">
                                <i class="bi bi-cart3 me-1"></i> Cart <span class="badge bg-secondary ms-1" id="cartBadge">0</span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="products-tab" data-bs-toggle="tab" data-bs-target="#products-pane" type="button">
                                <i class="bi bi-grid-3x3 me-1"></i> Browse Products
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content" id="posTabContent">
                        <!-- Cart Tab -->
                        <div class="tab-pane fade show active" id="cart-pane">
                            <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                                <table class="table table-hover mb-0" id="cartTable">
                                    <thead class="table-light sticky-top">
                                        <tr>
                                            <th>Product</th>
                                            <th style="width: 110px;">Price</th>
                                            <th style="width: 110px;">Qty</th>
                                            <th style="width: 110px;">Subtotal</th>
                                            <th style="width: 50px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="cartItems">
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-5">
                                                <i class="bi bi-cart3 fs-1 d-block mb-2 opacity-50"></i>
                                                <strong>Cart is empty</strong><br>
                                                <small>Scan a product barcode or browse products to begin</small>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Products Tab -->
                        <div class="tab-pane fade" id="products-pane">
                            <div class="row g-2 mb-3">
                                <div class="col-md-8">
                                    <input type="text" class="form-control" id="productSearch" placeholder="Search products by name or barcode...">
                                </div>
                                <div class="col-md-4">
                                    <select class="form-select" id="categoryFilter">
                                        <option value="">All Categories</option>
                                        <?php foreach ($categoriesArray as $cat): ?>
                                            <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="row g-2" id="productGrid" style="max-height: 350px; overflow-y: auto;">
                                <?php if (empty($products)): ?>
                                    <div class="col-12 text-center py-4 text-muted">
                                        <i class="bi bi-box-seam fs-1 d-block mb-2 opacity-50"></i>
                                        <strong>No products found</strong><br>
                                        <small>Add products in the admin panel or run the database setup script</small>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($products as $product): 
                                        $stockClass = $product['stock_quantity'] > 10 ? 'bg-success' : ($product['stock_quantity'] > 0 ? 'bg-warning' : 'bg-danger');
                                        $disabledClass = $product['stock_quantity'] == 0 ? 'opacity-50' : '';
                                        $cursorStyle = $product['stock_quantity'] > 0 ? 'pointer' : 'not-allowed';
                                        $hasImage = isset($product['image_url']) && !empty($product['image_url']);
                                    ?>
                                        <div class="col-6 col-md-4 col-lg-3 product-item" 
                                             data-product-id="<?php echo $product['id']; ?>"
                                             data-name="<?php echo htmlspecialchars(strtolower($product['name'])); ?>"
                                             data-barcode="<?php echo htmlspecialchars($product['barcode']); ?>"
                                             data-category="<?php echo $product['category_id']; ?>">
                                            <div class="card h-100 product-card <?php echo $disabledClass; ?>" 
                                                 data-product-id="<?php echo $product['id']; ?>"
                                                 data-original-stock="<?php echo $product['stock_quantity']; ?>"
                                                 style="cursor: <?php echo $cursorStyle; ?>;"
                                                 <?php if ($product['stock_quantity'] > 0): ?>
                                                 onclick="addToCart({
                                                     id: <?php echo $product['id']; ?>,
                                                     barcode: '<?php echo htmlspecialchars($product['barcode']); ?>',
                                                     name: '<?php echo htmlspecialchars(addslashes($product['name'])); ?>',
                                                     price: <?php echo $product['price']; ?>,
                                                     stock_quantity: <?php echo $product['stock_quantity']; ?>,
                                                     category_id: <?php echo $product['category_id'] ?: 'null'; ?>
                                                 })"
                                                 <?php endif; ?>>
                                                <div class="product-img-wrapper position-relative">
                                                    <?php if ($hasImage): ?>
                                                        <img src="<?php echo htmlspecialchars($product['image_url']); ?>" 
                                                             alt="<?php echo htmlspecialchars($product['name']); ?>"
                                                             class="card-img-top product-img"
                                                             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                                        <div class="product-img-placeholder" style="display: none;">
                                                            <i class="bi bi-box-seam"></i>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="product-img-placeholder">
                                                            <i class="bi bi-box-seam"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                    <span class="badge <?php echo $stockClass; ?> position-absolute top-0 end-0 m-1">
                                                        <?php echo $product['stock_quantity']; ?>
                                                    </span>
                                                    <?php if ($product['stock_quantity'] == 0): ?>
                                                        <div class="out-of-stock-overlay">
                                                            <span class="badge bg-danger">Out of Stock</span>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="card-body p-2">
                                                    <h6 class="card-title mb-1 text-truncate" title="<?php echo htmlspecialchars($product['name']); ?>">
                                                        <?php echo htmlspecialchars($product['name']); ?>
                                                    </h6>
                                                    <div class="d-flex justify-content-between align-items-center">
                                                        <strong class="text-primary">₱<?php echo number_format($product['price'], 2); ?></strong>
                                                        <small class="text-muted"><?php echo htmlspecialchars($product['barcode']); ?></small>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <div class="mt-2 text-muted small">
                                <i class="bi bi-info-circle me-1"></i>
                                <span id="productCount"><?php echo count($products); ?></span> products available
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm sticky-top" style="top: 20px;">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-receipt me-2"></i>Order Summary</h5>
                    <?php if ($hasHeldOrdersTable && $heldOrdersCount > 0): ?>
                    <button class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#heldOrdersModal">
                        <i class="bi bi-clock-history"></i> <span class="badge bg-warning text-dark"><?php echo $heldOrdersCount; ?></span>
                    </button>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if ($hasCustomersTable): ?>
                    <!-- Customer Selection -->
                    <div class="mb-3 p-2 bg-light rounded">
                        <label class="form-label fw-semibold mb-2"><i class="bi bi-person me-1"></i>Customer</label>
                        <div class="input-group input-group-sm">
                            <select class="form-select" id="customerSelect">
                                <option value="1">Walk-in Customer</option>
                                <?php foreach ($customers as $customer): 
                                    if ($customer['customer_code'] === 'CUST001') continue;
                                ?>
                                <option value="<?php echo $customer['id']; ?>" data-points="<?php echo $customer['loyalty_points']; ?>">
                                    <?php echo h($customer['full_name']); ?> 
                                    <?php if ($customer['phone']): ?>(<?php echo h($customer['phone']); ?>)<?php endif; ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#quickCustomerModal" title="Add New Customer">
                                <i class="bi bi-person-plus"></i>
                            </button>
                        </div>
                        <div id="customerPoints" class="mt-1 small text-muted" style="display: none;">
                            <i class="bi bi-star-fill text-warning"></i> <span id="pointsValue">0</span> loyalty points
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <div class="d-flex justify-content-between mb-2">
                        <span>Subtotal:</span>
                        <strong id="subtotal">₱0.00</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Tax (<?php echo TAX_RATE * 100; ?>%):</span>
                        <strong id="tax" class="text-muted">₱0.00</strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span>Discount:</span>
                        <div class="input-group input-group-sm" style="width: 130px;">
                            <span class="input-group-text">₱</span>
                            <input type="number" class="form-control text-end" id="discountInput" value="0" min="0" step="0.01">
                        </div>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">Total:</h5>
                        <h4 class="text-primary mb-0 fw-bold" id="total">₱0.00</h4>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Payment Method</label>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="paymentMethod" id="payCash" value="cash" checked>
                            <label class="btn btn-outline-success" for="payCash"><i class="bi bi-cash me-1"></i>Cash</label>
                            
                            <input type="radio" class="btn-check" name="paymentMethod" id="payEwallet" value="e-wallet">
                            <label class="btn btn-outline-info" for="payEwallet"><i class="bi bi-phone me-1"></i>E-Wallet</label>
                            
                            <input type="radio" class="btn-check" name="paymentMethod" id="payCard" value="card">
                            <label class="btn btn-outline-primary" for="payCard"><i class="bi bi-credit-card me-1"></i>Card</label>
                        </div>
                    </div>
                    
                    <div class="mb-3" id="amountPaidDiv">
                        <label class="form-label fw-semibold">Amount Received</label>
                        <div class="input-group">
                            <span class="input-group-text">₱</span>
                            <input type="number" class="form-control form-control-lg text-end" id="amountPaid" step="0.01" min="0" placeholder="0.00">
                        </div>
                        <div class="mt-2 p-2 bg-light rounded">
                            <div class="d-flex justify-content-between">
                                <span>Change:</span>
                                <strong id="change" class="text-success fs-5">₱0.00</strong>
                            </div>
                        </div>
                        <!-- Quick cash buttons -->
                        <div class="mt-2">
                            <small class="text-muted d-block mb-1">Quick amount:</small>
                            <div class="d-flex gap-1 flex-wrap">
                                <button type="button" class="btn btn-sm btn-outline-secondary quick-cash" data-amount="50">₱50</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary quick-cash" data-amount="100">₱100</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary quick-cash" data-amount="200">₱200</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary quick-cash" data-amount="500">₱500</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary quick-cash" data-amount="1000">₱1000</button>
                                <button type="button" class="btn btn-sm btn-outline-primary quick-cash" data-amount="exact">Exact</button>
                            </div>
                        </div>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <button class="btn btn-success btn-lg" id="completeBtn" disabled>
                            <i class="bi bi-check-circle me-1"></i> Complete Sale
                        </button>
                        <button class="btn btn-outline-secondary" id="holdBtn" disabled>
                            <i class="bi bi-pause-circle me-1"></i> Hold Order
                        </button>
                        <button class="btn btn-outline-danger" id="clearBtn">
                            <i class="bi bi-x-circle me-1"></i> Clear Cart
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Quick Add Customer Modal -->
<div class="modal fade" id="quickCustomerModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="quickCustomerForm">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="bi bi-person-plus me-2"></i>Quick Add Customer</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="full_name" id="qcFullName" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone Number</label>
                        <input type="tel" class="form-control" name="phone" id="qcPhone" placeholder="09XX XXX XXXX">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email (Optional)</label>
                        <input type="email" class="form-control" name="email" id="qcEmail">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Add & Select</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($hasHeldOrdersTable): ?>
<!-- Held Orders Modal -->
<div class="modal fade" id="heldOrdersModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title"><i class="bi bi-clock-history me-2"></i>Held Orders</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="heldOrdersList">
                    <div class="text-center py-4">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-2 text-muted">Loading held orders...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>

<script>
let cart = [];
let selectedCategory = '';
let selectedCustomerId = 1; // Default: Walk-in Customer

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('barcodeInput').focus();
    
    // Customer selection
    const customerSelect = document.getElementById('customerSelect');
    if (customerSelect) {
        customerSelect.addEventListener('change', function() {
            selectedCustomerId = parseInt(this.value);
            const selectedOption = this.options[this.selectedIndex];
            const points = selectedOption.dataset.points;
            
            if (points && selectedCustomerId !== 1) {
                document.getElementById('customerPoints').style.display = 'block';
                document.getElementById('pointsValue').textContent = parseInt(points).toLocaleString();
            } else {
                document.getElementById('customerPoints').style.display = 'none';
            }
        });
    }
    
    // Quick add customer form
    const quickCustomerForm = document.getElementById('quickCustomerForm');
    if (quickCustomerForm) {
        quickCustomerForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData();
            formData.append('action', 'add');
            formData.append('full_name', document.getElementById('qcFullName').value);
            formData.append('phone', document.getElementById('qcPhone').value);
            formData.append('email', document.getElementById('qcEmail').value);
            formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');
            
            fetch('../admin/api/save-customer.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    showToast('Customer added successfully!', 'success');
                    bootstrap.Modal.getInstance(document.getElementById('quickCustomerModal')).hide();
                    // Add to select and select it
                    location.reload();
                } else {
                    showToast(data.message || 'Error adding customer', 'danger');
                }
            })
            .catch(err => {
                console.error(err);
                showToast('Error adding customer', 'danger');
            });
        });
    }
    
    // Load held orders when modal opens
    const heldOrdersModal = document.getElementById('heldOrdersModal');
    if (heldOrdersModal) {
        heldOrdersModal.addEventListener('show.bs.modal', loadHeldOrders);
    }
    
    // Quick cash buttons
    document.querySelectorAll('.quick-cash').forEach(btn => {
        btn.addEventListener('click', function() {
            const amount = this.dataset.amount;
            if (amount === 'exact') {
                const total = parseFloat(document.getElementById('total').textContent.replace('₱', '').replace(',', ''));
                document.getElementById('amountPaid').value = total.toFixed(2);
            } else {
                document.getElementById('amountPaid').value = parseFloat(amount).toFixed(2);
            }
            updateChange();
        });
    });
    
    // Payment method radio buttons
    document.querySelectorAll('input[name="paymentMethod"]').forEach(radio => {
        radio.addEventListener('change', function() {
            if (this.value === 'cash') {
                document.getElementById('amountPaidDiv').style.display = 'block';
                updateChange();
            } else {
                document.getElementById('amountPaidDiv').style.display = 'none';
                document.getElementById('completeBtn').disabled = cart.length === 0;
            }
        });
    });
    
    // Category filter
    document.getElementById('categoryFilter').addEventListener('change', function() {
        selectedCategory = this.value;
        filterProducts();
    });
    
    // Product search filter
    document.getElementById('productSearch').addEventListener('input', filterProducts);
});

// Filter products displayed on page (PHP-rendered)
function filterProducts() {
    const searchTerm = document.getElementById('productSearch').value.toLowerCase();
    const productItems = document.querySelectorAll('.product-item');
    let visibleCount = 0;
    
    productItems.forEach(item => {
        const name = item.dataset.name || '';
        const barcode = item.dataset.barcode || '';
        const category = item.dataset.category || '';
        
        const matchesSearch = name.includes(searchTerm) || barcode.includes(searchTerm);
        const matchesCategory = !selectedCategory || category == selectedCategory;
        
        if (matchesSearch && matchesCategory) {
            item.style.display = '';
            visibleCount++;
        } else {
            item.style.display = 'none';
        }
    });
    
    // Update product count
    document.getElementById('productCount').textContent = visibleCount;
}

// Search product by barcode
document.getElementById('searchBtn').addEventListener('click', searchProduct);
document.getElementById('barcodeInput').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        searchProduct();
    }
});

function searchProduct() {
    const barcode = document.getElementById('barcodeInput').value.trim();
    if (!barcode) return;
    
    fetch('api/search-product.php?barcode=' + encodeURIComponent(barcode))
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                addToCart(data.product);
                document.getElementById('barcodeInput').value = '';
                document.getElementById('barcodeInput').focus();
            } else {
                showToast(data.message || 'Product not found', 'warning');
            }
        })
        .catch(err => {
            console.error('Error searching product:', err);
            showToast('Error searching product', 'danger');
        });
}

function addToCart(product) {
    if (product.stock_quantity === 0) {
        showToast('Product is out of stock', 'warning');
        return;
    }
    
    const existingItem = cart.find(item => item.id === product.id);
    
    if (existingItem) {
        if (existingItem.quantity < product.stock_quantity) {
            existingItem.quantity++;
            showToast(`${product.name} quantity updated`, 'success');
        } else {
            showToast('Insufficient stock available', 'warning');
            return;
        }
    } else {
        cart.push({
            id: product.id,
            barcode: product.barcode,
            name: product.name,
            price: parseFloat(product.price),
            quantity: 1,
            stock: product.stock_quantity
        });
        showToast(`${product.name} added to cart`, 'success');
    }
    
    // Update visual stock on product card
    updateProductCardStock(product.id);
    
    document.getElementById('cart-tab').click();
    renderCart();
    updateSummary();
}

// Update visual stock quantity on product cards
function updateProductCardStock(productId) {
    const productCard = document.querySelector(`.product-card[data-product-id="${productId}"]`);
    if (!productCard) return;
    
    const cartItem = cart.find(item => item.id === productId);
    if (!cartItem) return;
    
    const originalStock = parseInt(productCard.dataset.originalStock) || cartItem.stock;
    const availableStock = originalStock - cartItem.quantity;
    const stockBadge = productCard.querySelector('.badge.position-absolute');
    
    if (stockBadge) {
        stockBadge.textContent = availableStock;
        
        // Update badge color based on remaining stock
        stockBadge.classList.remove('bg-success', 'bg-warning', 'bg-danger');
        if (availableStock > 10) {
            stockBadge.classList.add('bg-success');
        } else if (availableStock > 0) {
            stockBadge.classList.add('bg-warning');
        } else {
            stockBadge.classList.add('bg-danger');
        }
        
        // Disable card if out of stock
        if (availableStock === 0) {
            productCard.classList.add('opacity-50');
            productCard.style.cursor = 'not-allowed';
            productCard.removeAttribute('onclick');
            
            // Add out of stock overlay if not exists
            const imgWrapper = productCard.querySelector('.product-img-wrapper');
            if (imgWrapper && !imgWrapper.querySelector('.out-of-stock-overlay')) {
                const overlay = document.createElement('div');
                overlay.className = 'out-of-stock-overlay';
                overlay.innerHTML = '<span class="badge bg-danger">Out of Stock</span>';
                imgWrapper.appendChild(overlay);
            }
        }
    }
}

// Restore stock when item removed from cart
function restoreProductCardStock(productId, restoredQty) {
    const productCard = document.querySelector(`.product-card[data-product-id="${productId}"]`);
    if (!productCard) return;
    
    const stockBadge = productCard.querySelector('.badge.position-absolute');
    if (stockBadge) {
        const currentStock = parseInt(stockBadge.textContent) || 0;
        const newStock = currentStock + restoredQty;
        stockBadge.textContent = newStock;
        
        // Update badge color
        stockBadge.classList.remove('bg-success', 'bg-warning', 'bg-danger');
        if (newStock > 10) {
            stockBadge.classList.add('bg-success');
        } else if (newStock > 0) {
            stockBadge.classList.add('bg-warning');
        } else {
            stockBadge.classList.add('bg-danger');
        }
        
        // Re-enable card if back in stock
        if (newStock > 0 && productCard.classList.contains('opacity-50')) {
            const originalStock = parseInt(productCard.dataset.originalStock) || newStock;
            productCard.classList.remove('opacity-50');
            productCard.style.cursor = 'pointer';
            
            // Restore onclick handler
            const barcode = productCard.closest('.product-item').dataset.barcode;
            const name = productCard.querySelector('.card-title').textContent;
            const price = parseFloat(productCard.querySelector('.text-primary').textContent.replace('₱', '').replace(',', ''));
            const categoryId = productCard.closest('.product-item').dataset.category;
            
            productCard.setAttribute('onclick', `addToCart({
                id: ${productId},
                barcode: '${barcode}',
                name: '${name.replace(/'/g, "\\'")}',
                price: ${price},
                stock_quantity: ${originalStock},
                category_id: ${categoryId || 'null'}
            })`);
            
            // Remove out of stock overlay
            const overlay = productCard.querySelector('.out-of-stock-overlay');
            if (overlay) {
                overlay.remove();
            }
        }
    }
}

function removeFromCart(productId) {
    const item = cart.find(i => i.id === productId);
    if (item) {
        showToast(`${item.name} removed`, 'info');
        // Restore stock visually
        restoreProductCardStock(productId, item.quantity);
    }
    cart = cart.filter(item => item.id !== productId);
    renderCart();
    updateSummary();
}

function updateQuantity(productId, newQty) {
    const item = cart.find(item => item.id === productId);
    if (item) {
        const oldQty = item.quantity;
        if (newQty <= 0) {
            removeFromCart(productId);
        } else if (newQty <= item.stock) {
            item.quantity = newQty;
            
            // Update visual stock on product card
            const stockDiff = oldQty - newQty;
            if (stockDiff !== 0) {
                restoreProductCardStock(productId, stockDiff);
            }
            
            renderCart();
            updateSummary();
        } else {
            showToast('Insufficient stock', 'warning');
        }
    }
}

function renderCart() {
    const tbody = document.getElementById('cartItems');
    const totalItems = cart.reduce((sum, item) => sum + item.quantity, 0);
    
    // Update cart badges
    document.getElementById('cartCount').textContent = `${totalItems} item${totalItems !== 1 ? 's' : ''}`;
    document.getElementById('cartBadge').textContent = cart.length;
    
    if (cart.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center text-muted py-5">
                    <i class="bi bi-cart3 fs-1 d-block mb-2 opacity-50"></i>
                    <strong>Cart is empty</strong><br>
                    <small>Scan a product barcode or browse products to begin</small>
                </td>
            </tr>
        `;
        document.getElementById('holdBtn').disabled = true;
        return;
    }
    
    document.getElementById('holdBtn').disabled = false;
    
    tbody.innerHTML = cart.map(item => `
        <tr>
            <td>
                <strong>${item.name}</strong><br>
                <small class="text-muted">${item.barcode}</small>
            </td>
            <td>₱${item.price.toFixed(2)}</td>
            <td>
                <div class="input-group input-group-sm">
                    <button class="btn btn-outline-secondary" type="button" onclick="updateQuantity(${item.id}, ${item.quantity - 1})">-</button>
                    <input type="number" class="form-control text-center" value="${item.quantity}" min="1" max="${item.stock}" 
                        onchange="updateQuantity(${item.id}, parseInt(this.value))" style="max-width: 50px;">
                    <button class="btn btn-outline-secondary" type="button" onclick="updateQuantity(${item.id}, ${item.quantity + 1})">+</button>
                </div>
            </td>
            <td class="fw-semibold">₱${(item.price * item.quantity).toFixed(2)}</td>
            <td>
                <button class="btn btn-sm btn-outline-danger" onclick="removeFromCart(${item.id})" title="Remove">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        </tr>
    `).join('');
}

function updateSummary() {
    const subtotal = cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
    const discount = parseFloat(document.getElementById('discountInput').value) || 0;
    const taxableAmount = Math.max(0, subtotal - discount);
    const tax = taxableAmount * <?php echo TAX_RATE; ?>;
    const total = subtotal + tax - discount;
    
    document.getElementById('subtotal').textContent = '₱' + subtotal.toLocaleString('en-PH', {minimumFractionDigits: 2});
    document.getElementById('tax').textContent = '₱' + tax.toLocaleString('en-PH', {minimumFractionDigits: 2});
    document.getElementById('total').textContent = '₱' + total.toLocaleString('en-PH', {minimumFractionDigits: 2});
    
    document.getElementById('completeBtn').disabled = cart.length === 0;
    
    updateChange();
}

function updateChange() {
    const totalText = document.getElementById('total').textContent.replace('₱', '').replace(/,/g, '');
    const total = parseFloat(totalText) || 0;
    const amountPaid = parseFloat(document.getElementById('amountPaid').value) || 0;
    const change = amountPaid - total;
    
    const changeEl = document.getElementById('change');
    changeEl.textContent = '₱' + Math.max(0, change).toLocaleString('en-PH', {minimumFractionDigits: 2});
    changeEl.className = change >= 0 ? 'text-success fs-5' : 'text-danger fs-5';
    
    const paymentMethod = document.querySelector('input[name="paymentMethod"]:checked').value;
    document.getElementById('completeBtn').disabled = cart.length === 0 || (paymentMethod === 'cash' && amountPaid < total);
}

function showToast(message, type = 'info') {
    // Create toast container if not exists
    let container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        container.className = 'toast-container position-fixed top-0 end-0 p-3';
        container.style.zIndex = '9999';
        document.body.appendChild(container);
    }
    
    const toast = document.createElement('div');
    toast.className = `toast align-items-center text-white bg-${type} border-0`;
    toast.setAttribute('role', 'alert');
    toast.innerHTML = `
        <div class="d-flex">
            <div class="toast-body">${message}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    `;
    container.appendChild(toast);
    
    const bsToast = new bootstrap.Toast(toast, { delay: 2000 });
    bsToast.show();
    toast.addEventListener('hidden.bs.toast', () => toast.remove());
}

document.getElementById('discountInput').addEventListener('input', updateSummary);
document.getElementById('amountPaid').addEventListener('input', updateChange);

document.getElementById('clearBtn').addEventListener('click', function() {
    if (cart.length === 0) return;
    if (confirm('Clear all items from cart?')) {
        // Restore all stock visually before clearing
        cart.forEach(item => {
            restoreProductCardStock(item.id, item.quantity);
        });
        cart = [];
        renderCart();
        updateSummary();
        document.getElementById('discountInput').value = 0;
        document.getElementById('amountPaid').value = '';
        showToast('Cart cleared', 'info');
    }
});

// Hold Order functionality
document.getElementById('holdBtn').addEventListener('click', function() {
    if (cart.length === 0) return;
    
    const notes = prompt('Enter a note for this held order (optional):');
    
    const data = {
        action: 'hold',
        customer_id: selectedCustomerId,
        items: cart,
        subtotal: cart.reduce((sum, item) => sum + (item.price * item.quantity), 0),
        notes: notes || ''
    };
    
    fetch('api/held-orders.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showToast('Order held successfully! Code: ' + data.order_code, 'success');
            cart = [];
            renderCart();
            updateSummary();
            document.getElementById('discountInput').value = 0;
            document.getElementById('amountPaid').value = '';
            setTimeout(() => location.reload(), 1000);
        } else {
            showToast(data.message || 'Error holding order', 'danger');
        }
    })
    .catch(err => {
        console.error(err);
        showToast('Error holding order', 'danger');
    });
});

// Load held orders
function loadHeldOrders() {
    fetch('api/held-orders.php?action=list')
        .then(res => res.json())
        .then(data => {
            const container = document.getElementById('heldOrdersList');
            if (data.success && data.orders.length > 0) {
                container.innerHTML = data.orders.map(order => `
                    <div class="card mb-2">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <strong class="text-primary">${order.order_code}</strong>
                                    <br><small class="text-muted">${order.created_at}</small>
                                    ${order.customer_name ? '<br><small><i class="bi bi-person"></i> ' + order.customer_name + '</small>' : ''}
                                    ${order.notes ? '<br><small class="text-info"><i class="bi bi-sticky"></i> ' + order.notes + '</small>' : ''}
                                </div>
                                <div class="text-end">
                                    <strong>₱${parseFloat(order.subtotal).toLocaleString('en-PH', {minimumFractionDigits: 2})}</strong>
                                    <br><small>${order.item_count} items</small>
                                </div>
                            </div>
                            <div class="mt-2">
                                <button class="btn btn-sm btn-primary" onclick="resumeOrder(${order.id})">
                                    <i class="bi bi-play-fill"></i> Resume
                                </button>
                                <button class="btn btn-sm btn-outline-danger" onclick="cancelHeldOrder(${order.id})">
                                    <i class="bi bi-x"></i> Cancel
                                </button>
                            </div>
                        </div>
                    </div>
                `).join('');
            } else {
                container.innerHTML = '<div class="text-center py-4 text-muted"><i class="bi bi-inbox fs-1 d-block mb-2"></i>No held orders</div>';
            }
        })
        .catch(err => {
            console.error(err);
            document.getElementById('heldOrdersList').innerHTML = '<div class="text-center text-danger py-4">Error loading orders</div>';
        });
}

function resumeOrder(orderId) {
    fetch('api/held-orders.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'resume', order_id: orderId })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            cart = data.items;
            if (data.customer_id) {
                const customerSelect = document.getElementById('customerSelect');
                if (customerSelect) {
                    customerSelect.value = data.customer_id;
                    selectedCustomerId = data.customer_id;
                }
            }
            renderCart();
            updateSummary();
            bootstrap.Modal.getInstance(document.getElementById('heldOrdersModal')).hide();
            document.getElementById('cart-tab').click();
            showToast('Order resumed successfully!', 'success');
        } else {
            showToast(data.message || 'Error resuming order', 'danger');
        }
    });
}

function cancelHeldOrder(orderId) {
    if (!confirm('Cancel this held order?')) return;
    
    fetch('api/held-orders.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'cancel', order_id: orderId })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showToast('Order cancelled', 'info');
            loadHeldOrders();
        } else {
            showToast(data.message || 'Error cancelling order', 'danger');
        }
    });
}

document.getElementById('completeBtn').addEventListener('click', function() {
    if (cart.length === 0) return;
    
    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Processing...';
    
    const subtotal = cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
    const discount = parseFloat(document.getElementById('discountInput').value) || 0;
    const taxableAmount = Math.max(0, subtotal - discount);
    const tax = taxableAmount * <?php echo TAX_RATE; ?>;
    const total = subtotal + tax - discount;
    const paymentMethod = document.querySelector('input[name="paymentMethod"]:checked').value;
    const amountPaid = paymentMethod === 'cash' ? parseFloat(document.getElementById('amountPaid').value) : total;
    
    const data = {
        items: cart,
        customer_id: selectedCustomerId,
        subtotal: subtotal,
        tax: tax,
        discount: discount,
        total: total,
        payment_method: paymentMethod,
        amount_paid: amountPaid,
        change: amountPaid - total
    };
    
    fetch('api/complete-sale.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showToast('Sale completed successfully!', 'success');
            window.open('view-receipt.php?id=' + data.transaction_db_id, '_blank');
            
            cart = [];
            renderCart();
            updateSummary();
            document.getElementById('discountInput').value = 0;
            document.getElementById('amountPaid').value = '';
            
            // Reset customer to Walk-in
            const customerSelect = document.getElementById('customerSelect');
            if (customerSelect) {
                customerSelect.value = 1;
                selectedCustomerId = 1;
                document.getElementById('customerPoints').style.display = 'none';
            }
            
            // Reload page to update stock quantities
            setTimeout(() => {
                location.reload();
            }, 1500);
        } else {
            let errorMsg = data.message || 'Error completing sale';
            if (data.stock_errors && data.stock_errors.length > 0) {
                errorMsg += ':<br>' + data.stock_errors.join('<br>');
            }
            showToast(errorMsg, 'danger');
        }
    })
    .catch(err => {
        console.error(err);
        showToast('Error completing sale. Please try again.', 'danger');
    })
    .finally(() => {
        btn.disabled = cart.length === 0;
        btn.innerHTML = '<i class="bi bi-check-circle me-1"></i> Complete Sale';
    });
});
</script>

<style>
.product-card {
    transition: all 0.2s ease;
    overflow: hidden;
}
.product-card:hover:not(.opacity-50) {
    transform: translateY(-3px);
    box-shadow: 0 6px 20px rgba(0,0,0,0.15) !important;
}
.product-card.opacity-50 {
    cursor: not-allowed !important;
}
.product-img-wrapper {
    height: 80px;
    overflow: hidden;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}
.product-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.3s ease;
}
.product-img-placeholder {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: rgba(255,255,255,0.7);
    font-size: 2rem;
}
.product-card:hover .product-img {
    transform: scale(1.05);
}
.out-of-stock-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    display: flex;
    align-items: center;
    justify-content: center;
}
#cartTable input[type="number"]::-webkit-inner-spin-button,
#cartTable input[type="number"]::-webkit-outer-spin-button {
    -webkit-appearance: none;
    margin: 0;
}
</style>
