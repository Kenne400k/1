<?php
$page_title = 'Order Product';
require_once '../config/header.php';
require_once '../config/database.php';
require_once '../config/api_config.php';
require_once '../config/exchange_rate.php';

// Get product ID from URL
$productId = isset($_GET['product']) ? intval($_GET['product']) : 0;
$exchangeRate = getExchangeRate(); // For optional VND display

// Define product types based on requirements
$emailProducts = [55, 56, 31, 58];
$promptProducts = [14, 15, 16, 17, 24, 25, 26, 27, 28, 29, 30, 45, 36, 38, 37, 39, 32, 33, 34, 35, 42, 41, 40, 19, 23];
$imageProducts = [14, 15, 16, 17, 24, 25, 26, 27, 28, 29, 30, 36, 37, 38, 39, 32, 42, 41, 43, 40, 19, 23];

// Function to get product details from API
function getProductDetails($productId) {
    $postData = [
        'key' => API_KEY,
        'action' => 'products'
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, API_URL);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    curl_close($ch);

    if ($response) {
        $products = json_decode($response, true);
        if (is_array($products)) {
            foreach ($products as $product) {
                if ($product['product'] == $productId) {
                    return $product;
                }
            }
        }
    }
    return null;
}

// Function to place product order
function placeProductOrder($productId, $quantity, $requireInfo, $imageFiles = null) {
    $boundary = '----WebKitFormBoundary' . uniqid();
    $eol = "\r\n";
    
    $data = '';
    
    // Add basic fields
    $data .= '--' . $boundary . $eol;
    $data .= 'Content-Disposition: form-data; name="key"' . $eol . $eol;
    $data .= API_KEY . $eol;
    
    $data .= '--' . $boundary . $eol;
    $data .= 'Content-Disposition: form-data; name="action"' . $eol . $eol;
    $data .= 'add_product_order' . $eol;
    
    $data .= '--' . $boundary . $eol;
    $data .= 'Content-Disposition: form-data; name="product"' . $eol . $eol;
    $data .= $productId . $eol;
    
    $data .= '--' . $boundary . $eol;
    $data .= 'Content-Disposition: form-data; name="quantity"' . $eol . $eol;
    $data .= $quantity . $eol;
    
    // Add require field (text info or empty)
    if (!empty($requireInfo)) {
        $data .= '--' . $boundary . $eol;
        $data .= 'Content-Disposition: form-data; name="require"' . $eol . $eol;
        $data .= $requireInfo . $eol;
    }
    
    // Add image files if provided
    if (!empty($imageFiles) && is_array($imageFiles['tmp_name'])) {
        foreach ($imageFiles['tmp_name'] as $index => $tmpName) {
            if (is_uploaded_file($tmpName)) {
                $fileName = $imageFiles['name'][$index];
                $fileContent = file_get_contents($tmpName);
                $mimeType = mime_content_type($tmpName);
                
                $data .= '--' . $boundary . $eol;
                $data .= 'Content-Disposition: form-data; name="require[]"; filename="' . $fileName . '"' . $eol;
                $data .= 'Content-Type: ' . $mimeType . $eol . $eol;
                $data .= $fileContent . $eol;
            }
        }
    }
    
    $data .= '--' . $boundary . '--' . $eol;

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, API_URL);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: multipart/form-data; boundary=' . $boundary,
        'Content-Length: ' . strlen($data)
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode == 200 && $response) {
        return json_decode($response, true);
    }
    return false;
}

