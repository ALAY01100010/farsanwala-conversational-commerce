<?php
declare(strict_types=1);

require_once __DIR__ . '/WawpClient.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/razorpay_api.php';

class WhatsappBot
{
    private WawpClient $client;
    private PDO $pdo;

    // 🧠 1. PSYCHOLOGICAL UPSELLS
    private const UPSELL_LINES = [
        "💡 *Did you know?* Spicy food needs a cold fizz. Add a *Thums Up (Item 10)* to balance the heat!",
        "💡 *Go Big:* A small plate is for kids. Real foodies order 500g! *Add another plate!*",
        "💡 *Fresh Alert:* The *Fafda (Item 4)* just came out of the fryer. Get it while it's hot!",
        "💡 *Taste Bud Tease:* Imagine that soft Khaman melting in your mouth... One plate isn't enough.",
        "💡 *Be the Hero:* Don't go home empty-handed. Your family is waiting for *Samosas (Item 8)*.",
        "💡 *Warning:* You might regret not ordering extra. Leftovers are the best breakfast!",
        "💡 *Fact:* Eating good food reduces stress. Add one more item for total relaxation."
    ];

    // 😂 2. CART REMINDER SARCASM
    private const GREET_CART_REMINDER = [
        "🙄 *Menu again?* Focus! You have food waiting in your cart. 👇",
        "🤖 *Error:* Distracted User Detected. Finish your order before you get hungry!",
        "😂 *Really?* You already picked the best items. Just hit PAY!",
        "😒 *Sir/Ma'am,* the food won't order itself. Check your cart below.",
        "⏳ *Tick Tock!* The Fafda is getting cold while you say 'Hi' again."
    ];

    // 🛑 3. SPAM SARCASM
    private const GREET_SPAM_BLOCK = [
        "🙄 *I just showed you the menu!* Scroll up 👆",
        "🧠 *Memory Test:* The menu is literally right above this message.",
        "😂 *Relax!* The menu hasn't changed in the last 60 seconds.",
        "📉 *Pro Tip:* Scrolling up is faster than typing 'Hi' again.",
        "🤖 *Bot Confused:* Did you forget to read the menu I just sent?"
    ];

    // 🤷‍♂️ 4. CONFUSED REPLIES
    private const GREET_CONFUSED = [
        "🥴 *Bro, I think you are lost.* Type 'Menu' to see food.",
        "🤔 *I speak Farsan, not gibberish.* Type 'Menu' to get back on track.",
        "🤨 *Is that a secret code for Jalebi?* If not, just type 'Menu'.",
        "🤖 *System Overload:* My brain only understands Snacks. Type 'Menu' to reboot me.",
        "😵 *I'm dizzy.* Let's start over. Type 'Menu' to see the food.",
        "🤷‍♂️ *I don't know what that means,* but I know what Fafda is. Type 'Menu'.",
        "👀 *Are you testing me?* Just type 'Menu' and let's eat.",
        "🧠 *My AI brain hurts.* Please just ask for the 'Menu'."
    ];

    // 👋 5. GREETINGS
    private const GREET_NEW = [
        "👋 *Hey Human!* Welcome to Farsanwala.", "👋 *Welcome!* Best snacks in town.",
        "👋 *Namaste!* Prepare for a feast.", "👋 *Hello!* We serve happiness."
    ];
    private const GREET_ACTIVE = [
        "👋 *Welcome back!* Craving more?", "👋 *Back so soon?* We love it!",
        "👋 *Hello!* Your table is ready.", "👋 *Hi!* Ready for round two?"
    ];
    private const GREET_INACTIVE = [
        "👋 *Long time!* We missed you.", "👋 *Hey stranger!* Hungry?",
        "👋 *Welcome back!* Don't starve yourself.", "👋 *Hello!* We thought you went on a diet."
    ];

