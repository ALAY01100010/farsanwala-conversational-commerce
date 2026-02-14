<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

function generateInvoiceImage(array $order): string {

    // 1. SETUP & FOLDERS
    $dir = __DIR__ . '/invoices';
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    if (!function_exists('imagecreatetruecolor')) {
        throw new Exception("GD Library (TrueColor) not available");
    }

    // 2. DATA PREPARATION
    $items = json_decode($order['items'] ?? '[]', true);
    if (!is_array($items)) $items = [];

    $delivery = (float)($order['delivery_charge'] ?? 0);
    
    // Calculate Height dynamically
    $width = 700;
    $height = 650 + (count($items) * 50) + ($delivery > 0 ? 40 : 0);
    
    // Create HD Image
    $im = imagecreatetruecolor($width, $height);

    // 3. COLORS & FONTS
    $white      = imagecolorallocate($im, 255, 255, 255);
    $black      = imagecolorallocate($im, 30, 30, 30);
    $gray       = imagecolorallocate($im, 100, 100, 100);
    $light_gray = imagecolorallocate($im, 245, 245, 245); 
    $border     = imagecolorallocate($im, 220, 220, 220);
    $orange     = imagecolorallocate($im, 249, 115, 22);
    $green      = imagecolorallocate($im, 22, 163, 74);

    // Font Paths (Ensure these match exactly)
    $font_bold    = __DIR__ . '/fonts/Roboto-Bold.ttf';
    $font_regular = __DIR__ . '/fonts/Roboto-Regular.ttf';

    // Fill Background White
    imagefilledrectangle($im, 0, 0, $width, $height, $white);

    // 4. HEADER ORANGE GRADIENT
    // Gradient from Deep Orange (Top) to Golden Yellow (Bottom)
    $headerHeight = 140;
    $colorTop = ['r' => 255, 'g' => 87, 'b' => 34];  // Deep Orange
    $colorBot = ['r' => 255, 'g' => 193, 'b' => 7];  // Amber/Yellow

    for ($i = 0; $i <= $headerHeight; $i++) {
        $r = $colorBot['r'] + ($colorTop['r'] - $colorBot['r']) * (1 - ($i / $headerHeight));
        $g = $colorBot['g'] + ($colorTop['g'] - $colorBot['g']) * (1 - ($i / $headerHeight));
        $b = $colorBot['b'] + ($colorTop['b'] - $colorBot['b']) * (1 - ($i / $headerHeight));
        $lineColor = imagecolorallocate($im, (int)$r, (int)$g, (int)$b);
        imageline($im, 0, $i, $width, $i, $lineColor);
    }

    // 5. LOGO (123.png) - Case Sensitive Check!
    $logoPath = __DIR__ . '/fonts/123.png';
    if (!file_exists($logoPath)) {
        // Try uppercase if lowercase not found
        $logoPath = __DIR__ . '/fonts/123.PNG';
    }

    if (file_exists($logoPath)) {
        $logo = imagecreatefrompng($logoPath);
        if ($logo) {
            list($orig_w, $orig_h) = getimagesize($logoPath);
            
            // Resize to Height 60px, Auto Width
            $new_h = 60; 
            $new_w = ($orig_w / $orig_h) * $new_h;

            // Maintain transparency on the destination
            imagealphablending($im, true); 
            
            // Place Logo at X=30, Y=30
            imagecopyresampled($im, $logo, 30, 30, 0, 0, (int)$new_w, (int)$new_h, $orig_w, $orig_h);
            imagedestroy($logo);
        }
    } else {
        // Fallback if logo missing: Just write text
        imagettftext($im, 20, 0, 30, 75, $white, $font_bold, "FARSANWALA");
    }

    // 6. ORDER ID
    $order_text = "Order #" . ($order['order_code'] ?? $order['id']);
    imagettftext($im, 14, 0, 30, 125, $white, $font_regular, $order_text);

    // 7. PAID STAMP (Top Right)
    imagefilledrectangle($im, 540, 35, 670, 85, $white);
    imagettftext($im, 20, 0, 565, 70, $green, $font_bold, "PAID");

    // 8. GLASS CARD (Customer Info)
    $y = 160;
    imagefilledrectangle($im, 20, $y, 680, $y + 110, $light_gray);
    imagerectangle($im, 20, $y, 680, $y + 110, $border);

    imagettftext($im, 11, 0, 40, $y + 30, $black, $font_bold, "Customer Details");
    imagettftext($im, 10, 0, 40, $y + 60, $gray, $font_regular, substr($order['customer_name'] ?? 'Guest', 0, 35));
    imagettftext($im, 10, 0, 40, $y + 85, $gray, $font_regular, substr($order['address'] ?? '', 0, 50));

    imagettftext($im, 10, 0, 500, $y + 60, $gray, $font_regular, date('d M Y', strtotime($order['created_at'])));
    imagettftext($im, 10, 0, 500, $y + 85, $gray, $font_regular, date('h:i A', strtotime($order['created_at'])));

    // 9. ITEMS TABLE HEADER
    $y += 130;
    imagefilledrectangle($im, 20, $y, 680, $y + 40, $orange);
    imagettftext($im, 11, 0, 40, $y + 27, $white, $font_bold, "ITEM DESCRIPTION");
    imagettftext($im, 11, 0, 480, $y + 27, $white, $font_bold, "QTY");
    imagettftext($im, 11, 0, 580, $y + 27, $white, $font_bold, "PRICE");

    // 10. ITEMS LIST
    $y += 40;
    $subTotal = 0;

    foreach ($items as $item) {
        $name = is_array($item) ? ($item['name'] ?? 'Item') : $item;
        $qty  = (int)($item['qty'] ?? 1);
        $price = (float)($item['price'] ?? 0);
        
        if (is_string($item) && preg_match('/^(\d+)\s*x\s*(.*)$/i', $item, $m)) {
            $qty = (int)$m[1]; $name = $m[2];
            if ($price == 0 && isset($order['total'])) $price = $order['total'] / count($items);
        }

        $rowTotal = $qty * $price;
        $subTotal += $rowTotal;

        $y += 35;
        
        imagettftext($im, 10, 0, 40, $y, $black, $font_regular, substr((string)$name, 0, 40));
        imagettftext($im, 10, 0, 490, $y, $gray, $font_regular, "x" . $qty);
        imagettftext($im, 10, 0, 580, $y, $black, $font_bold, number_format($price));
        
        imageline($im, 30, $y + 15, 670, $y + 15, $border);
    }

    // 11. TOTALS SECTION
    $y += 30;
    $grandTotal = $subTotal + $delivery;

    if ($delivery > 0) {
        imagettftext($im, 10, 0, 400, $y, $gray, $font_regular, "Delivery Charge:");
        imagettftext($im, 10, 0, 580, $y, $black, $font_bold, number_format($delivery));
        $y += 30;
    }

    // Grand Total Box
    $y += 10;
    imagefilledrectangle($im, 380, $y, 680, $y + 60, $orange);
    imagettftext($im, 14, 0, 400, $y + 40, $white, $font_bold, "GRAND TOTAL");
    imagettftext($im, 14, 0, 560, $y + 40, $white, $font_bold, "Rs " . number_format($grandTotal));

    // 12. FOOTER
    $y += 100;
    $footerText = "Thank you for choosing Farsanwala! 🙏";
    
    // Approximate Center
    $bbox = imagettfbbox(10, 0, $font_regular, $footerText);
    $textW = $bbox[2] - $bbox[0];
    $xFooter = ($width - $textW) / 2;
    
    imagettftext($im, 10, 0, (int)$xFooter, $y, $orange, $font_regular, $footerText);

    // 13. SAVE
    $filename = "inv_" . ($order['id'] ?? time()) . ".jpg";
    imagejpeg($im, $dir . '/' . $filename, 90);
    imagedestroy($im);

    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
    return $protocol . "://" . $_SERVER['HTTP_HOST'] . "/invoices/" . $filename;
}