// Handle form submission
$orderResult = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_order'])) {
    $productId = intval($_POST['product']);
    $quantity = intval($_POST['quantity']);
    $requireText = isset($_POST['require_text']) ? trim($_POST['require_text']) : '';
    
    // Get product details
    $product = getProductDetails($productId);
    
    if (!$product) {
        $error = $lang === 'vi' ? 'Không tìm thấy sản phẩm' : 'Product not found';
    } elseif ($quantity < $product['min'] || $quantity > $product['max']) {
        $error = $lang === 'vi' 
            ? "Số lượng phải từ {$product['min']} đến {$product['max']}" 
            : "Quantity must be between {$product['min']} and {$product['max']}";
    } else {
        // Validate based on product type
        $needsEmail = in_array($productId, $emailProducts);
        $needsPrompt = in_array($productId, $promptProducts);
        $needsImage = in_array($productId, $imageProducts);
        
        // Check email products
        if ($needsEmail && empty($requireText)) {
            $error = $lang === 'vi' ? 'Vui lòng nhập email!' : 'Please enter email!';
        }
        // Check prompt products
        elseif ($needsPrompt && !$needsEmail && empty($requireText)) {
            $error = $lang === 'vi' ? 'Vui lòng nhập prompt/mô tả!' : 'Please enter prompt/description!';
        }
        // Check image products (if images are required, not optional)
        elseif ($needsImage && !$needsPrompt && empty($_FILES['images']['tmp_name'][0])) {
            $error = $lang === 'vi' ? 'Vui lòng upload ít nhất 1 ảnh!' : 'Please upload at least 1 image!';
        } else {
            // Validate image files if uploaded
            if (!empty($_FILES['images']['tmp_name'][0])) {
                $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
                $maxFileSize = 5 * 1024 * 1024; // 5MB
                
                foreach ($_FILES['images']['tmp_name'] as $index => $tmpName) {
                    if (is_uploaded_file($tmpName)) {
                        $fileSize = $_FILES['images']['size'][$index];
                        $fileType = mime_content_type($tmpName);
                        
                        if (!in_array($fileType, $allowedTypes)) {
                            $error = $lang === 'vi' 
                                ? 'Chỉ chấp nhận file ảnh (JPG, PNG, GIF, WEBP)' 
                                : 'Only image files accepted (JPG, PNG, GIF, WEBP)';
                            break;
                        }
                        
                        if ($fileSize > $maxFileSize) {
                            $error = $lang === 'vi' 
                                ? 'Kích thước file không được vượt quá 5MB' 
                                : 'File size must not exceed 5MB';
                            break;
                        }
                    }
                }
            }
            
            if (!$error) {
                // Calculate price IN USD (primary currency)
                $pricePerUnit = floatval($product['rate']); // Already in USD from API
                $totalPriceUSD = $pricePerUnit * $quantity;

                // Check balance (user balance is now in USD)
                if ($user['sodu'] < $totalPriceUSD) {
                    $error = $lang === 'vi' 
                        ? "Số dư không đủ! Cần: $" . number_format($totalPriceUSD, 2) . ". Số dư hiện tại: $" . number_format($user['sodu'], 2)
                        : "Insufficient balance! Required: $" . number_format($totalPriceUSD, 2) . ". Current: $" . number_format($user['sodu'], 2);
                } else {
                    // Place order
                    $hasImages = !empty($_FILES['images']['tmp_name'][0]);
                    $result = placeProductOrder(
                        $productId, 
                        $quantity, 
                        $requireText,
                        $hasImages ? $_FILES['images'] : null
                    );
                    
                    if ($result && isset($result['order'])) {
                        $orderResult = $result;
                        
                        // Save to database
                        $mysqli->begin_transaction();
                        
                        try {
                            $imagePaths = [];
                            
                            // Save images if uploaded
                            if ($hasImages) {
                                $uploadDir = '../uploads/product_orders/';
                                if (!file_exists($uploadDir)) {
                                    mkdir($uploadDir, 0755, true);
                                }
                                
                                foreach ($_FILES['images']['tmp_name'] as $index => $tmpName) {
                                    if (is_uploaded_file($tmpName)) {
                                        $ext = pathinfo($_FILES['images']['name'][$index], PATHINFO_EXTENSION);
                                        $newFileName = $result['order'] . '_' . $index . '_' . time() . '.' . $ext;
                                        $uploadPath = $uploadDir . $newFileName;
                                        
                                        if (move_uploaded_file($tmpName, $uploadPath)) {
                                            $imagePaths[] = $newFileName;
                                        }
                                    }
                                }
                            }
                            
                            // Determine require type
                            $requireType = 'email';
                            if ($needsEmail) {
                                $requireType = 'email';
                            } elseif ($needsPrompt && !empty($imagePaths)) {
                                $requireType = 'mixed';
                            } elseif ($needsPrompt) {
                                $requireType = 'prompt';
                            } elseif ($needsImage) {
                                $requireType = 'image';
                            }
                            
                            $requireImagesJson = !empty($imagePaths) ? json_encode($imagePaths) : NULL;
                            
                            // Insert into product_orders table - PRICE IN USD
                            $stmt = $mysqli->prepare("
                                INSERT INTO product_orders 
                                (order_id, user_id, product_id, product_name, category, quantity, price, 
                                 require_type, require_text, require_images, status) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
                            ");
                            
                            $category = $product['category'] ?? 'N/A';
                            $requireTextVal = !empty($requireText) ? $requireText : NULL;
                            
                            $stmt->bind_param(
                                "siissiisss",
                                $result['order'],
                                $user['id'],
                                $productId,
                                $product['name'],
                                $category,
                                $quantity,
                                $totalPriceUSD, // Store price in USD
                                $requireType,
                                $requireTextVal,
                                $requireImagesJson
                            );
                            $stmt->execute();
                            
                            // Update user balance (in USD)
                            $updateBalance = $mysqli->prepare("UPDATE Users SET sodu = sodu - ? WHERE id = ?");
                            $updateBalance->bind_param("di", $totalPriceUSD, $user['id']);
                            $updateBalance->execute();
                            
                            // Insert transaction (in USD)
                            $transContent = ($lang === 'vi' ? 'Đặt sản phẩm: ' : 'Order product: ') 
                                . $product['name'] 
                                . ' - Order ID: ' . $result['order'];
                            
                            $insertTrans = $mysqli->prepare("
                                INSERT INTO Transactions (user_id, amount, type, content) 
                                VALUES (?, ?, 'product_order', ?)
                            ");
                            $insertTrans->bind_param("ids", $user['id'], $totalPriceUSD, $transContent);
                            $insertTrans->execute();
                            
                            $mysqli->commit();
                            $user['sodu'] -= $totalPriceUSD;
                            
                        } catch (Exception $e) {
                            $mysqli->rollback();
                            $error = $lang === 'vi' 
                                ? 'Lỗi lưu đơn hàng: ' . $e->getMessage() 
                                : 'Error saving order: ' . $e->getMessage();
                            $orderResult = null;
                        }
                        
                    } elseif ($result && isset($result['error'])) {
                        $error = $result['error'];
                    } else {
                        $error = $lang === 'vi' ? 'Có lỗi xảy ra khi đặt hàng' : 'Error occurred while placing order';
                    }
                }
            }
        }
    }
}

// Get product details
$product = null;
if ($productId > 0) {
    $product = getProductDetails($productId);
    if ($product) {
        $product['rate_usd'] = floatval($product['rate']); // Price in USD
        $product['rate_vnd'] = convertUSDtoVND($product['rate_usd']); // Optional VND display
    }
}

// Determine product type
$needsEmail = in_array($productId, $emailProducts);
$needsPrompt = in_array($productId, $promptProducts);
$needsImage = in_array($productId, $imageProducts);
$isOptionalImage = $needsPrompt && $needsImage; // Products with both prompt and image are optional images

require_once '../config/sidebar.php';
?>

<style>
    .page-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border-radius: 12px;
        padding: 20px 25px;
        margin-bottom: 25px;
        color: white;
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }

    .page-header h1 {
        font-size: 24px;
        font-weight: 700;
        margin: 0 0 5px 0;
        color: white !important;
    }

    .page-header p {
        font-size: 14px;
        opacity: 0.9;
        margin: 0;
    }

    .exchange-rate-info {
        background: linear-gradient(135deg, #e8f4fd, #f0f9ff);
        border-left: 4px solid #3b82f6;
        padding: 12px 15px;
        border-radius: 8px;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 13px;
    }

    html.dark .exchange-rate-info {
        background: linear-gradient(135deg, #1e3a5f, #2d4a6f);
    }

    .order-container {
        max-width: 900px;
        margin: 0 auto;
    }

    .product-info-card {
        background-color: var(--content-bg);
        border-radius: 12px;
        padding: 25px;
        margin-bottom: 25px;
        border: 1px solid var(--border-color);
        box-shadow: 0 2px 8px rgba(0,0,0,0.05);
    }

    .product-header {
        display: flex;
        align-items: center;
        margin-bottom: 20px;
        padding-bottom: 15px;
        border-bottom: 2px solid var(--border-color);
    }

    .product-icon {
        width: 50px;
        height: 50px;
        background: linear-gradient(135deg, #667eea, #764ba2);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 15px;
        color: white;
        font-size: 24px;
    }

    .info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 15px;
        margin-top: 15px;
    }

    .info-item {
        background-color: var(--input-bg);
        padding: 15px;
        border-radius: 8px;
        border: 1px solid var(--border-color);
    }

    .info-label {
        font-size: 12px;
        color: var(--text-secondary);
        margin-bottom: 5px;
        display: block;
    }

    .info-value {
        font-size: 16px;
        font-weight: 600;
        color: var(--text-color);
    }

    .price-display {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .price-usd {
        font-size: 18px;
        font-weight: 700;
        color: #28a745;
    }

    .price-vnd {
        font-size: 11px;
        color: var(--text-secondary);
        font-weight: 400;
    }

    .balance-warning {
        background: linear-gradient(135deg, #d4f4dd, #e8f5e9);
        border-left: 4px solid #28a745;
        padding: 15px;
        border-radius: 8px;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 12px;
    }

    html.dark .balance-warning {
        background: linear-gradient(135deg, #1e3d25, #2d4a34);
    }

    .balance-amount {
        font-size: 20px;
        font-weight: 700;
        color: #28a745;
    }

    .balance-amount-vnd {
        font-size: 12px;
        color: var(--text-secondary);
        font-weight: 400;
        margin-top: 2px;
    }

    .order-form-card {
        background-color: var(--content-bg);
        border-radius: 12px;
        padding: 25px;
        border: 1px solid var(--border-color);
        box-shadow: 0 2px 8px rgba(0,0,0,0.05);
    }

    .form-group {
        margin-bottom: 20px;
    }

    .form-label {
        font-size: 14px;
        font-weight: 500;
        color: var(--text-color);
        margin-bottom: 8px;
        display: block;
    }

    .form-label .required {
        color: #e74c3c;
        margin-left: 3px;
    }

    .form-label .optional {
        color: #6c757d;
        margin-left: 3px;
        font-size: 12px;
        font-weight: 400;
    }

    .form-input, .form-textarea {
        width: 100%;
        padding: 12px 15px;
        background-color: var(--input-bg);
        border: 1px solid var(--border-color);
        border-radius: 8px;
        color: var(--text-color);
        font-size: 14px;
        transition: all 0.2s;
        font-family: inherit;
    }

    .form-textarea {
        min-height: 120px;
        resize: vertical;
    }

    .form-input:focus, .form-textarea:focus {
        outline: none;
        border-color: #667eea;
        box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
    }

    .form-help {
        font-size: 12px;
        color: var(--text-secondary);
        margin-top: 5px;
    }

    .image-upload-container {
        border: 2px dashed var(--border-color);
        border-radius: 12px;
        padding: 30px;
        text-align: center;
        background: var(--input-bg);
        transition: all 0.3s;
        cursor: pointer;
    }

    .image-upload-container:hover {
        border-color: #667eea;
        background: rgba(102, 126, 234, 0.05);
    }

    .image-upload-container.drag-over {
        border-color: #667eea;
        background: rgba(102, 126, 234, 0.1);
    }

    .upload-icon {
        font-size: 48px;
        color: #667eea;
        margin-bottom: 15px;
    }

    .upload-text {
        font-size: 14px;
        color: var(--text-color);
        margin-bottom: 5px;
    }

    .upload-hint {
        font-size: 12px;
        color: var(--text-secondary);
    }

    #imageInput {
        display: none;
    }

    .image-preview-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
        gap: 15px;
        margin-top: 20px;
    }

    .image-preview-item {
        position: relative;
        border-radius: 8px;
        overflow: hidden;
        border: 2px solid var(--border-color);
        aspect-ratio: 1;
    }

    .image-preview-item img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .remove-image-btn {
        position: absolute;
        top: 5px;
        right: 5px;
        background: rgba(220, 53, 69, 0.9);
        color: white;
        border: none;
        border-radius: 50%;
        width: 28px;
        height: 28px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        font-size: 16px;
        transition: all 0.2s;
    }

    .remove-image-btn:hover {
        background: #dc3545;
        transform: scale(1.1);
    }

    .cost-calculator {
        background: linear-gradient(135deg, #e8f4fd, #f0f9ff);
        border-left: 4px solid #667eea;
        padding: 15px;
        border-radius: 8px;
        margin-top: 20px;
    }

    html.dark .cost-calculator {
        background: linear-gradient(135deg, #1e3a5f, #2d4a6f);
    }

    .cost-row {
        display: flex;
        justify-content: space-between;
        margin-bottom: 8px;
        font-size: 14px;
    }

    .cost-row:last-child {
        margin-bottom: 0;
        padding-top: 8px;
        border-top: 1px solid rgba(102, 126, 234, 0.2);
        font-weight: 600;
        font-size: 16px;
    }

    .cost-vnd-equivalent {
        font-size: 11px;
        color: var(--text-secondary);
        font-weight: 400;
        margin-left: 5px;
    }

    .submit-btn {
        width: 100%;
        padding: 14px;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 16px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s;
        margin-top: 20px;
    }

    .submit-btn:hover:not(:disabled) {
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
    }

    .submit-btn:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }

    .alert {
        padding: 15px 20px;
        border-radius: 8px;
        margin-bottom: 20px;
        display: flex;
        align-items: flex-start;
        gap: 12px;
    }

    .alert-success {
        background-color: #d4edda;
        border: 1px solid #c3e6cb;
        color: #155724;
    }

    .alert-error {
        background-color: #f8d7da;
        border: 1px solid #f5c6cb;
        color: #721c24;
    }

    html.dark .alert-success {
        background-color: #1e4620;
        border-color: #2d5f2f;
        color: #9fdf9f;
    }

    html.dark .alert-error {
        background-color: #4d1f1f;
        border-color: #6b2929;
        color: #f8b4b4;
    }

    .back-link {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        color: #667eea;
        text-decoration: none;
        margin-bottom: 20px;
        font-size: 14px;
        font-weight: 500;
    }

    .back-link:hover {
        text-decoration: underline;
    }
</style>

<div class="order-container">
    <a href="/products" class="back-link">
        <i class="bi bi-arrow-left"></i>
        <?php echo $lang === 'vi' ? 'Quay lại danh sách sản phẩm' : 'Back to products'; ?>
    </a>

    <div class="page-header">
        <h1>
            <i class="bi bi-cart-plus"></i>
            <?php echo $lang === 'vi' ? 'Đặt Sản Phẩm' : 'Order Product'; ?>
        </h1>
        <p><?php echo $lang === 'vi' ? 'Điền thông tin để đặt sản phẩm' : 'Fill in information to order product'; ?></p>
    </div>

    <div class="exchange-rate-info">
        <i class="bi bi-info-circle"></i>
        <span>
            <?php 
            if ($lang === 'vi') {
                echo 'Tất cả giá được tính bằng USD. Tham khảo: 1 USD ≈ ' . number_format($exchangeRate, 0) . ' VND';
            } else {
                echo 'All prices in USD. Reference: 1 USD ≈ ' . number_format($exchangeRate, 0) . ' VND';
            }
            ?>
        </span>
    </div>

    <div class="balance-warning">
        <i class="bi bi-wallet2"></i>
        <div class="balance-info">
            <div style="font-size: 13px; color: var(--text-secondary); margin-bottom: 4px;">
                <?php echo $lang === 'vi' ? 'Số dư hiện tại' : 'Current Balance'; ?>
            </div>
            <div class="balance-amount">
                $<?php echo number_format($user['sodu'], 2); ?>
            </div>
            <div class="balance-amount-vnd">
                ≈ <?php echo number_format(convertUSDtoVND($user['sodu']), 0); ?> VND
            </div>
        </div>
    </div>

    <?php if ($orderResult): ?>
    <div class="alert alert-success">
        <i class="bi bi-check-circle-fill" style="font-size: 20px; flex-shrink: 0;"></i>
        <div>
            <strong><?php echo $lang === 'vi' ? 'Đặt hàng thành công!' : 'Order placed successfully!'; ?></strong><br>
            <?php echo $lang === 'vi' ? 'Mã đơn hàng: ' : 'Order ID: '; ?><strong><?php echo $orderResult['order']; ?></strong><br>
            <a href="/orderstatus"><?php echo $lang === 'vi' ? 'Xem đơn hàng' : 'View orders'; ?></a>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-error">
        <i class="bi bi-exclamation-triangle-fill" style="font-size: 20px; flex-shrink: 0;"></i>
        <div>
            <strong><?php echo $lang === 'vi' ? 'Lỗi!' : 'Error!'; ?></strong><br>
            <?php echo htmlspecialchars($error); ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($product): ?>
    <div class="product-info-card">
        <div class="product-header">
            <div class="product-icon">
                <i class="bi bi-box-seam"></i>
            </div>
            <div class="product-details">
                <h2><?php echo htmlspecialchars($product['name']); ?></h2>
                <div style="font-size: 13px; color: var(--text-secondary);">
                    <i class="bi bi-folder"></i>
                    <?php echo htmlspecialchars($product['category'] ?? 'N/A'); ?>
                </div>
            </div>
        </div>

        <div class="info-grid">
            <div class="info-item">
                <span class="info-label">
                    <i class="bi bi-cash"></i>
                    <?php echo $lang === 'vi' ? 'Giá mỗi sản phẩm' : 'Price per unit'; ?>
                </span>
                <div class="price-display">
                    <div class="price-usd">$<?php echo number_format($product['rate_usd'], 2); ?></div>
                    <div class="price-vnd">≈ <?php echo number_format($product['rate_vnd'], 0); ?> VND</div>
                </div>
            </div>

            <div class="info-item">
                <span class="info-label">
                    <i class="bi bi-arrow-down-circle"></i>
                    <?php echo $lang === 'vi' ? 'Tối thiểu' : 'Minimum'; ?>
                </span>
                <div class="info-value"><?php echo number_format($product['min']); ?></div>
            </div>

            <div class="info-item">
                <span class="info-label">
                    <i class="bi bi-arrow-up-circle"></i>
                    <?php echo $lang === 'vi' ? 'Tối đa' : 'Maximum'; ?>
                </span>
                <div class="info-value"><?php echo number_format($product['max']); ?></div>
            </div>

            <div class="info-item">
                <span class="info-label">
                    <i class="bi bi-check-circle"></i>
                    <?php echo $lang === 'vi' ? 'Trạng thái' : 'Status'; ?>
                </span>
                <div class="info-value" style="color: <?php echo $product['status'] === 'In stock' ? '#28a745' : '#dc3545'; ?>;">
                    <?php echo $product['status'] === 'In stock' ? ($lang === 'vi' ? 'Còn hàng' : 'In stock') : ($lang === 'vi' ? 'Hết hàng' : 'Out of stock'); ?>
                </div>
            </div>
        </div>
    </div>

    <div class="order-form-card">
        <form method="POST" id="orderForm" enctype="multipart/form-data">
            <input type="hidden" name="product" value="<?php echo $product['product']; ?>">

            <div class="form-group">
                <label class="form-label">
                    <i class="bi bi-123"></i>
                    <?php echo $lang === 'vi' ? 'Số lượng' : 'Quantity'; ?>
                    <span class="required">*</span>
                </label>
                <input 
                    type="number" 
                    name="quantity" 
                    id="quantityInput"
                    class="form-input" 
                    min="<?php echo $product['min']; ?>"
                    max="<?php echo $product['max']; ?>"
                    value="<?php echo $product['min']; ?>"
                    required
                    <?php echo $product['status'] !== 'In stock' ? 'disabled' : ''; ?>
                >
                <div class="form-help">
                    Min: <?php echo number_format($product['min']); ?> - Max: <?php echo number_format($product['max']); ?>
                </div>
            </div>

            <?php if ($needsEmail): ?>
            <!-- Email Input Field -->
            <div class="form-group">
                <label class="form-label">
                    <i class="bi bi-envelope"></i>
                    <?php echo $lang === 'vi' ? 'Email / Gmail' : 'Email / Gmail'; ?>
                    <span class="required">*</span>
                </label>
                <input 
                    type="email" 
                    name="require_text" 
                    class="form-input" 
                    placeholder="<?php echo $lang === 'vi' ? 'Nhập email của bạn (không cần mật khẩu)' : 'Enter your email (no password required)'; ?>"
                    required
                    <?php echo $product['status'] !== 'In stock' ? 'disabled' : ''; ?>
                >
                <div class="form-help">
                    <i class="bi bi-info-circle"></i>
                    <?php echo $lang === 'vi' ? 'Chỉ cần email, KHÔNG cần mật khẩu' : 'Email only, NO password required'; ?>
                </div>
            </div>

            <?php elseif ($needsPrompt): ?>
            <!-- Prompt/Description Text Area -->
            <div class="form-group">
                <label class="form-label">
                    <i class="bi bi-chat-left-text"></i>
                    <?php echo $lang === 'vi' ? 'Prompt / Mô tả' : 'Prompt / Description'; ?>
                    <span class="required">*</span>
                </label>
                <textarea 
                    name="require_text" 
                    class="form-textarea" 
                    placeholder="<?php echo $lang === 'vi' ? 'Nhập prompt hoặc mô tả chi tiết...' : 'Enter prompt or detailed description...'; ?>"
                    required
                    <?php echo $product['status'] !== 'In stock' ? 'disabled' : ''; ?>
                ></textarea>
                <div class="form-help">
                    <i class="bi bi-lightbulb"></i>
                    <?php echo $lang === 'vi' ? 'Mô tả chi tiết giúp kết quả tốt hơn' : 'Detailed description helps get better results'; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($needsImage): ?>
            <!-- Image Upload Field -->
            <div class="form-group">
                <label class="form-label">
                    <i class="bi bi-image"></i>
                    <?php echo $lang === 'vi' ? 'Upload Ảnh' : 'Upload Images'; ?>
                    <?php if ($isOptionalImage): ?>
                        <span class="optional">(<?php echo $lang === 'vi' ? 'Tuỳ chọn' : 'Optional'; ?>)</span>
                    <?php else: ?>
                        <span class="required">*</span>
                    <?php endif; ?>
                </label>
                
                <div class="image-upload-container" id="uploadContainer">
                    <input 
                        type="file" 
                        name="images[]" 
                        id="imageInput"
                        accept="image/jpeg,image/jpg,image/png,image/gif,image/webp"
                        multiple
                        <?php echo !$isOptionalImage ? 'required' : ''; ?>
                        <?php echo $product['status'] !== 'In stock' ? 'disabled' : ''; ?>
                    >
                    <div class="upload-icon">
                        <i class="bi bi-cloud-upload"></i>
                    </div>
                    <div class="upload-text">
                        <?php echo $lang === 'vi' ? 'Nhấp để chọn ảnh hoặc kéo thả vào đây' : 'Click to select images or drag and drop here'; ?>
                    </div>
                    <div class="upload-hint">
                        <?php echo $lang === 'vi' ? 'Hỗ trợ JPG, PNG, GIF, WEBP. Tối đa 5MB mỗi ảnh.' : 'Supports JPG, PNG, GIF, WEBP. Max 5MB per image.'; ?>
                    </div>
                </div>
                
                <div class="image-preview-grid" id="imagePreview"></div>
                
                <?php if (!$isOptionalImage): ?>
                <div class="form-help" style="color: #e74c3c; margin-top: 10px;">
                    <i class="bi bi-exclamation-circle"></i>
                    <?php echo $lang === 'vi' ? 'Bắt buộc phải upload ít nhất 1 ảnh!' : 'At least 1 image is required!'; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="cost-calculator">
                <h4 style="margin: 0 0 15px 0; font-size: 16px;">
                    <i class="bi bi-calculator"></i>
                    <?php echo $lang === 'vi' ? 'Tính tiền' : 'Cost Calculator'; ?>
                </h4>
                <div class="cost-row">
                    <span><?php echo $lang === 'vi' ? 'Giá mỗi sản phẩm:' : 'Price per unit:'; ?></span>
                    <span id="displayRate">
                        $<?php echo number_format($product['rate_usd'], 2); ?>
                    </span>
                </div>
                <div class="cost-row">
                    <span><?php echo $lang === 'vi' ? 'Số lượng:' : 'Quantity:'; ?></span>
                    <span id="displayQuantity"><?php echo number_format($product['min']); ?></span>
                </div>
                <div class="cost-row">
                    <span><strong><?php echo $lang === 'vi' ? 'Tổng:' : 'Total:'; ?></strong></span>
                    <span style="color: #28a745;">
                        <strong id="totalCostUSD">
                            $<?php 
                            $initialTotal = $product['rate_usd'] * $product['min'];
                            echo number_format($initialTotal, 2);
                            ?>
                        </strong>
                        <span class="cost-vnd-equivalent" id="totalCostVND">
                            (≈ <?php echo number_format(convertUSDtoVND($initialTotal), 0); ?> VND)
                        </span>
                    </span>
                </div>
            </div>

            <button 
                type="submit" 
                name="submit_order" 
                class="submit-btn"
                id="submitBtn"
                <?php echo $product['status'] !== 'In stock' ? 'disabled' : ''; ?>
            >
                <i class="bi bi-check-circle"></i>
                <?php echo $lang === 'vi' ? 'Đặt Hàng Ngay' : 'Place Order Now'; ?>
            </button>
        </form>
    </div>

    <?php else: ?>
    <div class="alert alert-error">
        <i class="bi bi-exclamation-triangle-fill" style="font-size: 20px;"></i>
        <div>
            <strong><?php echo $lang === 'vi' ? 'Không tìm thấy sản phẩm!' : 'Product not found!'; ?></strong><br>
            <?php echo $lang === 'vi' ? 'Vui lòng quay lại và chọn sản phẩm.' : 'Please go back and select a product.'; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const isVietnamese = <?php echo $lang === 'vi' ? 'true' : 'false'; ?>;
    let priceUSD = <?php echo $product ? $product['rate_usd'] : 0; ?>; // Price in USD
    let exchangeRate = <?php echo $exchangeRate; ?>; // USD to VND rate
    const needsImage = <?php echo $needsImage ? 'true' : 'false'; ?>;
    const isOptionalImage = <?php echo $isOptionalImage ? 'true' : 'false'; ?>;

    const quantityInput = document.getElementById('quantityInput');
    const displayQuantity = document.getElementById('displayQuantity');
    const totalCostUSD = document.getElementById('totalCostUSD');
    const totalCostVND = document.getElementById('totalCostVND');
    const imageInput = document.getElementById('imageInput');
    const uploadContainer = document.getElementById('uploadContainer');
    const imagePreview = document.getElementById('imagePreview');
    const submitBtn = document.getElementById('submitBtn');
    
    let selectedFiles = [];

    // Calculate cost in USD
    function calculateCost() {
        if (!quantityInput || !displayQuantity || !totalCostUSD) return;

        const quantity = parseInt(quantityInput.value) || 0;
        displayQuantity.textContent = quantity.toLocaleString('en-US');

        const costUSD = priceUSD * quantity;
        const costVND = costUSD * exchangeRate;

        totalCostUSD.textContent = '$' + costUSD.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });

        if (totalCostVND) {
            totalCostVND.textContent = '(≈ ' + costVND.toLocaleString('vi-VN', {
                minimumFractionDigits: 0,
                maximumFractionDigits: 0
            }) + ' VND)';
        }
    }

    if (quantityInput) {
        quantityInput.addEventListener('input', calculateCost);
    }

    // Image upload handling
    if (needsImage && uploadContainer && imageInput) {
        uploadContainer.addEventListener('click', () => {
            imageInput.click();
        });

        // Drag and drop
        uploadContainer.addEventListener('dragover', (e) => {
            e.preventDefault();
            uploadContainer.classList.add('drag-over');
        });

        uploadContainer.addEventListener('dragleave', () => {
            uploadContainer.classList.remove('drag-over');
        });

        uploadContainer.addEventListener('drop', (e) => {
            e.preventDefault();
            uploadContainer.classList.remove('drag-over');
            
            const files = Array.from(e.dataTransfer.files);
            handleFiles(files);
        });

        imageInput.addEventListener('change', (e) => {
            const files = Array.from(e.target.files);
            handleFiles(files);
        });
    }

    function handleFiles(files) {
        const validTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        const maxSize = 5 * 1024 * 1024; // 5MB

        files.forEach(file => {
            if (!validTypes.includes(file.type)) {
                alert(isVietnamese 
                    ? 'Chỉ chấp nhận file ảnh (JPG, PNG, GIF, WEBP)' 
                    : 'Only image files accepted (JPG, PNG, GIF, WEBP)');
                return;
            }

            if (file.size > maxSize) {
                alert(isVietnamese 
                    ? 'Kích thước file không được vượt quá 5MB' 
                    : 'File size must not exceed 5MB');
                return;
            }

            selectedFiles.push(file);
        });

        updateImagePreview();
        updateFileInput();
    }

    function updateImagePreview() {
        if (!imagePreview) return;
        
        imagePreview.innerHTML = '';

        selectedFiles.forEach((file, index) => {
            const reader = new FileReader();
            reader.onload = (e) => {
                const div = document.createElement('div');
                div.className = 'image-preview-item';
                div.innerHTML = `
                    <img src="${e.target.result}" alt="Preview ${index + 1}">
                    <button type="button" class="remove-image-btn" data-index="${index}">
                        <i class="bi bi-x"></i>
                    </button>
                `;
                imagePreview.appendChild(div);
            };
            reader.readAsDataURL(file);
        });

        // Update submit button state only if images are required
        if (submitBtn && !isOptionalImage) {
            submitBtn.disabled = selectedFiles.length === 0;
        }
    }

    function updateFileInput() {
        if (!imageInput) return;
        
        const dt = new DataTransfer();
        selectedFiles.forEach(file => dt.items.add(file));
        imageInput.files = dt.files;
    }

    // Remove image
    if (imagePreview) {
        imagePreview.addEventListener('click', (e) => {
            if (e.target.closest('.remove-image-btn')) {
                const index = parseInt(e.target.closest('.remove-image-btn').dataset.index);
                selectedFiles.splice(index, 1);
                updateImagePreview();
                updateFileInput();
            }
        });
    }

    // Form validation
    const orderForm = document.getElementById('orderForm');
    if (orderForm) {
        orderForm.addEventListener('submit', function(e) {
            if (needsImage && !isOptionalImage && selectedFiles.length === 0) {
                e.preventDefault();
                alert(isVietnamese 
                    ? 'Vui lòng upload ít nhất 1 ảnh!' 
                    : 'Please upload at least 1 image!');
                return false;
            }
        });
    }

    // Optional: Auto refresh exchange rate for VND display
    function updateExchangeRate() {
        fetch('/api/update_rate.php')
            .then(response => response.json())
            .then(data => {
                if (data.success && data.rate) {
                    exchangeRate = parseFloat(data.rate);
                    
                    const rateInfo = document.querySelector('.exchange-rate-info span');
                    if (rateInfo) {
                        const text = isVietnamese 
                            ? 'Tất cả giá được tính bằng USD. Tham khảo: 1 USD ≈ ' 
                            : 'All prices in USD. Reference: 1 USD ≈ ';
                        rateInfo.textContent = text + exchangeRate.toLocaleString('vi-VN') + ' VND';
                    }
                    
                    calculateCost();
                    console.log('Exchange rate updated:', exchangeRate);
                }
            })
            .catch(error => console.error('Failed to update exchange rate:', error));
    }

    // Refresh rate every 30 minutes (optional)
    const rateRefreshInterval = setInterval(updateExchangeRate, 30 * 60 * 1000);

    function addRefreshButton() {
        const rateInfo = document.querySelector('.exchange-rate-info');
        if (rateInfo) {
            const refreshBtn = document.createElement('button');
            refreshBtn.type = 'button';
            refreshBtn.innerHTML = '<i class="bi bi-arrow-clockwise"></i>';
            refreshBtn.style.cssText = `background:none; border:none; color:#3b82f6; cursor:pointer; font-size:16px; margin-left:10px; transition:transform 0.3s;`;
            refreshBtn.title = isVietnamese ? 'Làm mới tỷ giá' : 'Refresh rate';
            refreshBtn.onclick = function() {
                this.style.transform = 'rotate(360deg)';
                updateExchangeRate();
                setTimeout(() => { this.style.transform = 'rotate(0deg)'; }, 300);
            };
            rateInfo.appendChild(refreshBtn);
        }
    }
    
    addRefreshButton();

    window.addEventListener('beforeunload', function() {
        clearInterval(rateRefreshInterval);
    });
});
</script>

<?php require_once '../config/footer.php'; ?>