    // 🛵 6. DELIVERY TIME LINES (30 Mins)
    private const DELIVERY_QUOTES = [
        "🛵 Our rider is revving the engine! Arriving in ~30 mins.",
        "🛋️ Sit back and relax. Happiness reaches you in 30 mins.",
        "🥟 Your Samosas are on a road trip to your house! (30 mins)",
        "🚪 Knock Knock! Who's there? Farsan! (In 30 mins)",
        "⏳ The crunch is coming to you. ETA: 30 Minutes.",
        "🍳 Don't cook anything! We are there in 30 mins.",
        "📍 Tracking status: Getting fresh & crispy. 30 mins to delivery.",
        "🔔 Your doorbell is about to sing in 30 mins!",
        "🍽️ Hot Farsan incoming! Clear the table, 30 mins to go.",
        "🚦 Traffic can't stop this flavor! Arriving in 30 mins.",
        "🏎️ Our fastest rider has your pack. 30 mins or less!",
        "🥣 Prepare the chutney bowls! We reach in 30 mins.",
        "🏠 Your home is about to smell amazing in 30 mins.",
        "🤗 Sending a hug in a box. Reaching you in 30 mins.",
        "🚂 The Farsan Express has left the station! ETA 30 mins.",
        "🌶️ Your spicy surprise is en route. 30 mins!",
        "🛬 Hold tight! The crunch lands in 30 mins.",
        "🗺️ Your Gathiya is navigating the streets. 30 mins left!",
        "🦸 30 Minutes until your hunger vanishes.",
        "🎉 We are bringing the party to your doorstep in 30 mins!"
    ];

    // 🛍️ 7. PICKUP TIME LINES (30 Mins)
    private const PICKUP_QUOTES = [
        "🛍️ Your hot Farsan pack will be ready in 30 mins!",
        "⏳ Our chefs are packing your joy. See you in 30 mins!",
        "🛵 Get your vehicle ready! Your order awaits in 30 mins.",
        "📦 Count down 30 mins... Your crispy treat is getting packed!",
        "🔥 We are frying the last batch. Come collect in 30 mins!",
        "🥟 Your Samosas are getting dressed up. Ready in 30 mins!",
        "👃 The aroma is building up! Pick it up in 30 mins.",
        "⏰ Don't be late! Your hot snack box is ready in 30 mins.",
        "👋 30 Minutes to happiness! See you at the counter.",
        "😋 Your tastebuds only have to wait 30 mins more!",
        "📦 We are boxing up the crunch. Ready for pickup in 30 mins.",
        "🎀 Your bag of happiness is being sealed. 30 mins to go!",
        "🚗 Drive safe, but drive eager! Ready in 30 mins.",
        "🏪 The counter is waiting for you in 30 mins!",
        "🗣️ Your Gathiya is calling your name. Ready in 30 mins!",
        "🤝 Fresh, Hot, and Packed in 30 mins. See you soon!",
        "⚠️ Warning: Extreme deliciousness ready in 30 mins.",
        "🦘 Your order is jumping into the bag. 30 mins!",
        "📱 Set your alarm for 30 mins. It's pickup time!",
        "🔥 We keep it hot, you keep it coming. 30 mins!"
    ];

    public function __construct() {
        $this->client = new WawpClient();
        $this->pdo    = get_pdo();
    }

    public function handleIncoming($chatId, $messageText) {
        $text = trim((string)$messageText);
        if ($text === '') return;
        $lower = mb_strtolower($text);

        // 1. Ping
        if ($lower === 'ping') {
            $this->client->sendText($chatId, "🏓 Pong!");
            return;
        }

        // 2. Fetch Customer State
        $customer = $this->getOrCreateCustomer($chatId);
        
        // 3. Routing (COMMANDS)
        if (in_array($lower, ['menu', 'start'], true)) {
            $this->sendMenu($chatId, $customer);
            $this->updateLastSeen($chatId);
            return;
        }

        if ($lower === 'paid') { $this->handlePaidConfirmation($chatId); return; }
        if (stripos($lower, 'order') === 0) { $this->handleOrder($chatId, $text); return; }
        if (stripos($lower, 'edit') === 0) { $this->handleEdit($chatId, $lower); return; }
        if ($lower === 'pay') { $this->handlePayCommand($chatId); return; }
        if ($lower === 'help') { $this->sendHelp($chatId); return; }

        // --- 🔥 NEW: DELIVERY MODE LISTENERS ---
        if ($lower === 'delivery') { $this->finalizeOrder($chatId, 'delivery'); return; }
        if ($lower === 'pickup') { $this->finalizeOrder($chatId, 'pickup'); return; }

        // 4. Greetings
        if (in_array($lower, ['hi', 'hello', 'hey'], true)) {
            $this->handleSmartGreeting($chatId, $customer);
            return;
        }

        // 5. PROFILE CAPTURE (Name -> Address -> Pincode)
        if (empty($customer['name'])) {
            $this->pdo->prepare("UPDATE customers SET name = ? WHERE chat_id = ?")->execute([$text, $chatId]);
            $this->client->sendText($chatId, "Nice to meet you, *$text*! 🤝\n\nThen where does this legend live? 🏡\n(Please type your full address)");
            $this->updateLastSeen($chatId);
            return;
        }

        if (empty($customer['address'])) {
            $this->pdo->prepare("UPDATE customers SET address = ? WHERE chat_id = ?")->execute([$text, $chatId]);
            $this->client->sendText($chatId, "Saved! ✅ Just to strictly match your location on our delivery map, please type your **6-digit Pincode**.");
            $this->updateLastSeen($chatId);
            return;
        }

        if (empty($customer['pincode'])) {
            if (!preg_match('/^\d{6}$/', $text)) {
                $this->client->sendText($chatId, "⚠️ Oops! Pincode must be exactly **6 digits** (e.g. 380015). Please try again.");
                return;
            }
            // Verify Pincode against DB
            $stmt = $this->pdo->prepare("SELECT area_name FROM valid_pincodes WHERE pincode = ? LIMIT 1");
            $stmt->execute([$text]);
            if (!$stmt->fetchColumn()) {
                $this->client->sendText($chatId, "🤔 We don't deliver to **$text** yet. Please try a different Ahmedabad pincode.");
                return;
            }
            
            // Save & Continue
            try {
                $this->pdo->prepare("UPDATE customers SET pincode = ? WHERE chat_id = ?")->execute([$text, $chatId]);
            } catch (PDOException $e) {
                // Auto-fix if column missing
                $this->pdo->exec("ALTER TABLE customers ADD COLUMN pincode VARCHAR(10) DEFAULT NULL");
                $this->pdo->prepare("UPDATE customers SET pincode = ? WHERE chat_id = ?")->execute([$text, $chatId]);
            }
            
            $this->client->sendText($chatId, "📍 Location Verified!\n\n👇 Processing...");
            $this->handlePayCommand($chatId); // Auto-resume flow
            $this->updateLastSeen($chatId);
            return;
        }

        // 6. Fallback
        $this->sendConfusedReply($chatId);
        $this->updateLastSeen($chatId);
    }

    // --- ORDER & PAYMENT LOGIC ---

    private function handlePayCommand($c) { 
        $cart = $this->getSessionCart($c); 
        if (empty($cart)) { $this->client->sendText($c, "🛒 Empty. Type *menu* to order."); return; } 
        
        $cust = $this->getOrCreateCustomer($c); 
        
        // Profile Check
        if (empty($cust['name'])) { $this->client->sendText($c, "Sir, your good name? 🖊️"); return; }
        if (empty($cust['address'])) { $this->client->sendText($c, "Then where does this legend live? 🏡"); return; }
        if (empty($cust['pincode'])) { $this->client->sendText($c, "Please enter your **6-digit Pincode** for the map."); return; }

        // ASK MODE (Delivery vs Pickup)
        $msg = "🛵 *How should we fulfill this order?*\n\n"
             . "🏠 Type *Delivery* for Home Delivery\n"
             . "🛍️ Type *Pickup* to collect from store";
        
        $this->client->sendText($c, $msg);
    }

    private function finalizeOrder($c, $mode) {
        $cart = $this->getSessionCart($c); 
        if (empty($cart)) { $this->client->sendText($c, "🛒 Cart expired. Type *menu*."); return; }

        $cust = $this->getOrCreateCustomer($c);
        $items = $this->getMenuItemsIndexed();
        
        // 1. Calculate Item Total & Build Receipt Lines
        $itemTotal = 0;
        $structuredItems = [];
        $receiptLines = [];

        foreach (array_count_values($cart) as $id => $q) {
            if (isset($items[$id])) {
                $price = (float)$items[$id]['price'];
                $itemTotal += $price * $q;
                
                // --- FORMATTED LINE WITH WEIGHT ---
                // Example: 1x Kesar Jalebi(250g) – ₹90
                $size = !empty($items[$id]['size_label']) ? "({$items[$id]['size_label']})" : "";
                $receiptLines[] = "{$q}x {$items[$id]['name']}{$size} – ₹" . ($price * $q);
                
                // Save Structured Data
                $structuredItems[] = [
                    'name' => $items[$id]['name'],
                    'qty' => $q,
                    'price' => $price
                ];
            }
        }

        // 2. Smart Delivery Charge Calculation
        $deliveryCharge = 0;
        $deliveryMsg = "Pickup (Free)";
        $timeQuote = ""; // Quote holder
        
        if ($mode === 'delivery') {
            // Pick a random delivery quote
            $timeQuote = self::DELIVERY_QUOTES[array_rand(self::DELIVERY_QUOTES)];

            // Check Delivery Areas DB using Pincode
            $stmt = $this->pdo->prepare("SELECT * FROM delivery_areas WHERE pincode = ? LIMIT 1");
            $stmt->execute([$cust['pincode']]);
            $area = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($area) {
                // Check 'Free Above' condition
                if ($area['free_above'] && $itemTotal >= $area['free_above']) {
                    $deliveryCharge = 0;
                    $deliveryMsg = "Delivery (Free above ₹{$area['free_above']})";
                } else {
                    $deliveryCharge = (float)$area['delivery_charge'];
                    $deliveryMsg = "Delivery Charge";
                }
            } else {
                // Fallback for valid but unmapped areas (Standard Rate)
                $deliveryCharge = 50; 
                $deliveryMsg = "Standard Delivery";
            }
        } else {
            // Pickup Mode
            $timeQuote = self::PICKUP_QUOTES[array_rand(self::PICKUP_QUOTES)];
        }

        $grandTotal = $itemTotal + $deliveryCharge;

        // 3. Create Order
        $code = "FW" . date("ymdHis");
        $fullAddress = ($cust['address'] ?? '') . " - " . ($cust['pincode'] ?? '');
        
        // Try insert with delivery_charge column, fallback if not exists
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO orders 
                (order_code, chat_id, customer_name, customer_phone, address, items, total, delivery_charge, order_status, payment_status, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', NOW())
            ");
            $stmt->execute([$code, $c, $cust['name'], $c, $fullAddress, json_encode($structuredItems), $grandTotal, $deliveryCharge]);
        } catch (PDOException $e) {
            // Fallback for old schema (Auto-add column or ignore)
            $this->pdo->exec("ALTER TABLE orders ADD COLUMN delivery_charge DECIMAL(10,2) DEFAULT 0");
            // Retry insert
            $stmt = $this->pdo->prepare("INSERT INTO orders (order_code, chat_id, customer_name, customer_phone, address, items, total, delivery_charge, order_status, payment_status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', NOW())");
            $stmt->execute([$code, $c, $cust['name'], $c, $fullAddress, json_encode($structuredItems), $grandTotal, $deliveryCharge]);
        }
        
        $dbId = $this->pdo->lastInsertId();

        // 4. Generate Link & Send Formatted Receipt
        try {
            $rzp = new RazorpayAPI(RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET); 
            $pd = $rzp->createPaymentLinkWithQR($c, $grandTotal, $code, "m_" . uniqid());
            $this->pdo->prepare("UPDATE orders SET razorpay_payment_link=? WHERE id=?")->execute([$pd['short_url'], $dbId]);
            
            // --- 🔥 NEW: SEPARATED MESSAGE FORMAT + TIME QUOTE ---
            $msg = "✅ *Order Review*\n"
                 . "________________________\n\n"
                 . implode("\n", $receiptLines) . "\n"
                 . "________________________\n\n"
                 . "Item Total: ₹{$itemTotal}\n"
                 . "{$deliveryMsg}: ₹{$deliveryCharge}\n"
                 . "________________________\n"
                 . "💰 *GRAND TOTAL: ₹{$grandTotal}*\n"
                 . "________________________\n\n"
                 . "*$timeQuote*\n\n"  // <--- The beautiful 30 min line
                 . "👇 *Tap Link to Pay:*";
            
            $this->client->sendText($c, $msg);
            $this->client->sendText($c, $pd['short_url']);
            
            $this->clearSession($c);

        } catch (Throwable $e) {
            $this->client->sendText($c, "⚠️ Error creating payment: " . $e->getMessage());
        }
    }

    private function handlePaidConfirmation($c) { 
        $s = $this->pdo->prepare("SELECT * FROM orders WHERE chat_id=? AND payment_status='pending' ORDER BY id DESC LIMIT 1"); 
        $s->execute([$c]); 
        $o = $s->fetch(PDO::FETCH_ASSOC); 
        
        if ($o) { 
            $this->pdo->prepare("UPDATE orders SET payment_status='paid', order_status='accepted', updated_at=NOW() WHERE id=?")->execute([$o['id']]); 
            
            // Force status to PAID for invoice generation
            $o['payment_status'] = 'paid'; 
            
            $this->client->sendText($c, "✅ *Payment Confirmed Manually!* \nOrder #{$o['order_code']} is now processing."); 
            
            require_once __DIR__ . '/invoice_helper.php';
            $invUrl = generateInvoiceImage($o);
            $this->client->sendImage($c, $invUrl, "Invoice #{$o['order_code']}");
        } else { 
            $this->client->sendText($c, "❓ No pending order found to verify."); 
        } 
    }

    // --- STANDARD HELPERS ---
    private function sendConfusedReply($chatId) { $this->client->sendText($chatId, self::GREET_CONFUSED[array_rand(self::GREET_CONFUSED)]); }
    private function getSessionCart($c) { $s=$this->pdo->prepare("SELECT cart_data FROM user_sessions WHERE chat_id=?"); $s->execute([$c]); $r=$s->fetch(); return $r?json_decode($r['cart_data'],true):[]; }
    private function updateSessionCart($c, $d) { $j=json_encode($d); $this->pdo->prepare("INSERT INTO user_sessions (chat_id,cart_data) VALUES (?,?) ON DUPLICATE KEY UPDATE cart_data=?")->execute([$c,$j,$j]); }
    private function clearSession($c) { $this->pdo->prepare("UPDATE user_sessions SET cart_data='[]' WHERE chat_id=?")->execute([$c]); }
    private function getOrCreateCustomer($c) { 
        $s=$this->pdo->prepare("SELECT * FROM customers WHERE chat_id=?"); $s->execute([$c]); $r=$s->fetch(); 
        if($r) return $r; 
        $this->pdo->prepare("INSERT INTO customers (chat_id,phone,last_seen) VALUES (?,?,NOW())")->execute([$c,$c]); 
        return ['chat_id'=>$c,'name'=>null,'address'=>'','pincode'=>null,'last_seen'=>date('Y-m-d H:i:s')]; 
    }
    private function updateLastSeen($c) { $this->pdo->prepare("UPDATE customers SET last_seen=NOW() WHERE chat_id=?")->execute([$c]); }
    private function getMenuItemsIndexed() { 
        $o = []; foreach ($this->pdo->query("SELECT * FROM menu_items WHERE is_active=1")->fetchAll() as $r) { $o[(int)$r['item_number']] = $r; } return $o; 
    }
    private function handleOrder($c, $t) { preg_match_all('/\d+/', $t, $m); $ids=$m[0]??[]; if(!$ids){$this->client->sendText($c,"⚠️ Usage: *order 1 2*");return;} $cur=$this->getSessionCart($c); foreach($ids as $id)$cur[]=(int)$id; sort($cur); $this->updateSessionCart($c,$cur); $this->sendCartSummary($c,$cur); }
    private function handleEdit($c, $t) { $cart=$this->getSessionCart($c); if(!$cart)return; if(preg_match('/add (\d+)/',$t,$m)){$cart[]=(int)$m[1];sort($cart);}elseif(preg_match('/remove (\d+)/',$t,$m)){$k=array_search((int)$m[1],$cart);if($k!==false){unset($cart[$k]);$cart=array_values($cart);}} $this->updateSessionCart($c,$cart); $this->sendCartSummary($c,$cart); }
    private function sendHelp($c) { $this->client->sendText($c, "Commands: menu, order 1, edit add 1, pay"); }
    
    private function handleSmartGreeting($chatId, $customer) {
        $cart = $this->getSessionCart($chatId);
        if (!empty($cart)) {
            $msg = self::GREET_CART_REMINDER[array_rand(self::GREET_CART_REMINDER)];
            $this->client->sendText($chatId, $msg);
            $this->sendCartSummary($chatId, $cart, true); 
            $this->updateLastSeen($chatId);
            return;
        }
        $lastSeen = strtotime($customer['last_seen'] ?? '0');
        $secondsSince = time() - $lastSeen;
        if ($secondsSince < 60 && $secondsSince > 2) {
            $msg = self::GREET_SPAM_BLOCK[array_rand(self::GREET_SPAM_BLOCK)];
            $this->client->sendText($chatId, $msg);
            $this->updateLastSeen($chatId);
            return;
        }
        $this->sendMenu($chatId, $customer);
        $this->updateLastSeen($chatId);
    }
    
    private function getSmartWelcomeText($customer) {
        if (empty($customer['name'])) return self::GREET_NEW[array_rand(self::GREET_NEW)];
        $lastSeen = strtotime($customer['last_seen'] ?? 'now');
        $days = (time() - $lastSeen) / 86400;
        $base = ($days > 3) ? self::GREET_INACTIVE[array_rand(self::GREET_INACTIVE)] : self::GREET_ACTIVE[array_rand(self::GREET_ACTIVE)];
        return str_replace("!", ", {$customer['name']}!", $base);
    }
    
    private function sendMenu($chatId, $customer) {
        try {
            $items = $this->pdo->query("SELECT * FROM menu_items WHERE is_active=1 ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);
            $msg = $this->getSmartWelcomeText($customer) . "\n\n";
            $msg .= "🍽 *Today's Fresh Stock*\n──────────────────\n";
            foreach ($items as $i) {
                $msg .= "*{$i['item_number']}. {$i['name']}* ({$i['size_label']}) - ₹" . intval($i['price']) . "\n";
                if (!empty($i['description'])) $msg .= "   _{$i['description']}_\n";
                $msg .= "\n";
            }
            $msg .= "👇 *Start Your Feast:*\nType *order 1 4 10*";
            $this->client->sendText($chatId, $msg);
        } catch (Exception $e) {
            error_log("[MENU ERROR] " . $e->getMessage());
        }
    }
    
    private function sendCartSummary($chatId, $cartIds, $showUpsell = false) {
        if (empty($cartIds)) { $this->client->sendText($chatId, "🛒 Your cart is empty."); return; }
        $items = $this->getMenuItemsIndexed(); 
        $total = 0; $lines = [];
        foreach (array_count_values($cartIds) as $id => $qty) {
            if (isset($items[$id])) {
                $cost = $items[$id]['price'] * $qty; $total += $cost;
                $lines[] = "{$qty}x {$items[$id]['name']} – ₹{$cost}";
            }
        }
        $msg = "✅ *Order Review*\n\n" . implode("\n", $lines) . "\n\n💰 *Total: ₹{$total}*";
        $upsell = self::UPSELL_LINES[array_rand(self::UPSELL_LINES)];
        $msg .= "\n\n$upsell";
        $msg .= "\n\n👇 *Ready to Feast?*\n🚀 Type *pay* to confirm";
        $msg .= "\n\n😋 *Still Hungry?*\nType *Order [Item No]* to add more!";
        $msg .= "\n\n❌ _Mistake? Type 'edit remove [Item No]' to delete_";
        $this->client->sendText($chatId, $msg);
    }
}